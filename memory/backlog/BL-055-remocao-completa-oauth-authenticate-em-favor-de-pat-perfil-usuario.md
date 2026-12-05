---
id: "BL-055"
title: "BL-055 — Remoção Completa do Fluxo Legado oauth-authenticate em Favor de Chaves PAT Diretas em /perfil-usuario/"
status: "READY"
date: "2026-12-03"
author: "architect"
target_repo: "conn2flow"
summary_short: "Remove completamente o fluxo legado oauth-authenticate/oauth-authenticate-2fa do Core, consolidando chaves PAT direto em /perfil-usuario/."
summary_medium: "Por diretriz do Engenheiro Chefe Humano, aposenta e deleta integralmente a autenticação OAuth legada (oauth-authenticate e oauth-authenticate-2fa em perfil-usuario, api.php, gestor.php, sitemap.php e docs), mantendo a geração direta de PAT no painel do perfil do usuário como caminho único."
---

# BL-055 — Remoção Completa do Fluxo Legado `oauth-authenticate` em Favor de Chaves PAT Diretas em `/perfil-usuario/`

- **Tipo:** Simplificação Arquitetural / Segurança / Remoção de Legado (`conn2flow` Core)
- **Status:** `READY` *(Autorizado em princípio pelo Engenheiro Chefe Humano em 2026-12-03 — inclusive deleção explícita para fins da `DEC-136`)*
- **Criado em:** 2026-12-03
- **Origem:** Engenheiro Chefe Humano

---

## Relato Literal de Origem

> "Ah, uma coisa que eu acabei de pensar aqui: como agora a gente gera PAT diretamente pelo painel do perfil do usuário, eu acho que a gente não tem que ter mais o acesso usando o `oauth-authenticate`, que é a nossa forma primária de criar chave. Deleta essa função do sistema, pode deletar completamente. É melhor usar do perfil, porque do perfil é melhor. Então inclui isso aí no backlog do core do sistema que eu lembrei aqui. Aí, uma hora que eu tiver tempo, eu vou lá e faço."

---

## Escopo Mapeado para Remoção Completa (Quando Promovido a `REQ-XXX`)

1. **Módulo `perfil-usuario` e Páginas Públicas Legadas**:
   - Remover rotas, handlers e funções de `oauth-authenticate` e `oauth-authenticate-2fa` em `gestor/modulos/perfil-usuario/perfil-usuario.php` e `gestor/modulos/perfil-usuario/perfil-usuario.json`.
   - Deletar os templates/recursos de página `gestor/modulos/perfil-usuario/resources/{pt-br,en}/pages/oauth-authenticate/` e `oauth-authenticate-2fa/`.
2. **Controladores Core (`api.php`, `gestor.php`, `sitemap.php`)**:
   - Remover endpoints/rotas de callback e emissão OAuth legada em `gestor/controladores/api/api.php`, `gestor/bibliotecas/gestor.php` e exclusões obsoletas em `gestor/bibliotecas/sitemap.php`, mantendo intacta a validação e geração de **PAT (Personal Access Tokens)** via `/perfil-usuario/`.
3. **Sincronização de Recursos, `DEC-136` e Suíte de Testes**:
   - Recompilar `PaginasData.json`, `VariaveisData.json` e `.tailwind-build-manifest.json` (`c2f resources:sync` / `c2f css:rebuild`), declarando a retirada autorizada (`deletar` em `schema-metadata.json` / `--confirmar-retirada` conforme `DEC-136`).
   - Atualizar `tests/Unit/PHP/PerfilUsuarioTelasPublicasTest.php`, `tests/Unit/PHP/SitemapTest.php` e a documentação em `ai-workspace/{pt-br,en}/docs/reference/api/{index.md,oauth.md}` e `modules/perfil-usuario.md` consolidando o PAT do perfil como mecanismo oficial único.
