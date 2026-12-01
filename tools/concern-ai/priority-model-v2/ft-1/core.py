"""FT-1 contracts and offline boundaries. No production or v1 code imports."""
from collections import Counter
from datetime import datetime, timezone
import csv
import hashlib
import importlib.metadata
import json
import math
import os
from pathlib import Path
import re
import sys
import unicodedata

sys.dont_write_bytecode = True
HERE = Path(__file__).resolve().parent
WORKSPACE = HERE.parents[3]
ROOT = WORKSPACE / '.tmp/priority-model-v2/ft-1'
REFERENCE = WORKSPACE / 'tools/concern-ai/priority-experiment/local-validation/frozen-baseline.json'
REFERENCE_SHA = '39fe05766e9ee6a48de7f8c98120237ab76883d88b3c85a679493eb840dfad5c'
MODEL_ID = 'FacebookAI/xlm-roberta-base'
REVISION = 'e73636d4f797dec63c3081bb6ed5c7b0bb3f2089'
NAMES = ('Low', 'Moderate', 'High')
LABELS = {name.lower(): i for i, name in enumerate(NAMES)}
SEED = 20261109
RUBRIC = 'v2.1'
SETTINGS = {
    'protocol': 'FT-1', 'model_id': MODEL_ID, 'revision': REVISION,
    'labels': dict(enumerate(NAMES)), 'rubric_version': RUBRIC, 'seed': SEED,
    'epochs': 4, 'max_length': 256, 'learning_rate': 2e-4, 'weight_decay': .01,
    'gradient_clip': 1.0, 'batch_size': 8, 'gradient_accumulation': 2,
    'effective_batch_size': 16, 'optimizer': 'AdamW', 'warmup_fraction': .1,
    'scheduler': 'linear', 'lora_rank': 8, 'lora_alpha': 16, 'lora_dropout': .1,
    'lora_targets': ['query', 'value'], 'modules_to_save': ['classifier'], 'lora_bias': 'none',
    'weight_formula': 'q_c=sqrt(N/(3*n_c)); w_c=q_c/sum((n_k/N)*q_k)',
    'C_weight_policy': 'Exactly reuse B weights from canonical public TRAINING only; no resampling.',
    'selection_order': ['local_macro_f1', 'local_high_recall', 'local_moderate_recall',
                        'local_balanced_accuracy', 'stanford_validation_macro_f1',
                        'simpler_A_B_C', 'earlier_epoch'],
    'final_evaluation_enabled': False,
}


class ContractError(ValueError):
    pass


def sha_file(path):
    h = hashlib.sha256()
    with Path(path).open('rb') as stream:
        for part in iter(lambda: stream.read(1024 * 1024), b''):
            h.update(part)
    return h.hexdigest()


def text_sha(text):
    return hashlib.sha256(text.encode('utf-8')).hexdigest()


def normalized(text):
    return ' '.join(unicodedata.normalize('NFKC', text).casefold().split())


def json_read(path):
    return json.loads(Path(path).read_text(encoding='utf-8'))


def write_json(path, value, exclusive=False):
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open('x' if exclusive else 'w', encoding='utf-8', newline='\n') as stream:
        json.dump(value, stream, ensure_ascii=False, indent=2, allow_nan=False)
        stream.write('\n')


def write_jsonl(path, records):
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open('x', encoding='utf-8', newline='\n') as stream:
        for record in records:
            stream.write(json.dumps(record, ensure_ascii=False, allow_nan=False) + '\n')


def read_records(path):
    path = Path(path).resolve()
    if path.name.startswith('.env') or any(path.is_relative_to((WORKSPACE / n).resolve())
           for n in ('app', 'bootstrap', 'config', 'database', 'resources', 'routes', 'storage')):
        raise ContractError('Application/private-storage inputs are prohibited.')
    if path.suffix.lower() == '.jsonl':
        return [json.loads(line) for line in path.read_text(encoding='utf-8-sig').splitlines() if line.strip()]
    if path.suffix.lower() == '.csv':
        with path.open(encoding='utf-8-sig', newline='') as stream:
            return list(csv.DictReader(stream, strict=True))
    raise ContractError('Use UTF-8 CSV or JSONL input.')


def input_text(row):
    text = row.get('concern_text', row.get('post_text'))
    if not isinstance(text, str) or not text.strip():
        raise ContractError('Every input row requires nonblank concern_text (or post_text).')
    return text


def annotation_texts(path, expected=None):
    rows = read_records(path)
    if expected is not None and len(rows) != expected:
        raise ContractError(f'Protected pilot must contain exactly {expected} records.')
    ids = [row.get('example_id') for row in rows]
    if any(not isinstance(i, str) or not i.strip() for i in ids) or len(set(ids)) != len(ids):
        raise ContractError('Input needs unique nonblank example_id values.')
    for row in rows:
        input_text(row)
    return rows


def weights_from_counts(counts):
    values = [counts.get(name, 0) for name in LABELS]
    if any(not isinstance(n, int) or n <= 0 for n in values):
        raise ContractError('Every training class must have positive integer support.')
    total = sum(values)
    q = [math.sqrt(total / (3 * n)) for n in values]
    norm = sum(n / total * w for n, w in zip(values, q))
    return [value / norm for value in q]


def distribution(rows):
    counts = Counter(row['priority'] for row in rows)
    return {name: counts[name] for name in LABELS}


