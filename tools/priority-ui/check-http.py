"""Real HTTP/CSRF/HITL smoke on the fixed disposable fixture, not a browser test.

Qwen is stubbed by browser-fixture.php. Never accepts a working application URL.
"""
import http.cookiejar
import json
from pathlib import Path
import re
import urllib.error
import urllib.parse
import urllib.request

BASE = 'http://127.0.0.1:8393'
OUT = Path('.tmp/priority-phase3b-20261201/http-check.json')
checks = []


def client(email):
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def call(path, data=None, json_body=False):
        headers = {}
        if json_body:
            headers = {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}
            body = json.dumps(data).encode() if data is not None else None
        else:
            body = urllib.parse.urlencode(data).encode() if data is not None else None
        request = urllib.request.Request(BASE + path, data=body, headers=headers)
        try:
            with opener.open(request, timeout=30) as response:
                return response.status, response.read().decode(), response.headers
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode(), error.headers
    status, html, _ = call('/login')
    assert status == 200
    csrf = re.search(r'name="_token" value="([^"]+)"', html)[1]
    status, html, _ = call('/login', {'_token':csrf,'email':email,'password':'password123'})
    assert status == 200 and 'Faculty workspace' in html
    csrf = re.search(r'name="csrf-token" content="([^"]+)"',html)[1]
    return call


def checked(name, condition):
    assert condition, name
    checks.append(name)


try:
    call = client('faculty@consulta.ai')
    status, page, _ = call('/faculty/requests/1')
    checked('real login and assigned detail panel', status == 200 and 'id="priority-ai-review"' in page)
    old_revision = re.search(r'name="assessment_revision" value="([^"]+)"', page)[1]
    endpoint = '/faculty/requests/1/priority-analysis'
    status, body, headers = call(endpoint, json_body=True)
    checked('GET is not analyzed and private', status == 200 and json.loads(body)['status'] == 'not_analyzed' and 'no-store' in headers['Cache-Control'])
    status, body, _ = call(endpoint, {}, True)
    result = json.loads(body)
    checked('analysis stores pending original evidence', status == 200 and result['faculty_decision'] is None and result['suggestion']['raw_evidence']['meaningful_current_academic_impact']['evidence'] == '<script>unsupported fixture excerpt</script>')
    _, page, _ = call('/faculty/requests/1')
    revision = re.search(r'name="assessment_revision" value="([^"]+)"',page)[1]
    checked('reload refreshes initial review fingerprint after analysis', old_revision != revision)
    payload = {'revision':result['revision'],'input_sha256':result['suggestion']['input_sha256'],'decision':'overridden','priority':'Moderate','possible_urgent':False,'review_notes':'Fictional independent assessment of recovery opportunity.'}
    status, body, _ = call('/faculty/requests/1/priority-review',payload,True)
    result = json.loads(body)
    checked('authorized override records identity and final value', status == 200 and result['faculty_decision']['priority'] == 'Moderate' and result['reviewer_name'] == 'Dr. Avery Sample')
    status, _, _ = call('/faculty/requests/1/priority-review',payload,True)
    checked('duplicate review is refused',status == 409)
    _, page, _ = call('/faculty/requests/1')
    checked('reload displays Moderate and locks legacy priority', '>Moderate</span>' in page and 'Separately validated priority; amendment is unavailable here.' in page)
    _, queue, _ = call('/faculty/queue?priority=Normal')
    checked('queue filter displays overridden value', 'CR-DEMO-001' in queue and 'priority-normal">Moderate' in queue)
    other = client('faculty2@consulta.ai')
    status, _, _ = other(endpoint,json_body=True)
    checked('unassigned faculty cannot read evidence', status == 403)
    # Real HTTP unavailable branch, separate fictional request created by the fixture.
    _, queue, _ = call('/faculty/queue')
    request_id = re.search(r'CR-BROWSER-UNAVAILABLE.*?/faculty/requests/(\d+)',queue,re.S)[1]
    status, body, _ = call('/faculty/requests/'+request_id+'/priority-analysis',{},True)
    result = json.loads(body)
    checked('unavailable output has no invented recommendation',status == 200 and result['suggestion']['priority'] is None and result['suggestion']['possible_urgent'] is None)
    status, body, _ = call('/faculty/requests/'+request_id+'/priority-review',{'revision':result['revision'],'input_sha256':result['suggestion']['input_sha256'],'decision':'manual','priority':'Low','possible_urgent':False,'review_notes':'Fictional authorized manual review without model output.'},True)
    checked('manual review records explicit unavailable disposition',status == 200 and json.loads(body)['faculty_decision']['decision'] == 'manual')
    report = {'passed':True,'checks':checks,'qwen_transport':'stubbed','browser':False,'database':'explicit disposable SQLite file','base_url':BASE}
except Exception as error:
    report = {'passed':False,'checks':checks,'error_type':type(error).__name__,'error':str(error),'browser':False}
    OUT.write_text(json.dumps(report,indent=2),encoding='utf-8')
    raise
OUT.write_text(json.dumps(report,indent=2),encoding='utf-8')
print('Passed',len(checks),'real HTTP checks; Qwen stubbed; not browser acceptance.')
