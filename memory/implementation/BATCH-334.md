---
id: "BATCH-334"
title: "Refinos do /signin/, login social em popup no iframe distribuído e cadastro em nova aba"
status: "implemented-pending-review"
date: "2026-12-03"
author: "executor"
target_repo: "conn2flow"
summary_short: "Abas de login como botões segmentados, Google/Meta em popup no iframe e cadastro em nova aba."
summary_medium: "O iframe distribuído volta a oferecer login social: o provedor abre numa popup do Central e o login volta ao iframe.\nO cadastro abre em nova aba dentro do iframe. Suíte Tailwind 28/28 sem recompilação extra."
---

# BATCH-334 — REQ-325

[Requisição](../human-requests/req-325.md)

Topologia `dupla`, autonomia `autonomo_monitorado`. Categoria C (HTML, classes Tailwind e JS): pipeline completo, sem `--skip-css`.

| Repositório | Raiz | Branch | Base | Commit |
| --- | --- | --- | --- | --- |
| `conn2flow` | `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow` | `feat/req-325-signin-ux-e-iframe-social-signup` | `3f6a4e68` | `5ea5bfba` |

## Implementação

### Item 1 — Abas "Entrar com Senha" / "Entrar com Código por E-mail"

- `perfil-usuario-login-metodos.html` (PT-BR e EN): os dois `<a>` sem `href` viraram `<button type="button" role="tab" aria-selected>` num `grid grid-cols-2` com borda e fundo `slate-100` (controle segmentado conectado).
- As classes ficam na variável editável `classe-publico-aba` do `perfil-usuario.json` (padrão da req-120): `cursor-pointer`, hover `bg-white/60` + `text-slate-900`, foco `ring-sky-600/40` e estado ativo por `[&.active]:bg-white font-semibold shadow-xs ring-1 ring-slate-200/80`. O JS existente já alterna a classe `active`. Antes não havia estilo de ativo nenhum.
- `perfil-usuario.js` também atualiza `aria-selected`. O contrato `.login-method-toggle` / `data-method` / `active` não mudou.

### Item 2 — Login social do iframe em popup

Os cookies do iframe são `Partitioned` pelo site do cliente. A popup é janela de topo do Central e não enxerga a sessão do iframe. Por isso o contexto atravessa por registros de uso único em `distributed_exchanges`, cifrados com o segredo da instalação:

1. O botão social no iframe aponta para `<contexto>/signin/?distributed_oauth=start&provider=…`. No clique, o JS abre a popup em branco de forma síncrona, para o navegador não bloquear. Em seguida busca o endereço em JSON e leva a popup até ele. O endereço é `/<raiz do Central>/social-login/?provider=…&distributed_popup=<código>&app_id=…&modulo=…`. O código (`oauth-popup`, 300 s) leva o `distributed-login` do iframe e uma **chave de espera** estável na sessão do iframe.
2. `/social-login/` consome o código (`modulo_distribuido_popup_receber`). Grava `distributed-login` e `distributed-popup` na sessão da popup e segue o OAuth normal. O contexto fica na sessão, então passa pelo `oauth-callback` e pelo 2FA.
3. Ao fim, `modulo_distribuido_login_sucesso` emite o código da instalação como antes. Com `distributed-popup`, em vez de redirecionar, grava o retorno `…/_distributed/callback/?code&state&modulo` sob a chave de espera (`oauth-popup-done`). Depois renderiza o estado `popup` do `modulo-distribuido-app` com `global/distributed-popup.js`.
4. `distributed-popup.js` faz `window.opener.postMessage({type:'c2f:distributed-oauth-done', redirectUrl}, window.location.origin)` e `window.close()`. O `redirectUrl` é só `<contexto>/signin/?distributed_oauth=done`, da mesma origem. Sem `opener`, a página fica aberta com "Continuar no site" (`/_distributed/login/<modulo>/` da instalação). O COOP das páginas do provedor pode cortar o `opener`.
5. O iframe aceita a mensagem só com `event.origin === location.origin`, o tipo exato e o endereço de conclusão do próprio iframe. Também consulta `?distributed_oauth=status` a cada 2 s, por até 10 min, para o caso sem `opener`. Em `?distributed_oauth=done`, o servidor consome o resultado da chave de espera e só segue um endereço que comece pelo `/_distributed/callback/?` da instalação (anti-open-redirect).
6. As rotas `start/status/done` respondem só no contexto `login` do iframe e recusam `Sec-Fetch-Site` diferente de `same-origin`. O provedor continua exigindo `oauth_provedor_disponivel()` (REQ-322) nos dois lados.
7. Popup bloqueada: aviso âmbar `login-social-popup-blocked` com link "Abrir em uma nova aba". A consulta periódica também cobre esse caminho.

O `iframe` do cliente já tinha `allow-popups allow-popups-to-escape-sandbox` (REQ-315).

### Item 3 — "Faça seu cadastro" no iframe

- Os dois links `signup/` da página `acessar-sistema` (PT-BR e EN, formulário e bloco bloqueado) ganharam `data-c2f-signup`.
- No `distributed-frame`, `perfil_usuario_signup_nova_aba()` troca o `href` pela raiz do Central fora do contexto (`https://conn2flow.local/signup/`). Também acrescenta `target="_blank" rel="noopener noreferrer"`. Dentro do contexto, `/signup/` cairia fora da allowlist do iframe. Fora do iframe nada muda.

