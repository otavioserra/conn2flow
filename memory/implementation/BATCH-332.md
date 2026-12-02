---
id: "BATCH-332"
title: "REQ-323 — Exclusão de dados do usuário (LGPD/Meta): página pública, autoatendimento, callback da Meta e hooks"
status: "implemented-pending-review"
date: "2026-12-02"
author: "executor"
target_repo: "conn2flow"
request: "REQ-323"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Páginas /exclusao-de-dados/ e /en/data-deletion/ com recibo sem PII, exclusão no /perfil-usuario/ com trava do último admin, POST /_api/auth/meta-data-deletion e URLs no bloco da Meta."
summary_medium: "Publicado no Central e no Distribuído do Lab. Chromium/HTTP 5/5: callback assinado 200/403/400/405 e idempotente; usuário descartável anonimizado com recibo concluído."
---

# BATCH-332 — REQ-323

Core `conn2flow`. Branch `feat/req-323-exclusao-dados-usuario-lgpd-meta` sobre a ponta da `feat/req-322-login-social-ux-teste-e-usuarios-email` (`7574b036`). Adendo sequencial ao pacote REQ-322 + Site REQ-175. Topologia dupla, autonomia `autonomo_monitorado`. Páginas e HTML novos: esteira completa nos dois alvos. [REQ-323](../human-requests/req-323.md)

## Implementação

- **Biblioteca `usuario-exclusao`** (`gestor/bibliotecas/usuario-exclusao.php`, registrada em `config.php`). Fluxo único: filtro `perfil-usuario`/`usuario.excluir-dados.validar` → recibo `em_andamento` → ação `perfil-usuario`/`usuario.excluir-dados` (o projeto limpa as tabelas dele com o e-mail ainda disponível) → anonimização no Core → recibo `concluida`. Banco por adaptador injetável (`$_GESTOR['usuario-exclusao-db']`), como a fila de comunicação.
- **Anonimização.** `usuarios`: `nome`/`nome_conta`/`primeiro_nome` = "Usuário Excluído", `id`/`usuario` = `deleted_<id>_<hash12>`, `email` = `deleted_<id>_<hash12>@anonymized.invalid`, senha vazia, todos os campos `two_factor_*` zerados, `status='D'`. Apaga `usuarios_provedores` e `usuarios_tokens` do usuário; chaves de API viram `status='R'`.
- **Trava do último administrador.** Perfil `administradores` ativo sem outro administrador ativo não sai: o cartão mostra o aviso no lugar do botão e o servidor recusa (`last-admin`).
- **Recibo sem PII** (`usuarios_exclusoes`, migração `20261202183000`): `confirmation_code` (32 hex, único), `id_usuarios` (NULL quando a Meta pede por alguém que não existe), `origem` (`self_service`/`meta_callback`), `status`, `referencia_hash` (`sha256` do uid do provedor, para o callback repetido devolver o mesmo recibo) e datas em UTC.
- **Páginas públicas** `exclusao-de-dados` (PT-BR `exclusao-de-dados/`, EN `data-deletion/`, mesmo recurso, caminho por idioma): instruções, o que sai, o que pode ficar e o caso do Facebook; com `?code=` mostram só código, status e data (UTC); código desconhecido mostra aviso.
- **Autoatendimento** no `/perfil-usuario/` (aba Dados pessoais): cartão de zona de perigo + `<dialog>` UI 3.0 com senha atual (`password_verify`) ou, sem senha local, a frase "EXCLUIR MINHA CONTA"/"DELETE MY ACCOUNT" + sessão com menos de 30 min. AJAX `excluir-conta` (POST; CSRF global do `global.js`), encerra a sessão (tokens + cookies) e redireciona para o recibo.
- **Callback da Meta** `POST /_api/auth/meta-data-deletion`: valida `signed_request` (HMAC-SHA256 com `OAUTH_META_APP_SECRET`, `hash_equals`); malformado/algoritmo → 400, assinatura inválida ou segredo ausente → 403, GET → 405; responde JSON cru `{"url","confirmation_code"}` com o host da requisição (REQ-321); recusa do projeto/último admin → 409.
- **`/admin-environment/`**: bloco da Meta mostra, com botão copiar, a URL de instruções e a URL de callback (PT-BR/EN).

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit | `ExclusaoDadosReq323Test` 7/7 (106 asserções, SQLite + dublês de hook em processo separado): signed_request válido/forjado/malformado/algoritmo/sem segredo, anonimização e limpeza, hooks e recusa do projeto, trava do último admin, idempotência do callback, frase sem senha, rotas/páginas/variáveis/URLs. Suíte completa no export LF: 2.178 testes sem falha. |
| Vitest | 757/757 na suíte; `perfil-usuario.exclusao-req323` 4/4 (senha, frase, sem `<form>` aninhado, campo vazio/cancelar). |
| Migrações | `db:check-migrations` do core OK; a colisão com o projeto (abaixo) só apareceu no pipeline. |
| Lab | `manager:update-all --transport=ssh` nos dois alvos; tabela e páginas criadas no Central. |
| Chromium/HTTP | 5/5 ([roteiro](../validation/req323/lab.cjs), [resultado](../validation/req323/lab.json)): páginas públicas 200 a 390 px sem marcador cru e com aviso para código inexistente; URLs no bloco da Meta; callback 400/403/200/405, contrato `{url, confirmation_code}`, idempotente, recibo `concluida` sem o uid; autoatendimento com usuário descartável: senha errada recusada no diálogo, senha certa → `/en/data-deletion/?code=…` concluída e sessão encerrada. No banco: `status=D`, `deleted_<id>_…`, senha vazia. |

