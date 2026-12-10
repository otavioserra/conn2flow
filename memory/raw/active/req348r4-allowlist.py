"""REQ-348: renew demo-wasm allowlist SHA-256 (LF bytes from the Lab clone) only for files changed by this REQ."""
import subprocess
import sys
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')
root = Path(__file__).resolve().parents[3]
dest = (root / 'memory/raw/active/req348r4-linux-path.txt').read_text().strip()
changed = subprocess.check_output(['git', 'diff', '--name-only', 'HEAD', '--', 'gestor'], cwd=root, text=True).split()
changed = {p[len('gestor/'):] for p in changed}
allow = root / 'cli/demo-wasm.allowlist'
raw = allow.read_bytes()
lines = raw.decode('utf-8').split('\n')
targets = [l.split('  ', 1)[1] for l in lines if '  ' in l and l.split('  ', 1)[1] in changed]
out = subprocess.check_output(['ssh', 'lab', 'cd ' + dest + '/gestor && sha256sum ' + ' '.join(targets)], text=True)
new = {}
for row in out.strip().split('\n'):
    h, p = row.split(None, 1)
    new[p.strip()] = h
updated = []
for i, l in enumerate(lines):
    if '  ' in l:
        h, p = l.split('  ', 1)
        if p in new and new[p] != h:
            lines[i] = new[p] + '  ' + p
            updated.append(p)
allow.write_bytes('\n'.join(lines).encode('utf-8'))
print('atualizadas:', len(updated))
for p in updated:
    print(' ', p)
