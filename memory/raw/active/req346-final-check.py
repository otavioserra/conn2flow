"""Validate regression sensitivity and the final release snapshot in Linux LF."""
import base64
import hashlib
import subprocess
import sys
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')

root = Path(__file__).resolve().parents[3]
raw = root / 'memory/raw/active'
allow = root / 'cli/demo-wasm.allowlist'
lines = allow.read_text(encoding='utf-8').splitlines()
for filename in ['gestor.php', 'config.php']:
    matches = [i for i, line in enumerate(lines) if line.endswith('  ' + filename)]
    assert len(matches) == 1
    content = (root / 'gestor' / filename).read_bytes().replace(b'\r\n', b'\n')
    lines[matches[0]] = hashlib.sha256(content).hexdigest() + '  ' + filename
allow.write_bytes(('\n'.join(lines) + '\n').encode())
patch = subprocess.check_output(['git', 'diff', '--binary', '--', 'gestor/gestor.php', 'tests/Unit/PHP/ModuloDistribuidoCentralReq317Test.php', 'cli/demo-wasm.allowlist', 'gestor/config.php'], cwd=root)
(raw / 'req346-final.patch').write_bytes(patch)
dest = (raw / 'req346-linux-path.txt').read_text().strip()
assert dest.startswith('/tmp/c2f-req346-lf-')
script = f'''set -euo pipefail
repo=/mnt/c/Users/otavi/OneDrive/Documentos/GIT/conn2flow
cd {dest}
git apply -R "$repo/memory/raw/active/req346-validation.patch"
git fetch "$repo" main
git -c core.autocrlf=false merge --ff-only FETCH_HEAD
git apply "$repo/memory/raw/active/req346-final.patch"
git diff --check
python3 - <<'PY'
from pathlib import Path
import subprocess
path = Path('gestor/gestor.php')
fixed = path.read_bytes()
old = subprocess.check_output(['git', 'show', 'HEAD:gestor/gestor.php'])
try:
    path.write_bytes(old)
    result = subprocess.run(['php', 'vendor/bin/phpunit', '-c', 'phpunit.xml', '--filter', 'ModuloDistribuidoCentralReq317Test', '--colors=never'], capture_output=True)
    Path('/mnt/c/Users/otavi/OneDrive/Documentos/GIT/conn2flow/memory/raw/active/req346-phpunit-red.log').write_bytes(result.stdout + result.stderr)
    print(result.stdout.decode(), flush=True)
    assert result.returncode != 0 and b'Failures: 2' in result.stdout, 'New cases must fail on the old router'
finally:
    assert path.read_bytes() == old
    path.write_bytes(fixed)
PY
php vendor/bin/phpunit -c phpunit.xml --colors=never
'''
encoded = base64.b64encode(script.encode()).decode()
proc = subprocess.Popen(['ssh', 'lab', 'echo ' + encoded + ' | base64 -d | bash'], stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
with (raw / 'req346-phpunit-final-lf.log').open('wb') as log:
    for line in iter(proc.stdout.readline, b''):
        log.write(line)
        log.flush()
        print(line.decode('utf-8', errors='replace'), end='', flush=True)
raise SystemExit(proc.wait())
