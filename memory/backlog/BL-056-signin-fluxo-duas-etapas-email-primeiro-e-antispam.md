# BL-056 — Evolução de `/signin/` para Fluxo em 2 Etapas (E-mail Primeiro + Código Direto / Senha + Anti-Spam)

- **Status:** `backlog` *(previsto para v3.2)*
- **Repositório:** `conn2flow` (Core)
- **Origem:** Homologação humana de 2FA e Login Social em 2026-12-03.

## Motivação
Hoje `/signin/` exibe a alternância entre "Entrar com Senha" e "Entrar com Código por E-mail" na mesma etapa inicial, e o 2FA só entra após usuário + senha. Sistemas modernos (Google, Notion, Linear) adotam um fluxo em 2 passos onde o usuário informa primeiro apenas o **e-mail**, reduzindo atrito e spam, e na etapa seguinte o sistema oferece a forma mais adequada (código direto por e-mail, senha ou provedor social vinculado).

## Ideia de Escopo (v3.2)
1. Opção configurável em `/admin-environment/` para fluxo `/signin/` em 2 etapas (e-mail primeiro ➔ escolha/detecção de método).
2. Rate-limit e proteção anti-spam reforçada no disparo de códigos por e-mail (por IP + por e-mail + cooldown visível).
3. Preservar retrocompatibilidade total com o fluxo tradicional (usuário + senha + 2FA TOTP/e-mail) e com o iframe distribuído.
