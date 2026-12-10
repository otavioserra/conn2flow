"""Selective authorized release commit, with explicit paths and concurrent-ref checks."""
import subprocess
from pathlib import Path

root = Path(__file__).resolve().parents[3]
raw = root / 'memory/raw/active'
def git(*args):
    return subprocess.check_output(['git', '-c', 'core.fsmonitor=false', '-c', 'core.untrackedCache=false', *args], cwd=root)

assert git('branch', '--show-current').strip() == b'main'
assert not git('diff', '--cached', '--name-only').strip(), 'Foreign stage; do not mutate it'
assert git('rev-parse', 'HEAD').strip() == b'19f6765193c4f334fb0af1b8dbfadf6888228bce', 'Concurrent main changed; inspect again'
assert git('rev-parse', 'origin/main').strip() in [b'2c5520d04ec2b089cfc4a2707758f6d01e50f05c', b'19f6765193c4f334fb0af1b8dbfadf6888228bce']
for name in ['README.md', 'README-PT-BR.md']:
    assert 'v3.1.7' in (root / name).read_text(encoding='utf-8')
for name in ['CHANGELOG.md', 'CHANGELOG-PT-BR.md']:
    assert '[3.1.7]' in (root / name).read_text(encoding='utf-8')
assert "'3.1.7'" in (root / 'gestor/config.php').read_text(encoding='utf-8')
assert 'Tests: 2391, Assertions: 31755' in (raw / 'req346-phpunit-final-lf.log').read_text(encoding='utf-8')
assert 'FAILURES!' not in (raw / 'req346-phpunit-final-lf.log').read_text(encoding='utf-8').split('PHPUnit 11.5.55 by Sebastian Bergmann and contributors.')[-1]

checklist = root / 'memory/validation/VALIDATION-CHECKLIST.md'
data = checklist.read_bytes()
eol = b'\r\n' if b'\r\n' in data else b'\n'
normalized = data.replace(b'\r\n', b'\n')
marker = '## BATCH-356 — REQ-346'.encode()
assert normalized.count(marker) == 1
before, own = normalized.split(marker)
title, history = before.split(b'\n', 1)
checklist.write_bytes((title + b'\n\n' + marker + own.rstrip() + b'\n\n' + history.strip() + b'\n').replace(b'\n', eol))

paths = [
    'gestor/gestor.php', 'gestor/config.php', 'cli/demo-wasm.allowlist',
    'tests/Unit/PHP/ModuloDistribuidoCentralReq317Test.php',
    'CHANGELOG.md', 'CHANGELOG-PT-BR.md',
    'memory/human-requests/CURRENT.md', 'memory/human-requests/req-346.md', 'memory/human-requests/index.md',
    'memory/implementation/BATCH-356.md', 'memory/implementation/BATCH-INDEX.md', 'memory/implementation/index.md',
    'memory/validation/VALIDATION-CHECKLIST.md',
    'memory/raw/active/req346-anonymous.cjs', 'memory/raw/active/req346-anonymous.json',
    'memory/raw/active/req346-contacts-desktop.png', 'memory/raw/active/req346-contacts-mobile.png',
    'memory/raw/active/req346-subscription-desktop.png', 'memory/raw/active/req346-subscription-mobile.png',
    'memory/raw/active/req346-linux.py', 'memory/raw/active/req346-linux-path.txt',
    'memory/raw/active/req346-final-check.py', 'memory/raw/active/req346-final.patch',
    'memory/raw/active/req346-pipeline.py', 'memory/raw/active/req346-pipeline-snapshot.txt',
    'memory/raw/active/req346-generated.py', 'memory/raw/active/req346-release-prep.py',
    'memory/raw/active/req346-validation.patch', 'memory/raw/active/req346-commit.py',
]
logs = ['memory/raw/active/req346-manager-lab.log', 'memory/raw/active/req346-phpunit-lf.log',
        'memory/raw/active/req346-phpunit-red.log', 'memory/raw/active/req346-phpunit-final-lf.log']
git('add', '--', *paths)
git('add', '-f', '--', *logs)
print(git('diff', '--cached', '--stat').decode())
git('diff', '--cached', '--check', '--', 'gestor', 'cli', 'tests', 'CHANGELOG.md', 'CHANGELOG-PT-BR.md', 'memory/implementation', 'memory/human-requests', 'memory/validation')
git('commit', '-m', 'fix(core): permite paginas publicas no Central e publica gestor-v3.1.7 (REQ-346)')
print(git('rev-parse', 'HEAD').decode())
