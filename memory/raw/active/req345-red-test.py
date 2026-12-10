"""Prove regression tests fail on HEAD, restoring only this batch's clean-at-entry controller."""
from pathlib import Path
import subprocess

root = Path(__file__).resolve().parents[3]
relative = 'gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php'
controller = root / relative
fixed = controller.read_bytes()
assert fixed.count(b"elseif (!empty($exist['data_modificacao']))") == 3
old = subprocess.check_output(['git', 'show', 'HEAD:' + relative], cwd=root)
assert b'req-345' not in old
try:
    controller.write_bytes(old)
    result = subprocess.run(['ssh', 'lab', 'cd /mnt/c/Users/otavi/OneDrive/Documentos/GIT/conn2flow && php vendor/bin/phpunit -c phpunit.xml --filter PreservacaoDatasReq345Test --colors=never'], capture_output=True, text=True)
    (root / 'memory/raw/active/req345-phpunit-red.log').write_text(result.stdout + result.stderr, encoding='utf-8')
    print(result.stdout, result.stderr)
    assert result.returncode != 0 and 'Failures: 3' in result.stdout
finally:
    assert controller.read_bytes() == old, 'Controller changed concurrently; do not overwrite'
    controller.write_bytes(fixed)
