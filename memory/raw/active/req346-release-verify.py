"""Verify official GitHub release metadata, artifact SHA-256 and packaged source bytes."""
import hashlib
import json
import subprocess
import tempfile
import zipfile
from pathlib import Path

root = Path(__file__).resolve().parents[3]
raw = root / 'memory/raw/active'
tag = 'gestor-v3.1.7'
def output(*args):
    return subprocess.check_output(args, cwd=root)

run = json.loads(output('gh', 'run', 'view', '48601704413', '--json', 'databaseId,conclusion,status,url,headSha,jobs'))
assert run['status'] == 'completed' and run['conclusion'] == 'success'
latest = json.loads(output('gh', 'api', 'repos/otavioserra/conn2flow/releases/latest'))
assert latest['tag_name'] == tag and not latest['draft'] and not latest['prerelease']
asset_names = {asset['name'] for asset in latest['assets']}
assert {'gestor.zip', 'gestor.zip.sha256'} <= asset_names
dest = Path(tempfile.mkdtemp(prefix='c2f-req346-release-'))
subprocess.run(['gh', 'release', 'download', tag, '--dir', str(dest), '--pattern', 'gestor.zip*'], cwd=root, check=True)
archive = dest / 'gestor.zip'
actual = hashlib.sha256(archive.read_bytes()).hexdigest()
expected = (dest / 'gestor.zip.sha256').read_text().split()[0]
assert actual == expected
verified = []
with zipfile.ZipFile(archive) as package:
    assert "'3.1.7'" in package.read('config.php').decode()
    for relative in ['gestor.php', 'controladores/atualizacoes/atualizacoes-banco-de-dados.php']:
        expected_bytes = output('git', 'show', tag + ':gestor/' + relative)
        assert package.read(relative) == expected_bytes, 'Packaged source differs: ' + relative
        verified.append(relative)
report = {'tag': tag, 'latest': True, 'releaseUrl': latest['html_url'], 'tagCommit': run['headSha'],
          'workflowUrl': run['url'], 'workflowConclusion': run['conclusion'], 'assets': [
              {'name': item['name'], 'size': item['size'], 'url': item['browser_download_url']} for item in latest['assets']],
          'sha256': actual, 'checksumMatches': True, 'packagedVersion': '3.1.7', 'sourcesMatchTag': verified,
          'localArtifactDirectory': str(dest)}
(raw / 'req346-release-verified.json').write_text(json.dumps(report, indent=2) + '\n', encoding='utf-8')
(raw / 'req346-workflow.json').write_text(json.dumps(run, indent=2) + '\n', encoding='utf-8')
print(json.dumps(report, indent=2))
