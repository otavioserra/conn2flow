# Batch Index — histórico: BATCH-363

Movido de [BATCH-INDEX.md](../BATCH-INDEX.md) em 2026-12-27, na abertura do BATCH-454. Linha completa, sem alteração de status; só os links foram ajustados para esta pasta.

| Batch | Status | Escopo | Alvo de validação | Observações |
| --- | --- | --- | --- | --- |
| BATCH-363 | implemented-pending-review | REQ-353 · auditoria de segurança (37 achados) e hardening do Core, par da Site `REQ-243` | [BATCH-363.md](../BATCH-363.md) | 4 críticos e os altos de XSS/CSRF corrigidos; 3 mudanças amarelas com interruptor no `.env`; zona vermelha pendente. Vitest 926/926; PHPUnit 29 falhas conhecidas + 2 novas corrigidas (suíte completa não repetida). Worktree `conn2flow-req352`, sem push/release/produção. [Relatório](../../reports/SECURITY-AUDIT-CORE-REQ353.md). |
