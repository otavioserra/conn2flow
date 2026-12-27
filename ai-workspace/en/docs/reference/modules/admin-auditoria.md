---
title: "admin-auditoria module"
description: "Read-only view of the administrative actions on the installation."
section: reference
module: admin-auditoria
sources:
  - gestor/modulos/admin-auditoria/admin-auditoria.php
  - gestor/modulos/admin-auditoria/admin-auditoria.js
  - gestor/modulos/admin-auditoria/admin-auditoria.json
  - gestor/bibliotecas/auditoria.php
  - gestor/db/migrations/20261227120000_create_auditoria_eventos_table.php
verified_at: a4eac0149
---

# admin-auditoria module

Shows who changed access, two-step verification, sessions, API keys, and settings on this installation, with time, channel, and result. It does not change, export, or delete anything.

## How to use

Open admin-auditoria/ (System Administration menu). Filter by subject, result, channel, account number, and period; **Details** shows what changed. Recording starts with the version that created the table: anything earlier is only in the files under `gestor/logs/`.

Only the `administradores` profile receives the module. A custom administrative profile that has every other sensitive module keeps administering as before. To grant the module, to itself or to another profile, it also needs every sensitive item in use on the installation; the grant is recorded.

## Technical reference

The page handles `painel` and AJAX accepts only `eventos`, over POST. Both entries check `gestor_acesso(false, 'admin-auditoria')`.

`auditoria_registrar($acao, $campos)` writes one row to `auditoria_eventos` after the action. The functions that already logged to files (`autoridade_auditar()`, `ambiente_segredos_auditar()`, `cadastro_convite_auditar()`) call it, so new code normally only needs those. A new action must be added to `AUDITORIA_ACOES`, with its fields and the format of each one: an action or field outside the map is discarded.

| Class | Examples |
| --- | --- |
| `concessoes` | accounts, profiles, catalog, plugins, API profiles, invitations |
| `fatores` | two-step verification, refused passkey |
| `sessoes` | session ended by its owner |
| `pat` | API key created or revoked |
| `configuracao` | names of the `.env` keys that changed, authorization mode |

Results: `ok`, `recusado`, `falhou`, and `incerto` (the write may or may not have happened).

`AUDITORIA_RETENCAO_DIAS` in `.env` states how many days to keep. The default `0` keeps everything. The value only makes the page count the older events.

## Confirmed limitations

> [!CAUTION]
> Recording is best effort: if it fails, the action goes on and the failure goes to the PHP error log. A crash between the action and the record loses the event. There is no seal against changes made directly in the database.

- IP, browser, name, e-mail, written reason, and values are never recorded. The author's name is read when the page is viewed.
- Each installation sees only its own events. Those recorded before it had an `INSTALACAO_ID` are kept and shown as a count.
- A distributed database connection neither writes nor reads.
- Ordinary sign-out, password change, and password sign-in attempts do not generate events.
- A refusal to a visitor without an account, such as an invalid invitation, stays only in the files under `gestor/logs/`: the visitor could repeat it without limit. A refused passkey is recorded while the sign-in attempt limit applies.

## See also

- [Logs](../libraries/log.md)
- [User profiles](usuarios-perfis.md)
