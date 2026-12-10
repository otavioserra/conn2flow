"""Snapshot clean generated files, then run the authorized Core pipeline sequentially."""
import subprocess
import tempfile
import zipfile
import sys
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')

root = Path(__file__).resolve().parents[3]
raw = root / 'memory/raw/active'
snapshot = Path(tempfile.mkdtemp(prefix='c2f-req346-')) / 'before-pipeline.zip'
tracked = subprocess.check_output(['git', 'ls-files', '-z', '--', 'gestor'], cwd=root).decode().split('\0')
with zipfile.ZipFile(snapshot, 'w', compression=zipfile.ZIP_DEFLATED) as archive:
    for relative in tracked:
        if relative and (root / relative).is_file():
            archive.write(root / relative, relative)
(raw / 'req346-pipeline-snapshot.txt').write_text(str(snapshot), encoding='utf-8')
with (raw / 'req346-manager-lab.log').open('wb') as log:
    proc = subprocess.Popen(['C:/Program Files/Git/bin/bash.exe', './c2f', 'manager:update-all', '--target=conn2flow-site-local', '--transport=ssh', '--skip-css'], cwd=root, stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
    for line in iter(proc.stdout.readline, b''):
        log.write(line)
        log.flush()
        print(line.decode('utf-8', errors='replace'), end='', flush=True)
    code = proc.wait()
print('\nPipeline exit:', code, flush=True)
raise SystemExit(code)
