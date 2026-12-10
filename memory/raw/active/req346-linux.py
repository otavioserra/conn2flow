"""Run Core PHPUnit on an isolated Linux LF clone; preserve all evidence and clones."""
import base64
import subprocess
import sys
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')

root = Path(__file__).resolve().parents[3]
raw = root / 'memory/raw/active'
patch = subprocess.check_output(['git', 'diff', '--binary', '--', 'gestor/gestor.php', 'tests/Unit/PHP/ModuloDistribuidoCentralReq317Test.php', 'cli/demo-wasm.allowlist', 'gestor/config.php'], cwd=root)
(raw / 'req346-validation.patch').write_bytes(patch)
script = """set -euo pipefail
repo=/mnt/c/Users/otavi/OneDrive/Documentos/GIT/conn2flow
dest=$(mktemp -d /tmp/c2f-req346-lf-XXXXXX)
git clone --no-checkout "$repo" "$dest"
cd "$dest"
git -c core.autocrlf=false checkout main
git apply "$repo/memory/raw/active/req346-validation.patch"
ln -s /tmp/c2f-req345-main-lf-IisNDF/vendor vendor
ln -s /tmp/c2f-req345-lf-Q3GEGg/node_modules node_modules
printf '%s' "$dest" > "$repo/memory/raw/active/req346-linux-path.txt"
php vendor/bin/phpunit -c phpunit.xml --filter ModuloDistribuidoCentralReq317Test --colors=never
php vendor/bin/phpunit -c phpunit.xml --colors=never
"""
encoded = base64.b64encode(script.encode()).decode()
result = subprocess.run(['ssh', 'lab', 'echo ' + encoded + ' | base64 -d | bash'], stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
(raw / 'req346-phpunit-lf.log').write_bytes(result.stdout)
print(result.stdout.decode('utf-8', errors='replace'))
raise SystemExit(result.returncode)
