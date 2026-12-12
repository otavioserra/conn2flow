"""REQ-350: confere metadados da release gestor-v3.1.9, SHA-256 do gestor.zip e bytes empacotados da REQ-349.

Uso: python req350-release-verify.py <run_id>
"""
import hashlib
import json
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')
root = Path(__file__).resolve().parents[3]
raw = root / 'memory/raw/active'
tag = 'gestor-v3.1.9'
run_id = sys.argv[1]


def output(*args):
    return subprocess.check_output(args, cwd=root)


run = json.loads(output('gh', 'run', 'view', run_id, '--json', 'databaseId,conclusion,status,url,headSha,createdAt,updatedAt,jobs'))
assert run['status'] == 'completed' and run['conclusion'] == 'success', run['conclusion']
latest = json.loads(output('gh', 'api', 'repos/otavioserra/conn2flow/releases/latest'))
assert latest['tag_name'] == tag and not latest['draft'] and not latest['prerelease'], latest['tag_name']
asset_names = {asset['name'] for asset in latest['assets']}
assert {'gestor.zip', 'gestor.zip.sha256'} <= asset_names
dest = Path(tempfile.mkdtemp(prefix='c2f-req350-release-'))
subprocess.run(['gh', 'release', 'download', tag, '--dir', str(dest), '--pattern', 'gestor.zip*'], cwd=root, check=True)
archive = dest / 'gestor.zip'
actual = hashlib.sha256(archive.read_bytes()).hexdigest()
expected = (dest / 'gestor.zip.sha256').read_text().split()[0]
assert actual == expected
verified = []
with zipfile.ZipFile(archive) as package:
    assert "'3.1.9'" in package.read('config.php').decode()
    for relative in ['modulos/forms/forms.widget.php', 'bibliotecas/formulario.php', 'bibliotecas/oauth.php',
                     'modulos/perfil-usuario/perfil-usuario.php', 'assets/interface/formulario.min.js']:
        expected_bytes = output('git', 'show', tag + ':gestor/' + relative)
        assert package.read(relative) == expected_bytes, 'Packaged source differs: ' + relative
        verified.append(relative)
report = {'tag': tag, 'latest': True, 'releaseUrl': latest['html_url'], 'tagCommit': run['headSha'],
          'workflowUrl': run['url'], 'workflowConclusion': run['conclusion'],
          'workflowCreatedAt': run.get('createdAt'), 'workflowUpdatedAt': run.get('updatedAt'), 'assets': [
              {'name': item['name'], 'size': item['size'], 'url': item['browser_download_url']} for item in latest['assets']],
          'sha256': actual, 'checksumMatches': True, 'packagedVersion': '3.1.9', 'sourcesMatchTag': verified,
          'localArtifactDirectory': str(dest)}
(raw / 'req350-release-verified.json').write_text(json.dumps(report, indent=2, ensure_ascii=False) + '\n', encoding='utf-8')
(raw / 'req350-workflow.json').write_text(json.dumps(run, indent=2, ensure_ascii=False) + '\n', encoding='utf-8')
print(json.dumps(report, indent=2, ensure_ascii=False))