### Item 4 — CSS pré-compilados herdados

O `resources:sync` recompilou os 40 recursos do `perfil-usuario`: a variável de classes é fonte de todos. No export LF do commit, a suíte `TailwindRecursosTest` passou 28/28 sem recompilar `admin-environment`. Os derivados divergentes vistos no BATCH-333 já tinham sido regenerados no commit base `3f6a4e68`.

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit REQ-325 | `SigninPopupReq325Test`: 6 testes, 122 asserções. Cobre o fluxo iframe → popup → iframe em processo separado com sessões distintas, o uso único, outro app e o resultado forjado para fora da instalação. Também cobre os caminhos estritos, a chave explícita do registro, os templates PT-BR/EN, o CSS compilado e o link de cadastro. |
| PHPUnit completo | Export LF de `5ea5bfba`: 2.186 testes, 0 falhas, 11 skips, excluindo o `TailwindRecursosTest`. Esse teste roda em processo separado (28/28, 2.311 asserções) porque redeclara `dataFileNameFromTable()` no mesmo processo. |
| Vitest | `signin-popup-req325.test.js` 9/9; suíte completa 771/771 em 72 arquivos. |
| Build | `assets:minify` sem falhas. `resources:sync` sem problemas, com 6 avisos antigos de recursos sem `framework_css`. Ruído de fim de linha, `generated_at` e `asset_version` de módulo não tocado foram desfeitos antes do commit. |
| Publicação | `manager:update-all --target=conn2flow-site-local --transport=ssh` e `--target=conn2flow-site-distribuido-lab --transport=ssh`, exit 0. Dist: 1 publicado (`distributed-popup`), 2 atualizados, 0 falhas em cada alvo. |
| Chromium — `/signin/` | PT-BR desktop e EN estreito: os dois controles são `BUTTON type=button`, com `cursor: pointer`. O ativo fica branco e semibold, e o inativo, transparente com hover. A troca para código oculta os 3 campos de senha, troca o botão para "Enviar código de acesso" e atualiza `aria-selected`. Fora do iframe, o social vai a `/social-login/` e o cadastro abre na mesma aba. |
| Chromium — iframe distribuído | Em `https://distribuido-conn2flow.local/subscriptions/`, Google e Facebook aparecem no login do iframe, apontando para `distributed_oauth=start`, e as abas expõem `role=tab`. "Faça seu cadastro" abriu nova aba em `https://conn2flow.local/pro/`, e o iframe ficou no login. Google: a popup abriu no clique e chegou ao Google com o código consumido. O Google recusa o `redirect_uri` `https://conn2flow.local/oauth-callback/` (`.local`, já medido na REQ-322). Meta: a popup chegou ao login do Facebook com `redirect_uri` do Central e `state` da sessão da popup. |

## Pendências

- **Conclusão real do OAuth na popup (CA-2, parte final)** — fica com o operador. O Google não aceita `.local`, e a Meta exige a conta do operador. A tentativa de criar um usuário temporário no banco do Lab, para concluir pela senha dentro da popup, foi barrada pelo classificador de ações. O retorno ao iframe está coberto pelo teste ponta a ponta do PHPUnit e pelo Vitest.
- Roteiro humano: no iframe de `distribuido-conn2flow.local/subscriptions/`, clique em "Entrar com Facebook" e entre com a conta. A popup deve fechar sozinha e o iframe deve abrir o módulo (ou o portal da conta). Repita com o bloqueador de popups ligado para ver o aviso e o link de nova aba.
- Revisão do Macro-Arquiteto.

## Relatório para o AI Workspace (REQ-081)

1. **Contexto**: Core `conn2flow`, REQ-325 / BATCH-334, UX do `/signin/` e protocolo do iframe distribuído.
2. **Atritos**: a req supunha que a popup reaproveitasse a sessão `-distributed`. Os cookies do iframe são `Partitioned` (`gestor.php`, `Path=/_distributed/`), então a popup de topo não os vê. Foi preciso um protocolo de entrega com dois registros de uso único. O COOP do Google costuma cortar o `window.opener`, então só o `postMessage` não basta. O `TailwindRecursosTest` derruba o processo do PHPUnit por redeclaração quando roda junto com a suíte.
3. **Lacunas nas skills**: `c2f-project-pipeline-and-tasks` não diz que a suíte Tailwind precisa de processo separado. Nenhuma skill descreve o particionamento dos cookies do iframe distribuído nem a consequência para popups e novas abas.
4. **Solução validada**: código de uso único iframe → popup e resultado sob chave de espera popup → iframe, com `postMessage` como caminho rápido e consulta periódica como reserva. Vale também para o cadastro: o link em nova aba precisa da raiz do Central sem `_distributed/run/<id>/`.
5. **Sugestões**: registrar na skill de módulos distribuídos que janelas de topo (popup ou nova aba) abertas pelo iframe não compartilham sessão e devem usar a raiz sem contexto. Registrar em `project-validation` o comando `--exclude-filter TailwindRecursosTest` + execução separada.
