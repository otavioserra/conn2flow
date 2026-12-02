---
id: "BATCH-330"
title: "REQ-321 — Guias de login social, sessão distribuída e select com Editbar"
status: "implemented-pending-review"
date: "2026-12-02"
author: "executor"
target_repo: "conn2flow"
request: "REQ-321"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Guias OAuth bilíngues, callback pela origem da requisição, renovação do iframe e select alinhado com a Editbar."
summary_medium: "Publicado no Central e no Distribuído do Lab. Chromium mediu 4,5 px no select e confirmou renovação após expiração dupla."
---

# BATCH-330 — REQ-321

Core `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-321-oauth-host-sessao-distribuida-e-select-editbar`, base `4e724ead` da REQ-320, commits de código `fbc2db70`, `4c9d5985` e `870b2d21`. Topologia dupla e autonomia `autonomo_monitorado`. O intake classifica o lote como Core Categoria A. O HTML e as classes Tailwind usaram a esteira completa. A rodada final restrita ao PHP usou `--skip-css`. [REQ-321](../human-requests/req-321.md)

## Implementação

- Configurações de Usuário ganha dois guias expansíveis acessíveis antes de habilitar o provedor. Há quatro passos por provedor, links diretos e cópia da origem e dos callbacks. A tradução usa 16 variáveis por idioma. [Google Auth Platform](https://developers.google.com/workspace/guides/create-credentials) · [Meta Graph API](https://developers.facebook.com/docs/graph-api/get-started/)
- O host HTTP é validado com porta e IPv6 opcionais. Proxies devem sobrescrever os cabeçalhos encaminhados e constar em `OAUTH_TRUSTED_PROXY_IPS`. A mesma URI segue na autorização e é lida da sessão após validar o `state`, antes de consumi-lo. O Caddy do Lab já sobrescrevia os dois cabeçalhos. Foi configurado o IP observado do Caddy no `.env` do Central.
- O iframe antigo conservava o access token do ticket depois da expiração. A próxima navegação agora reentra pelo cliente autenticado, preserva rota e query, renova o bundle e recebe outro ticket. O TTL ocioso do contexto do módulo segue os 10.800 s da sessão administrativa do Lab e desliza em requisições autorizadas. Um lock por sessão serializa o uso do refresh de uso único. O transporte conserva o JSON do HTTP 401 e só reabre o canal para erros de sessão do canal. Um refresh malformado passa pela validação de formato antes de acessar os campos do token. Respostas explícitas de recusa levam ao login e falhas transitórias exibem indisponibilidade.
- A folha de compensação da Editbar somava 30 px ao `top` já calculado pelo select. O painel indica coordenadas próprias, fica fora dessas regras e recalcula a posição após atualização do offset. A REQ-163 do Site (BATCH-156, rodadas 3 e 4) e a REQ-138 do Lumix (BATCH-286) ajudaram a distinguir o referencial e o atraso do scroll da duplicação de offset neste caso.

## Evidências

| Verificação | Resultado |
| --- | --- |
| Build e publicação | `manager:update-all --transport=ssh` concluiu em sequência em `conn2flow-site-local` e `conn2flow-site-distribuido-lab`. Foram conferidos 14 hashes SHA-256, sete arquivos por alvo. |
| Guias | 8 combinações de host, idioma e viewport. 3 cópias confirmadas em cada uma. Nenhum overflow horizontal ou erro de página nas rotas medidas. |
| OAuth | `/social-login/` no túnel enviou o callback do host público ao Google e gravou a mesma URI na sessão. A rota de callback recebeu código de teste inválido, consumiu o estado e retornou ao login. |
| Sessão | Após expirar contexto e access token, o Chromium recebeu HTTP 200, novo contexto, novo access token e novo refresh token. A query permaneceu e o navegador seguiu sem passar pelo login. TTL inicial de 10.799 s. Com refresh inválido, o formulário de login do Central abriu no iframe. Cookie `-distributed` com `Secure`, `SameSite=None`, `Partitioned` e caminho `/_distributed/`. |
| Select no Lab | Na rota Nova Conta, os scripts da base abriram com 34,5 px. Os novos abriram com 4,5 px a 1280 e 390 px nos dois hosts. A validação usou o iframe real da Editbar e seu script publicado, montados pelo roteiro porque a rota não injetou a barra na sessão de teste. Offset efetivo de 30 px em todas as medições. |
| Testes locais | Vitest 750/750, Playwright 6/6. PHPUnit em Linux: suíte principal com 2.162 casos e 23.225 asserções, seis skips e depreciações, mais `TailwindRecursosTest` isolado com 28 casos e 2.309 asserções. Recorte direcionado após o ajuste final do HTTP 401: 78/78 e 1.251 asserções. A execução monolítica colide em `dataFileNameFromTable()`; a separação reproduz o procedimento de lotes anteriores. Minificação conferida em 76 fontes. |

[Roteiro visual](../validation/req321/lab.cjs) · [Geometria anterior](../validation/req321/lab-baseline.json) · [Resultado visual](../validation/req321/lab.json) · [Roteiro de sessão](../validation/req321/sessions.cjs) · [Resultado de sessão](../validation/req321/sessions.json)

## Pendências para revisão

- O teste do callback cobre a vinculação e o consumo do estado com código inválido. O login concluído por conta real no Google ou Meta permanece sem evidência.
- A recuperação automática foi provada para navegação. POST e AJAX que chegam após a expiração ainda recebem HTTP 401. O fluxo atual precisa passar novamente pela navegação do iframe para renovar.
- O ensaio visual usou a Editbar real montada pelo roteiro. A ativação espontânea da barra na sessão observada pelo operador permanece para comparação.
- Revisão do Macro-Arquiteto e homologação humana pendentes. O MCP Hub de handoff estava indisponível. O relatório e os roteiros servem como recibo.

## Aprendizados para o AI Workspace

1. A primeira tentativa no Lab compilou os recursos, mas o cwRsync interpretou `/tmp` do Git Bash em outro namespace. O recibo do pipeline confirmou a recuperação após materializar o índice em `temp/req321/publish`, sob a raiz do Core.
2. A skill `c2f-shell-and-windows-traps` pode registrar o caso específico de `%TEMP%` mapeado para `/tmp` com cwRsync. A skill `c2f-agent-visual-inspection` pode exigir altura medida da Editbar, presença do offset e medição no frame após o recálculo quando um critério envolve popovers.
3. As consultas de referência incluíram as skills de interface, recursos, variáveis, configuração do ambiente, MDD, banco, pipeline e inspeção. O diff foi compilado a partir do índice para excluir os derivados locais da REQ-320 que já estavam pendentes.
4. O teste de refresh inválido encontrou dois pontos que os dublês usuais não cobriam. O cURL descartava o JSON de HTTP 401 e o decodificador tentava ler partes ausentes de um token malformado. A sonda no navegador, o log de acesso e o log PHP separaram as duas causas antes da correção.