def metrics(truth, predictions):
    if not truth or len(truth) != len(predictions) or any(type(v) is not int or v not in range(3)
            for v in list(truth) + list(predictions)):
        raise ContractError('Metrics require nonempty matching three-class integer vectors.')
    matrix = [[0] * 3 for _ in range(3)]
    for a, p in zip(truth, predictions):
        matrix[a][p] += 1
    per = {}
    for i, name in enumerate(NAMES):
        support, predicted = sum(matrix[i]), sum(row[i] for row in matrix)
        precision = matrix[i][i] / predicted if predicted else 0.
        recall = matrix[i][i] / support if support else 0.
        per[name] = dict(precision=precision, recall=recall,
            f1=2*precision*recall/(precision+recall) if precision+recall else 0.,
            support=support, predicted=predicted)
    macro_recall = sum(v['recall'] for v in per.values()) / 3
    accuracy = sum(matrix[i][i] for i in range(3)) / len(truth)
    recalls_pass = {name: per[name]['support'] > 0 and per[name]['recall'] >= .9 for name in NAMES}
    return dict(records=len(truth), accuracy=accuracy, balanced_accuracy=macro_recall,
        macro_precision=sum(v['precision'] for v in per.values())/3, macro_recall=macro_recall,
        macro_f1=sum(v['f1'] for v in per.values())/3,
        weighted_f1=sum(v['f1']*v['support'] for v in per.values())/len(truth),
        per_class=per, confusion_matrix=matrix,
        confusion_matrix_axes={'rows': 'actual', 'columns': 'predicted', 'order': list(NAMES)},
        prediction_distribution={name: per[name]['predicted'] for name in NAMES},
        criteria={'A_accuracy': accuracy >= .9, 'B_class_recall': recalls_pass,
                  'B_overall': all(recalls_pass.values())},
        zero_division_policy='Zero for undefined metrics; absent classes cannot pass recall criterion.')


def choose_candidate(candidates):
    if not candidates:
        raise ContractError('No frozen-local-development scored candidates.')
    def key(row):
        m = row['local_development']
        return (m['macro_f1'], m['per_class']['High']['recall'], m['per_class']['Moderate']['recall'],
                m['balanced_accuracy'], row['stanford_validation']['macro_f1'],
                -('A', 'B', 'C').index(row['variant']), -row['epoch'])
    return max(candidates, key=key)


def verify_reference(check_files=True):
    if sha_file(REFERENCE) != REFERENCE_SHA:
        raise ContractError('Frozen v1 reference differs; refusing a changed baseline.')
    reference = json_read(REFERENCE)
    if reference['model_id'] != MODEL_ID or reference['revision'] != REVISION:
        raise ContractError('Unexpected pretrained model identity.')
    if check_files:
        for item in reference['files']:
            path = (WORKSPACE / item['path']).resolve()
            if not path.is_relative_to((WORKSPACE / '.tmp/priority-model-experiment').resolve()):
                raise ContractError('Frozen reference path escapes its model directory.')
            if path.stat().st_size != item['bytes'] or sha_file(path) != item['sha256']:
                raise ContractError('Frozen v1 artifact differs: ' + item['path'])
    return reference


def verify_artifacts(manifest, base=ROOT):
    for name, digest in manifest['artifacts'].items():
        path = (base / name).resolve()
        if not path.is_relative_to(base.resolve()) or sha_file(path) != digest:
            raise ContractError('FT-1 artifact hash mismatch: ' + name)


def now():
    return datetime.now(timezone.utc).isoformat()


def offline_guard():
    """Offline process; only FT-1 may be mutated inside the workspace."""
    temp = ROOT / 'runtime-temp'
    temp.mkdir(parents=True, exist_ok=True)
    os.environ.update(HF_HUB_OFFLINE='1', TRANSFORMERS_OFFLINE='1', HF_HUB_DISABLE_IMPLICIT_TOKEN='1',
        HF_HUB_DISABLE_TELEMETRY='1', DO_NOT_TRACK='1', TOKENIZERS_PARALLELISM='false',
        PYTHONDONTWRITEBYTECODE='1', HF_HOME=str(ROOT/'cache/huggingface'),
        TORCH_HOME=str(ROOT/'cache/torch'), CUBLAS_WORKSPACE_CONFIG=':4096:8',
        TMP=str(temp), TEMP=str(temp), TMPDIR=str(temp))
    protected = tuple((WORKSPACE / n).resolve() for n in
                      ('app', 'bootstrap', 'config', 'database', 'resources', 'routes', 'storage'))
    def safe_write(value):
        if not isinstance(value, (str, bytes, os.PathLike)):
            return
        path = Path(os.fsdecode(value)).resolve()
        if path.is_relative_to(WORKSPACE) and not path.is_relative_to(ROOT):
            raise RuntimeError('FT-1 cannot mutate existing application/research/source files.')
    def guard(event, args):
        if event in ('socket.connect', 'sqlite3.connect'):
            raise RuntimeError('FT-1 prohibits network and database connections.')
        if event == 'open' and isinstance(args[0], (str, bytes, os.PathLike)):
            path = Path(os.fsdecode(args[0])).resolve()
            if path.name.startswith('.env') or any(path.is_relative_to(p) for p in protected):
                raise RuntimeError('Application/configuration/private-storage access prohibited.')
            mode, flags = args[1], args[2]
            if (isinstance(mode, str) and any(c in mode for c in 'wax+')) or flags & (
                    os.O_WRONLY | os.O_RDWR | os.O_CREAT | os.O_TRUNC | os.O_APPEND):
                safe_write(path)
        if event in ('os.remove', 'os.rmdir', 'os.mkdir', 'os.chmod'):
            safe_write(args[0])
        if event in ('os.rename', 'os.replace'):
            safe_write(args[0]); safe_write(args[1])
    sys.addaudithook(guard)


def validate_runtime(reference):
    for package, version in reference['environment']['packages'].items():
        if importlib.metadata.version(package) != version:
            raise ContractError('Use the existing experimental environment; mismatch: ' + package)
