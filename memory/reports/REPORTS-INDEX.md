# Reports Index

Relatórios de sessão, do mais recente para o mais antigo. Convenções e critério de quando escrever
em [README.md](README.md).

Máximo de 10 correntes; os anteriores vão para `archive/` e permanecem listados aqui em uma linha.

## Correntes

| Data | Relatório | Lotes | Em uma linha |
| --- | --- | --- | --- |
| 2026-12-27 | [Inventário de auditoria do Core](REPORT-2026-12-27-req-444-inventario-auditoria.md) | BATCH-454 | Eventos já emitidos, destinos, dados sensíveis e lacunas L1 a L13, base da DEC-141 |
| 2026-12-13 | [Auditoria de segurança e hardening do Core](SECURITY-AUDIT-CORE-REQ353.md) | BATCH-363 | 37 achados mapeados; 4 críticos e os altos de XSS e CSRF corrigidos com teste, 3 mudanças amarelas com interruptor no `.env`, zona vermelha e C-TLS-001 pendentes de decisão humana. |
| 2026-12-13 | [Auditoria UI 3.0 do Core, tipografia e navegação](UI3-AUDIT-CORE-REQ352.md) | BATCH-362 | Select nativo blindado, tokens tipográficos, cinco componentes de navegação e 37 módulos conformados com guarda permanente; Vitest 926/926 e Chromium 48 medições sem erro. |
| 2026-09-02 | [Paridade visual entre o editor e a página publicada](REPORT-2026-09-02-paridade-visual-tailwind.md) | BATCH-158, BATCH-160, BATCH-161 | Seis defeitos por trás de "três renderizações diferentes": o editor filtrava a captura de CSS contra folhas que o runtime não recebe, e isso apagava em silêncio as regras dos templates inseridos. Publicada saiu de 99 para 5 classes sem regra; 24 tags de CDN eliminadas; uma correção foi barrada — corretamente — pelo contrato do CR-002. |
