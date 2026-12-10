"""REQ-348: run Core PHPUnit + Vitest on an isolated Linux LF clone (ssh lab); preserve evidence and clones."""
import base64
import subprocess
import sys
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')

root = Path(__file__).resolve().parents[3]
raw = root / 'memory/raw/active'
patch = subprocess.check_output(['git', 'diff', '--binary', 'HEAD', '--', 'gestor', 'tests', 'cli'], cwd=root)
(raw / 'req348r4-validation.patch').write_bytes(patch)
script = """set -uo pipefail
repo=/mnt/c/Users/otavi/OneDrive/Documentos/GIT/conn2flow
dest=$(mktemp -d /tmp/c2f-req348r4-lf-XXXXXX)
git clone --no-checkout "$repo" "$dest"
cd "$dest"
git -c core.autocrlf=false checkout main
git apply "$repo/memory/raw/active/req348r4-validation.patch" || exit 90
ln -s /tmp/c2f-req345-main-lf-IisNDF/vendor vendor
ln -s /tmp/c2f-req345-lf-Q3GEGg/node_modules node_modules
printf '%s' "$dest" > "$repo/memory/raw/active/req348r4-linux-path.txt"
echo '=== PHPUnit focado ==='
php vendor/bin/phpunit -c phpunit.xml --filter "InterfaceListarTailwind|IdiomaRegistroReq348" --colors=never; f=$?
echo '=== PHPUnit completo ==='
php vendor/bin/phpunit -c phpunit.xml --colors=never; p=$?
echo '=== Vitest ==='
npx vitest run 2>&1 | tail -25; v=${PIPESTATUS[0]}
echo "EXIT focado=$f phpunit=$p vitest=$v"
[ $f -eq 0 ] && [ $p -eq 0 ] && [ $v -eq 0 ]
"""
encoded = base64.b64encode(script.encode()).decode()
result = subprocess.run(['ssh', 'lab', 'echo ' + encoded + ' | base64 -d | bash'], stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
(raw / 'req348r4-tests-lf.log').write_bytes(result.stdout)
print(result.stdout.decode('utf-8', errors='replace')[-6000:])
raise SystemExit(result.returncode)