## Ocorrências na publicação

1. **Versão de migração duplicada entre Core e projeto.** `20261202120000` já existe no Site (`create_distributed_profile_module_scopes`). O Central recusou; o Distribuído aplicou. Renomeada para `20261202183000`. No Distribuído o arquivo antigo (criado nesta sessão) ficou no destino e o Phinx recusou duas classes iguais: removi só esse arquivo no Lab (`local: true`, autorização de teste do Lab) e republiquei; a nova migração sai pelo `hasTable`.
2. **`<form>` aninhado.** A página do perfil já está dentro do formulário do Gestor; o navegador descartou o `<form>` do diálogo, o botão enviava o formulário de fora (302) e o JS quebrava. Trocado por `div` + botão `type="button"` + Enter; Vitest cobre.
3. **Registro PT-BR do `/perfil-usuario/` no Lab com `user_modified=1`** (herdado do layout por perfil removido na Site REQ-175): o pipeline guardou o HTML novo em `html_updated` e manteve o antigo no ar. O EN recebeu o cartão. A sobrescrita direta desse registro foi bloqueada pela política de ações destrutivas do agente e **fica para o operador** (aplicar a atualização pendente da página `perfil-usuario` PT-BR pela tela de páginas, ou autorizar o `UPDATE paginas SET html=html_updated, html_updated=NULL, user_modified=0 WHERE id_paginas=186`). O autoatendimento foi validado pela rota EN.
4. Datas do recibo passaram a UTC explícito (o PHP e o MariaDB do Lab estão em fusos diferentes).

## Pendências

- Operador: registro PT-BR do `/perfil-usuario/` no Lab (item 3) e a mesma verificação em produção, se a página tiver `user_modified=1` por causa do layout por perfil.
- Cadastrar no app da Meta a URL de callback (ou de instruções) quando o app for ao ar; o teste com `signed_request` real da Meta depende disso.
- Projetos (`conn2flow-site`, `lumix`): ouvir `usuario.excluir-dados` para cancelar assinatura, hospedagem e dados próprios — ainda não implementado nos projetos.
- Revisão do Macro-Arquiteto e homologação humana.

## Relatório para o AI Workspace (REQ-081)

1. **Contexto.** Core `conn2flow`, REQ-323 / BATCH-332, implementação + Lab, adendo ao pacote REQ-322/REQ-175.
2. **Dificuldades.** (a) `db:check-migrations` só olha o core; a colisão de versão com o projeto apareceu no deploy. (b) Arquivo de migração renomeado fica no destino (DEC-136) e quebra o Phinx. (c) `<form>` aninhado dentro da página do Gestor. (d) Hash Argon2 com `$` passado por SSH em aspas duplas foi expandido pelo shell remoto; resolvido mandando o SQL por stdin. (e) `user_modified=1` herdado de edição de layout por perfil prende o HTML do Core em `html_updated`.
3. **Lacunas nas skills.** `c2f-database-operations` não manda checar versão de migração contra os projetos; `c2f-html-css-pages-and-components` não alerta que conteúdo de página do Gestor já está num `<form>`; `c2f-shell-and-windows-traps` não cobre `$` em SQL via SSH.
4. **Solução medida.** Versão nova + remoção do artefato no Lab; `div` no diálogo; SQL por stdin; validação pela rota EN.
5. **Sugestões.** `db:check-migrations --project=<id>` comparando core + projeto; acrescentar as armadilhas (c) e (d) às skills citadas.
