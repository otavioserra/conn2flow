"""REQ-350: suite completa (PHPUnit + Vitest) num clone Linux LF da main (ssh lab) com o patch da release 3.1.9."""
import base64
import subprocess
import sys
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')

root = Path(__file__).resolve().parents[3]
raw = root / 'memory/raw/active'
files = ['gestor/config.php', 'cli/demo-wasm.allowlist', 'README.md', 'README-PT-BR.md', 'CHANGELOG.md', 'CHANGELOG-PT-BR.md']
patch = subprocess.check_output(['git', 'diff', '--binary', 'HEAD', '--'] + files, cwd=root)
(raw / 'req350-validation.patch').write_bytes(patch)
script = """set -uo pipefail
repo=/mnt/c/Users/otavi/OneDrive/Documentos/GIT/conn2flow
dest=$(mktemp -d /tmp/c2f-req350-lf-XXXXXX)
git clone --no-checkout "$repo" "$dest"
cd "$dest"
git -c core.autocrlf=false checkout main
git log --oneline -1
git apply "$repo/memory/raw/active/req350-validation.patch" || exit 90
ln -s /tmp/c2f-req345-main-lf-IisNDF/vendor vendor
ln -s /tmp/c2f-req345-lf-Q3GEGg/node_modules node_modules
printf '%s' "$dest" > "$repo/memory/raw/active/req350-linux-path.txt"
grep -n "versao'" gestor/config.php | head -1
echo '=== PHPUnit completo ==='
php vendor/bin/phpunit -c phpunit.xml --colors=never; p=$?
echo '=== Vitest ==='
npx vitest run 2>&1 | tail -25; v=${PIPESTATUS[0]}
echo "EXIT phpunit=$p vitest=$v"
[ $p -eq 0 ] && [ $v -eq 0 ]
"""
encoded = base64.b64encode(script.encode()).decode()
result = subprocess.run(['ssh', 'lab', 'echo ' + encoded + ' | base64 -d | bash'], stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
(raw / 'req350-tests-lf.log').write_bytes(result.stdout)
print(result.stdout.decode('utf-8', errors='replace')[-6000:])
raise SystemExit(result.returncode)
