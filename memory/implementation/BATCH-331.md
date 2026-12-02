---
id: "BATCH-331"
title: "REQ-322 — Login Social: guias sem marcador cru, Testar conexão, /signin/ com social primeiro e E-mail em /usuarios/"
status: "implemented-pending-review"
date: "2026-12-02"
author: "executor"
target_repo: "conn2flow"
request: "REQ-322"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Guias do Login Social dentro da seção de cada provedor, teste de conexão real exigido para o botão no /signin/, social antes do login local com logos oficiais e coluna E-mail em /usuarios/."
summary_medium: "Publicado no Central e no Distribuído do Lab. Google e Meta validados com as credenciais do Lab; Chromium 12/12 em PT-BR/EN a 1280 e 390 px."
---

# BATCH-331 — REQ-322

Core `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-322-login-social-ux-teste-e-usuarios-email` sobre `feat/req-321-oauth-host-sessao-distribuida-e-select-editbar` (`e0fc527c`). Pacote conjunto com a Site REQ-175 / BATCH-168. Topologia dupla, autonomia `autonomo_monitorado`. O diff tem HTML e classes Tailwind novas: a primeira publicação usou a esteira completa; as duas rodadas seguintes, só PHP/JS sem classe nova, usaram `--skip-css`. [REQ-322](../human-requests/req-322.md)

## Implementação

- **Frente 1 — marcadores crus.** Causa: `modelo_var_troca` troca só a primeira ocorrência, e `#oauth-google-redirect-uri#` / `#oauth-meta-redirect-uri#` aparecem duas vezes (guia da REQ-321 + campo). O campo saía cru. Agora todos os marcadores do Login Social saem de `admin_environment_oauth_marcadores()` e vão por `modelo_var_troca_tudo`. Cada guia mudou para dentro da seção do seu provedor (`#auth-google-section` / `#auth-meta-section`), então o switch esconde guia e campos juntos; o aviso fixo sem variável que repetia o guia saiu.
- **Frente 2 — Testar conexão.** `oauth_testar_credenciais()` em `bibliotecas/oauth.php`, com HTTP injetável. Google: troca de código inválido no endpoint de token **sem `redirect_uri`**; `invalid_grant` prova cliente aceito, `invalid_client` recusa. Meta: `client_credentials` no Graph. AJAX `testar-oauth` (POST; CSRF global do Gestor) grava as credenciais testadas e `AUTH_METHOD_<P>_TESTED=true`; na falha nada é gravado. O salvamento zera o teste quando o provedor sai desligado ou a credencial muda (`admin_environment_oauth_teste_reset`); salvamento de outra aba não grava as flags. O selo na tela acompanha edição, desligar e religar.
- **Trava no login.** `oauth_provedor_disponivel()` = `ACTIVE` e `TESTED`. Vale no `/signin/`, no bloco de contas sociais do perfil, no `/social-login/` (URL direta) e no vínculo de conta.
- **Frente 3 — /signin/.** `#login-social#` foi para o topo do formulário (páginas e componentes, PT-BR/EN). Componente `perfil-usuario-login-metodos` com um bloco por provedor: SVG oficial multicolorido do Google e o "f" `#1877F2` do Facebook, botões brancos de 44 px com `border-slate-300`; divisor "OU/OR" só quando há login local abaixo. Iframe distribuído segue sem botões (REQ-315).
- **Frente 4 — /usuarios/.** Coluna `nome_conta` trocada por `email` (rótulo `form-email-label`, PT-BR agora "E-mail").

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit (Windows, recorte) | `LoginSocialReq322Test` 9/9, mais OAuth, admin-environment, perfil-usuario e usuários: 208/208. |
| PHPUnit (export LF de `HEAD` + diff do lote) | Suíte principal 2.171 testes / 23.348 asserções sem falha (11 skips); `TailwindRecursosTest` 28/28. As 22 falhas da árvore Windows (Dashboard*, Manutenção, CssRegeneração) são CRLF: passam no export LF de `HEAD`. |
| Vitest | 753/753 na suíte completa; `admin-environment-oauth-test-req322` 4/4 depois do ajuste do selo. |
| Sonda Google | Com `redirect_uri=https://conn2flow.local/...` o Google responde `invalid_request` (política de domínio) antes de conferir o cliente. Sem `redirect_uri`: credencial certa → `invalid_grant`, segredo errado → `invalid_client`. Base da escolha da sonda. |
| Lab — publicação | `manager:update-all --transport=ssh` em `conn2flow-site-local` e `conn2flow-site-distribuido-lab` (1 completa + 2 `--skip-css`), todas exit 0. |
| Chromium — antes do teste | Provedores ligados e não testados: `/signin/` PT-BR e EN sem nenhum botão social (CA-2). |
| Chromium — Testar conexão | Central: Google `success/ok`, Meta `success/ok`, selo `true` nos dois, com as credenciais já gravadas no Lab. |
| Chromium — depois | 12/12: `/signin/` PT-BR/EN a 1280 e 390 px com `google, meta` antes do campo de usuário, botões 44 px, sem marcador cru nem overflow; `/admin-environment/` com 0 marcadores crus, URIs da origem, guia dentro da seção e switch escondendo/mostrando; `/usuarios/` com cabeçalho E-mail e células com endereço; Distribuído conferido em PT-BR. |

[Roteiro](../validation/req322/lab.cjs) · [antes](../validation/req322/lab-antes.json) · [teste](../validation/req322/lab-teste.json) · [depois](../validation/req322/lab-depois.json)

## Pendências para revisão

- Login concluído com conta real no Google/Meta continua sem evidência (o túnel público é o host cadastrado; `.local` é recusado pelo Google).
- Instalações com provedor já ligado perdem o botão até alguém clicar "Testar conexão" uma vez: é o comportamento pedido; vale nota no release.
- No Distribuído do Lab o Google está desligado e não houve teste lá.
- Revisão do Macro-Arquiteto e homologação humana.

## Relatório para o AI Workspace (REQ-081)

1. **Contexto.** Core `conn2flow`, REQ-322 / BATCH-331, implementação com publicação no Lab em pacote com a Site REQ-175.
2. **Dificuldades.** (a) Marcador cru por `modelo_var_troca` só trocar a primeira ocorrência — já mapeado no `user-subscription` (req-074), mas não nas skills. (b) A sonda do Google com `redirect_uri` falhava com `invalid_request` em host `.local`; só a sonda manual isolou a causa. (c) `sed -i` do Git Bash converteu CRLF em LF duas vezes; restaurado por script. (d) Teste existente da REQ-310 pegou o salvamento parcial gravando flags.
3. **Lacunas nas skills.** `c2f-variables-system`/`c2f-modelo-templates` não alertam que `modelo_var_troca` é de ocorrência única; `c2f-shell-and-windows-traps` não cita `sed -i` trocando CRLF.
4. **Solução medida.** `modelo_var_troca_tudo` com mapa de marcadores; sonda sem `redirect_uri` (3 respostas medidas); reset do teste só quando o salvamento toca o provedor.
5. **Sugestões.** Acrescentar as duas armadilhas acima às skills citadas; registrar na skill de OAuth/ambiente que teste de credencial do Google não deve mandar `redirect_uri`.
