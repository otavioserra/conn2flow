"""REQ-347: atualiza artefatos MDD preservando EOL e encoding."""
from pathlib import Path

root = Path(__file__).resolve().parents[3]
m = root / 'memory'


def edit(rel, pairs):
    p = m / rel
    b = p.read_bytes().decode('utf-8')
    crlf = '\r\n' in b
    t = b.replace('\r\n', '\n')
    for old, new in pairs:
        assert t.count(old) == 1, (rel, old[:60])
        t = t.replace(old, new)
    if crlf:
        t = t.replace('\n', '\r\n')
    p.write_bytes(t.encode('utf-8'))


edit('human-requests/req-347.md', [
    ('status: "ready-for-intake"', 'status: "implemented-pending-review"'),
    ('- [ ] Commit `4075ffcd` integrado limpo na `main` do Core sem regressões.',
     '- [x] Commit `4075ffcd` integrado limpo na `main` do Core sem regressões.'),
    ('- [ ] PHPUnit completo Linux LF e Vitest com **0 falhas**.',
     '- [x] PHPUnit completo Linux LF e Vitest com **0 falhas** (2.392 / 793).'),
    ('- [ ] Lab `conn2flow.local` validado no Chromium (1280 e 390 px): filtro de idiomas funcionando em `/admin-paginas/` e `/publisher-pages/`.',
     '- [x] Lab `conn2flow.local` validado no Chromium (1280 e 390 px): filtro de idiomas funcionando em `/admin-paginas/` e `/publisher-pages/`.'),
    ('- [ ] Evidências registradas em `BATCH-357.md` e commit seletivo na `main` (produção intocada).',
     '- [x] Evidências registradas em [BATCH-357.md](../implementation/BATCH-357.md) e commit seletivo na `main` (produção intocada).'),
])

edit('human-requests/CURRENT.md', [
    ('  - [req-347.md](req-347.md) (`BATCH-357`, `ready-for-intake` em 2026-12-10, Core — Dupla / Autônomo Monitorado, coordenada com Site `REQ-204`): Integração limpa na `main` do Filtro Global de Idiomas nas Listagens (`REQ-306` / commit `4075ffcd` da branch `feat/req-306-listagem-idiomas-e-ai-assistant`), PHPUnit/Vitest e validação visual no Lab `conn2flow.local` (produção intocada).',
     '  - [req-347.md](req-347.md) ([BATCH-357](../implementation/BATCH-357.md), `implemented-pending-review` em 2026-12-10, Core — Dupla / Autônomo Monitorado, coordenada com Site `REQ-204`): filtro global de idiomas nas listagens (`REQ-306` / `4075ffcd`) integrado na `main`, asset `interface` 1.1.8. PHPUnit Linux LF 2.392 testes e Vitest 793, zero falhas; Lab `conn2flow.local` validado no Chromium 1280/390 px em `/admin-paginas/` e `/publisher-pages/`. Sem push, release ou produção; revisão e homologação humana pendentes.'),
])

edit('implementation/BATCH-INDEX.md', [
    ('| --- | --- | --- | --- | --- |\n| BATCH-356 |',
     '| --- | --- | --- | --- | --- |\n| BATCH-357 | implemented-pending-review | REQ-347 · filtro global de idiomas nas listagens (porte do `4075ffcd`) | [BATCH-357.md](BATCH-357.md) | PHPUnit LF 2.392 e Vitest 793 sem falhas; Lab Chromium 4/4 (admin-paginas, publisher-pages; 1280/390). Sem push/release/produção. |\n| BATCH-356 |'),
])

edit('validation/VALIDATION-CHECKLIST.md', [
    ('# Validation Checklist\n\n## BATCH-356 — REQ-346',
     '# Validation Checklist\n\n## BATCH-357 — REQ-347\n\n'
     '- [x] Fontes do `4075ffcd` na main; conflito só de versão (`interface` 1.1.8); derivados regenerados pelo pipeline.\n'
     '- [x] PHPUnit Linux LF: 2.392 testes, 31.822 asserções, zero falhas (7 pulados). Vitest 793/793.\n'
     '- [x] `manager:update-all --target=conn2flow-site-local --transport=ssh` EXIT 0 (Categoria C, com CSS).\n'
     '- [x] Chromium 1280/390 px: `/admin-paginas/` e `/publisher-pages/` — Todos = pt-br + en, filtros só com o idioma escolhido, persistência, 0 erros de console, 0 HTTP ≥ 400, 0 rolagem horizontal.\n'
     '- [x] Nenhuma conexão com produção, push ou release.\n'
     '- [ ] Revisão do Macro-Arquiteto e homologação humana.\n\n'
     '[Relatório](../implementation/BATCH-357.md) · [Chromium](evidence-req347/lab-results.json)\n\n'
     '## BATCH-356 — REQ-346'),
])

p = m / '04-memory-engineering-execution.md'
b = p.read_bytes().decode('utf-8')
nl = '\r\n' if '\r\n' in b else '\n'
entry = [
    '',
    '### REQ-347 / BATCH-357 — porte do filtro de idiomas (2026-12-10)',
    '',
    '- **Porte de commit antigo**: `git diff --binary <base> <commit> -- <fontes>` + `git apply -3`, deixando de fora derivados (`*.min.js`, `*.precompiled.css`, `db/data/`, manifests) e regenerando com `assets:minify` + `resources:sync`. Conflito típico é só a versão do asset.',
    '- **`schema-metadata.json` está na allowlist do Demo** e o `manager:update-all` regrava seu `generated_at`: antes do commit, comparar `git diff --binary HEAD` com o patch testado e restaurar o carimbo.',
]
if not b.endswith(nl):
    b += nl
b += nl.join(entry) + nl
p.write_bytes(b.encode('utf-8'))
print('ok')
