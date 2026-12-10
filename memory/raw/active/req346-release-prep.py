"""Prepare synchronized release prose and the LF Demo checksum for authorized source files."""
from pathlib import Path
import hashlib
import subprocess

root = Path(__file__).resolve().parents[3]
for name in ['README.md', 'README-PT-BR.md']:
    path = root / name
    data = path.read_bytes()
    assert data.count(b'v3.1.6') == 2
    path.write_bytes(data.replace(b'v3.1.6', b'v3.1.7'))
entries = {
    'CHANGELOG.md': '''## [3.1.7] - 2026-12-10

### Fixed
- Public pages of distributed modules on the Central, such as contact and subscription pages, are accessible to visitors again, including their public AJAX handlers. Administrative routes keep their 403 boundary outside an authorized profile or validated distributed context (REQ-346).
- Resource updates preserve creation and modification dates when the source omits them; redeploying unchanged content no longer changes its publication chronology (REQ-345 / BL-052).

### Changed
- Memory archiving supports recursive folders, separate preserved originals and compacted summaries, and a thematic folder catalog (REQ-341).

''',
    'CHANGELOG-PT-BR.md': '''## [3.1.7] - 2026-12-10

### Fixed
- Páginas públicas de módulos distribuídos no Central, como contato e assinatura, voltam a abrir para visitantes, inclusive seus handlers AJAX públicos. Rotas administrativas mantêm o bloqueio 403 fora de perfil autorizado ou contexto distribuído validado (REQ-346).
- Atualizações de recursos preservam as datas de criação e modificação quando a fonte as omite; republicar conteúdo inalterado não muda mais a cronologia de publicação (REQ-345 / BL-052).

### Changed
- O arquivamento de memória suporta pastas recursivas, originais preservados separados de sínteses compactadas e catálogo de pastas temáticas (REQ-341).

''',
}
for name, entry in entries.items():
    path = root / name
    data = path.read_bytes()
    eol = b'\r\n' if b'\r\n' in data else b'\n'
    marker = b'## [3.1.6]'
    assert data.count(marker) == 1
    path.write_bytes(data.replace(marker, entry.encode().replace(b'\n', eol) + marker))
subprocess.run(['php', 'ai-workspace/en/scripts/releases/version.php', 'patch'], cwd=root, check=True)

allow = root / 'cli/demo-wasm.allowlist'
data = allow.read_bytes()
eol = b'\r\n' if b'\r\n' in data else b'\n'
lines = data.decode().splitlines()
for filename in ['gestor.php', 'config.php']:
    matches = [i for i, line in enumerate(lines) if line.endswith('  ' + filename)]
    assert len(matches) == 1
    content = (root / 'gestor' / filename).read_bytes().replace(b'\r\n', b'\n')
    lines[matches[0]] = hashlib.sha256(content).hexdigest() + '  ' + filename
allow.write_bytes(eol.join(line.encode() for line in lines) + eol)
print('\nRelease prose, config version and two authorized Demo hashes prepared.')
