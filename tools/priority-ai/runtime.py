"""Deployment transport around the immutable, evaluated hybrid v0.2 functions.

Only request transport is bound to deployment settings. Extraction, prompt,
schema, model identity, inference options and decisions remain frozen.
"""
from datetime import datetime, timezone
import hashlib
import importlib.util
import ipaddress
import json
import logging
import os
from pathlib import Path
import socket
import sys
import time
import urllib.parse
import urllib.request

HERE = Path(__file__).resolve().parent
SOURCE = HERE.parent / 'concern-ai/priority-model-v2/phase2-hybrid-v0.2'
REFERENCE = json.loads((HERE / 'frozen-reference.json').read_text(encoding='utf-8'))
MESSAGE = 'AI classification unavailable. Continue with faculty manual review.'
LOG = logging.getLogger('consulta.priority')


class PriorityUnavailable(Exception):
    def __init__(self, code='unavailable'):
        self.code = code
        super().__init__(MESSAGE)


def load_frozen():
    for name, digest in REFERENCE['files'].items():
        if hashlib.sha256((SOURCE/name).read_bytes()).hexdigest() != digest:
            raise PriorityUnavailable('integrity')
    def module(name, path):
        spec = importlib.util.spec_from_file_location(name, path)
        value = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(value)
        return value
    decision = module('_consulta_frozen_decision', SOURCE/'decision.py')
    previous = sys.modules.get('decision')
    try:
        sys.modules['decision'] = decision
        client = module('_consulta_frozen_client', SOURCE/'client.py')
    finally:
        if previous is None:
            sys.modules.pop('decision', None)
        else:
            sys.modules['decision'] = previous
    if (client.MODEL != REFERENCE['model'] or client.MODEL_DIGEST != REFERENCE['model_digest']
            or client.SCHEMA['required'] != list(decision.FIELDS)):
        raise PriorityUnavailable('integrity')
    return client, decision


def private_address(value):
    address = ipaddress.ip_address(value.split('%')[0])
    return address.is_loopback or any(address in network for network in (
        ipaddress.ip_network('10.0.0.0/8'), ipaddress.ip_network('172.16.0.0/12'),
        ipaddress.ip_network('192.168.0.0/16'), ipaddress.ip_network('fc00::/7'))
        if address.version == network.version)


class PriorityRuntime:
    def __init__(self, url=None, timeout=None, model=None):
        self.client, self.decision = load_frozen()
        self.url = (url or os.getenv('PRIORITY_AI_URL', 'http://127.0.0.1:11438')).rstrip('/')
        self.timeout = int(timeout or os.getenv('PRIORITY_AI_TIMEOUT', '600'))
        configured = model or os.getenv('PRIORITY_AI_MODEL', REFERENCE['model'])
        if configured != REFERENCE['model'] or not 1 <= self.timeout <= 600:
            raise PriorityUnavailable('configuration')
        parsed = urllib.parse.urlsplit(self.url)
        if (parsed.scheme not in ('http', 'https') or not parsed.hostname or parsed.username
                or parsed.password or parsed.path or parsed.query or parsed.fragment):
            raise PriorityUnavailable('configuration')
        self.host = parsed.hostname
        self.port = parsed.port or (443 if parsed.scheme == 'https' else 80)
        # Bind only transport on this private module instance, never edit frozen files.
        self.client.request = self.transport

    def transport(self, endpoint, payload=None, timeout=600):
        if endpoint not in ('version', 'tags', 'show', 'ps', 'chat'):
            raise PriorityUnavailable('configuration')
        addresses = socket.getaddrinfo(self.host, self.port, type=socket.SOCK_STREAM)
        if not addresses or any(not private_address(item[4][0]) for item in addresses):
            raise PriorityUnavailable('public_endpoint_forbidden')
        body = None if payload is None else json.dumps(payload, ensure_ascii=False, allow_nan=False).encode('utf-8')
        req = urllib.request.Request(self.url+'/api/'+endpoint, data=body,
                                     headers={'Content-Type': 'application/json'})
        opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), self.client.NoRedirect())
        with opener.open(req, timeout=min(timeout, self.timeout)) as response:
            content = response.read(131073)
            if len(content) > 131072:
                raise PriorityUnavailable('invalid_response')
            return json.loads(content)

    def classify(self, text):
        if (not isinstance(text, str) or not text.strip() or len(text) > 5000
                or len(text.encode('utf-8')) > 20000 or '\x00' in text):
            raise PriorityUnavailable('invalid_input')
        started = time.monotonic()
        # No pull/create/fallback endpoints. Every inference verifies the exact identity.
        model = self.client.identity()
        if (self.transport('version')['version'] != REFERENCE['runtime_version']
                or model.get('details', {}).get('quantization_level') != REFERENCE['quantization']):
            raise PriorityUnavailable('integrity')
        show = self.transport('show', {'model': REFERENCE['model']})
        if show.get('remote_host') or show.get('remote_model') or 'REMOTE ' in show.get('modelfile', ''):
            raise PriorityUnavailable('remote_model_forbidden')
        prompt = (SOURCE/'extraction-prompt.txt').read_text(encoding='utf-8')
        raw, metadata, issues = self.client.extract(text, prompt)
        resolved = self.decision.resolve(raw)
        result = self.decision.decide(raw)
        return {'status': 'ok', **result, 'raw_evidence': raw, 'resolved': resolved,
                'effective_flags': resolved['effective_flags'], 'evidence_issues': issues,
                'model': REFERENCE['model'], 'model_digest': REFERENCE['model_digest'],
                'classifier_version': REFERENCE['classifier'], 'rubric_version': REFERENCE['rubric'],
                'prompt_sha256': REFERENCE['prompt_sha256'],
                'input_sha256': hashlib.sha256(text.encode('utf-8')).hexdigest(),
                'timestamp': datetime.now(timezone.utc).isoformat(),
                'duration_seconds': time.monotonic()-started,
                'inference_metadata': metadata, 'human_validation_required': True}


def classify_priority(text, **settings):
    try:
        return PriorityRuntime(**settings).classify(text)
    except Exception as error:
        code = error.code if isinstance(error, PriorityUnavailable) else 'unavailable'
        # Never log text, excerpts, model reasoning, exception body or request payload.
        LOG.warning('priority_ai_unavailable code=%s', code)
        return {'status': 'unavailable', 'priority': None, 'possible_urgent': None,
                'error': {'code': code, 'message': MESSAGE},
                'timestamp': datetime.now(timezone.utc).isoformat(),
                'human_validation_required': True}
