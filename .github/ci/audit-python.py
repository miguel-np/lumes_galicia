"""Fail-closed OSV check for the hash-pinned Python serving lock."""
import json
import re
import sys
import urllib.request
from pathlib import Path

lock = Path('packages/ml-models/requirements.txt')
packages = re.findall(r'^([a-zA-Z0-9._-]+)==([^\s\\]+)', lock.read_text(), re.MULTILINE)
if not packages or len({name.lower() for name, _ in packages}) != len(packages):
    raise SystemExit('Missing or ambiguous pinned Python dependencies')
queries = [{'package': {'name': name, 'ecosystem': 'PyPI'}, 'version': version}
           for name, version in packages]
request = urllib.request.Request('https://api.osv.dev/v1/querybatch',
                                 json.dumps({'queries': queries}).encode(),
                                 {'Content-Type': 'application/json'})
with urllib.request.urlopen(request, timeout=30) as response:
    results = json.load(response)['results']
if len(results) != len(queries):
    raise SystemExit('Incomplete OSV response')
failed = False
for (name, version), result in zip(packages, results, strict=True):
    for vulnerability in result.get('vulns', []):
        print(f'{name}=={version}: {vulnerability["id"]}')
        failed = True
print(f'Checked {len(packages)} locked Python runtime packages')
sys.exit(1 if failed else 0)
