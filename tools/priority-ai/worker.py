"""Single backend request over stdin/stdout; never accepts concern CLI arguments."""
import json
import sys
from runtime import classify_priority


def main():
    try:
        data = json.loads(sys.stdin.buffer.read(24001).decode('utf-8'))
        if not isinstance(data, dict) or set(data) != {'concern_text'}:
            raise ValueError()
        result = classify_priority(data['concern_text'])
    except Exception:
        result = {'status': 'unavailable', 'priority': None, 'possible_urgent': None,
                  'error': {'code': 'invalid_input', 'message': 'AI classification unavailable. Continue with faculty manual review.'}}
    sys.stdout.buffer.write((json.dumps(result, ensure_ascii=False, allow_nan=False)+'\n').encode('utf-8'))
    return 0 if result['status'] == 'ok' else 2


if __name__ == '__main__':
    raise SystemExit(main())
