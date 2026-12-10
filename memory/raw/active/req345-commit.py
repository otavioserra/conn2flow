"""Create only the authorized REQ-345 commit on main without changing the shared checkout/index."""
import os
import subprocess
import tempfile
from pathlib import Path

root = Path(__file__).resolve().parents[3]


def git(*args, data=None, env=None):
    return subprocess.check_output(['git', *args], cwd=root, input=data, env=env)


base = git('rev-parse', 'refs/heads/main').decode().strip()
assert base == 'e5a736bd6d9958559e0c1eb8251462ca28946f2f', 'main moved: re-audit before commit'
branch = git('symbolic-ref', 'HEAD')
shared_index = git('diff', '--cached', '--binary')
task_files = [
    'gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php',
    'tests/Unit/PHP/PreservacaoDatasReq345Test.php',
    'memory/backlog/BL-052-preservacao-datas-criacao-modificacao-deploy.md',
    'memory/human-requests/req-345.md',
    'memory/implementation/BATCH-354.md',
    'memory/raw/active/req345-extract-dates.py',
    'memory/raw/active/req345-restore-dates.php',
    'memory/raw/active/req345-restore-report.json',
    'memory/raw/active/req345-public-validation.cjs',
    'memory/raw/active/req345-public-result.json',
    'memory/raw/active/req345-red-test.py',
    'memory/raw/active/req345-validation.patch',
    'memory/raw/active/req345-commit.py',
    'memory/raw/active/req345-phpunit-red.log',
    'memory/raw/active/req345-phpunit-full.log',
    'memory/raw/active/req345-phpunit-lf.log',
    'memory/raw/active/req345-phpunit-main-lf.log',
]


def head_text(path):
    return git('show', base + ':' + path).decode('utf-8').replace('\r\n', '\n')


def working_text(path):
    return (root / path).read_text(encoding='utf-8').replace('\r\n', '\n')


def own_row(path, prefix):
    matches = [line for line in working_text(path).splitlines() if line.startswith(prefix)]
    assert len(matches) == 1, (path, prefix)
    return matches[0] + '\n'


shared = {}
path = 'memory/human-requests/CURRENT.md'
anchor = '- **Intakes Ativos / Planejados**:\n'
shared[path] = head_text(path).replace(anchor, anchor + own_row(path, '  - [req-345.md]'), 1)
path = 'memory/implementation/BATCH-INDEX.md'
anchor = '| --- | --- | --- | --- | --- |\n'
shared[path] = head_text(path).replace(anchor, anchor + own_row(path, '| BATCH-354 |'), 1)
for path, prefix in [
    ('memory/backlog/index.md', '| BL-052 |'),
    ('memory/human-requests/index.md', '| REQ-345 |'),
    ('memory/implementation/index.md', '| BATCH-354 |'),
]:
    rows = head_text(path).splitlines(keepends=True)
    row = own_row(path, prefix)
    matches = [i for i, line in enumerate(rows) if line.startswith(prefix)]
    if matches:
        assert len(matches) == 1
        rows[matches[0]] = row
    else:
        last = max(i for i, line in enumerate(rows) if line.startswith('| '))
        rows.insert(last + 1, row)
    shared[path] = ''.join(rows)
path = 'memory/validation/VALIDATION-CHECKLIST.md'
text = working_text(path)
start = text.index('## BATCH-354 — REQ-345\n')
end = text.index('\n## ', start + 1)
shared[path] = head_text(path).replace('# Validation Checklist\n\n', '# Validation Checklist\n\n' + text[start:end] + '\n\n', 1)

env = dict(os.environ)
env['GIT_INDEX_FILE'] = str(Path(tempfile.gettempdir()) / ('req345-index-' + os.urandom(6).hex()))
git('read-tree', base, env=env)
git('add', '-f', '--', *task_files, env=env)
for path, content in shared.items():
    blob = git('hash-object', '-w', '--stdin', data=content.encode('utf-8')).decode().strip()
    git('update-index', '--add', '--cacheinfo', '100644', blob, path, env=env)
git('diff', '--cached', '--check', base, env=env)
paths = git('diff', '--cached', '--name-only', base, env=env).decode().splitlines()
assert set(paths) == set(task_files) | set(shared), 'Unexpected staged paths'
tree = git('write-tree', env=env).decode().strip()
message = b'fix(sync): preserve publication modification dates on deploy (REQ-345)\n\nRestore 107 Transformamp publication dates from a protected pre-incident backup.\nPreserve database timestamps in all three synchronization UPDATE paths.\nValidate the three public listings and the complete Linux PHPUnit suite.\n'
commit = git('commit-tree', tree, '-p', base, data=message).decode().strip()
assert git('symbolic-ref', 'HEAD') == branch, 'Checkout branch moved during preparation'
assert git('diff', '--cached', '--binary') == shared_index, 'Shared index changed during preparation'
git('update-ref', '-m', 'REQ-345 selective local commit', 'refs/heads/main', commit, base)
print('COMMIT=' + commit)
print('MAIN_PARENT=' + base)
print('CHECKOUT_PRESERVED=' + branch.decode().strip())
print('FILES=' + str(len(paths)))
