"""Undo only this pipeline's timestamp/EOL noise, using its exact pre-pipeline snapshot."""
from pathlib import Path
import json
import zipfile

root = Path(__file__).resolve().parents[3]
snapshot = Path((root / 'memory/raw/active/req346-pipeline-snapshot.txt').read_text())
with zipfile.ZipFile(snapshot) as archive:
    for relative in ['gestor/assets/minify-manifest.json', 'gestor/db/data/schema-metadata.json']:
        path = root / relative
        before = archive.read(relative)
        old = json.loads(before)
        new = json.loads(path.read_bytes())
        if relative.endswith('schema-metadata.json'):
            old.pop('generated_at')
            new.pop('generated_at')
        assert old == new, 'Unexpected semantic modification: ' + relative
        path.write_bytes(before)
        print('Restored exact own generated timestamp/EOL noise:', relative)
