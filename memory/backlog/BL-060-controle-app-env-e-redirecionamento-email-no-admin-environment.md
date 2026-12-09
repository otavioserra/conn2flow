# BL-060 — Controle de `APP_ENV` e Ativação/Desativação de Redirecionamento de E-mails no `/admin-environment/`

- **ID:** `BL-060`
- **Repositório:** `conn2flow` Core (`c:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`)
- **Origem:** Operação de testes em `dev.snapphoton.com` em 2026-12-08 (precisou editar `.env` manualmente para definir `APP_ENV=staging` e destravar `MAIL_REDIRECT_TO`)
- **Prioridade:** Média
- **Status:** Backlog

---

## Problema

Hoje, quando um ambiente de homologação/dev (ex.: `dev.snapphoton.com`, `beta.conn2flow.com`) não tem `APP_ENV` definido no `.env`, o Core assume `APP_ENV=production` e trava o campo `MAIL_REDIRECT_TO` no `/admin-environment/`. Para ativar o redirecionamento de e-mails de teste, o administrador precisa acessar o servidor via SSH e editar o `.env` manualmente.

## Comportamento Desejado

1. **Seletor/controle de ambiente (`APP_ENV`) no `/admin-environment/`:**
   - Permitir que o administrador visualize e altere `APP_ENV` diretamente pelo painel (ex.: `production`, `staging`, `development`), gravando no `.env` com confirmação explícita quando houver troca de/para `production`.
2. **Toggle prático para Redirecionamento de E-mails (`MAIL_REDIRECT_TO`):**
   - Botão/interruptor no card de redirecionamento de e-mails para ativar/desativar rapidamente o redirecionamento (incluindo atalho seguro para alternar `production` ↔ `staging` quando o administrador confirmar que se trata de ambiente de testes/staging).
   - Manter a trava de segurança em produção (alerta visual claro + confirmação explícita para evitar ativação acidental em ambiente produtivo real).
3. **Alinhamento com `admin-comunicacao`:**
   - Garantir que o estado exibido em `/admin-environment/` e `/admin-comunicacao/` permaneça sincronizado em PT-BR e EN.

## Arquivos Principais Envolvidos

- `gestor/modulos/admin-environment/` (PHP, HTML PT-BR/EN, JSON, JS)
- `gestor/bibliotecas/comunicacao.php`
- Testes unitários de persistência em `.env` e guarda de produção.
