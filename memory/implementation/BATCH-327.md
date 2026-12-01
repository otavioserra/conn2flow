---
id: "BATCH-327"
title: "REQ-318 — Refinamentos de UX do iframe distribuído"
status: "implemented-pending-review"
date: "2026-12-01"
author: "executor"
target_repo: "conn2flow"
request: "REQ-318"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Login e 2FA no iframe, margens iguais às do painel, fechamento da Topbar e auditoria de latência no Lab."
summary_medium: "Chromium validou o formulário bilíngue, os três módulos e o fechamento da Topbar entre origens. O Central resolve permissão e ticket numa chamada."
---

# BATCH-327 — REQ-318

Core `conn2flow`, raiz `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, branch `feat/req-318-refinamentos-ux-iframe-distribuido` sobre `f78d1ff2` (REQ-317). Topologia dupla, autonomia `autonomo_monitorado`. O lote é de Core, classificado no intake como Categoria A. A alteração em HTML e CSS usou o pipeline completo do Core, e o ajuste final restrito ao PHP usou `--skip-css`. [REQ-318](../human-requests/req-318.md)

## Entrega

- O Central aplica um layout do Sistema de Recursos a contextos distribuídos validados. Login e 2FA ficam centralizados, e o 2FA dispensa o autofocus que o Chromium bloqueia em iframes cross-origin. O teste de renderização do 2FA prepara uma sessão pendente curta no Lab e exercita a rota real.
- O conteúdo do módulo ganha 16 px nas laterais e 24 px no topo e na base, os valores computados no painel nativo do cliente. A moldura mantém o limite de largura governado pela Topbar, e o wrapper interno usa a largura disponível do iframe ou o limite CSS configurado. Métodos de Frete fica com um único gutter.
- O cliente fecha os disclosures da Topbar quando o iframe recebe foco ou envia um evento de ponteiro. A mensagem requer correspondência da origem configurada, da janela remetente e do tipo. O Central restringe o destino à origem da instalação autorizada.
- O pedido de ticket resolve a permissão e devolve o módulo, o portal ou o estado de login. Uma abertura autorizada usa uma chamada server-to-server. O cliente conserva a recuperação para versões do Central que recusam o ticket sem indicar o estado.

## Validação

- PHPUnit em Linux com checkout LF, 2.151 testes e 23.118 asserções na suíte principal, com 6 skips e 8 depreciações. `TailwindRecursosTest` passou isoladamente com 28 testes e 2.309 asserções, como no BATCH-326. Após o ajuste final do fallback, o recorte de 29 testes passou com 199 asserções e 4 depreciações do PHPUnit.
- Vitest passou com 749 testes em 68 arquivos. A cobertura inclui origem e remetente incorretos, formato de mensagem, foco no iframe e captura passiva.
- Chromium passou com login e 2FA em PT-BR e EN a 390 e 1280 px, com zero elementos `header`, `nav` ou `footer`, zero overflow horizontal e centralização verificada nos dois eixos. Os três módulos mediram 1.180 px a 1440 px e 1.280 px a 1920 px no limite normal do painel. O menu fechou em cliques reais com o `blur` desativado no teste para isolar a entrega por `postMessage`. Sem erros de console nas páginas testadas. [Resultado](../validation/req318/e2e.json) · [Roteiro](../validation/req318/e2e.cjs)
- `manager:update-all --transport=ssh` concluiu em sequência nos destinos `conn2flow-site-local` e `conn2flow-site-distribuido-lab`. O SHA-256 publicado de `modulo-distribuido-protocolo.php` conferiu nos dois alvos e na origem. A origem isolada partiu do índice da branch para preservar as alterações locais de outros lotes.

## Latência no Lab

Medição de Produtos em Chromium com viewport de 1440 px, partindo da navegação no cliente até o wrapper do módulo visível. As rodadas abriram contexto de navegador novo e repetiram o acesso no mesmo contexto. A sessão do canal de backend já estava ativa.

| Rodada (BRT) | Primeiro acesso | Segundo acesso | TTFB do HTML final do Central |
| --- | ---: | ---: | ---: |
| 17:42 | 366 ms | 313 ms | 106 / 94 ms |
| 17:45, validação pós-CSS | 437 ms | 337 ms | 91 / 104 ms |
| 17:47, validação pós-PHP | 327 ms | 319 ms | 78 / 99 ms |
| 17:49, validação final | 399 ms | 334 ms | 145 / 96 ms |

Uma rodada adicional entre 17:44 e 17:45 registrou 359 / 1.219 ms. Na segunda visita o HTML final levou 1.046 ms até o primeiro byte. Os demais redirecionamentos levaram 32, 51 e 14 ms até o primeiro byte. A variação de 1 s apareceu na resposta HTML do Central mesmo com 14 recursos aproveitados do cache.

Na rodada final, a página local levou 29 / 35 ms até o primeiro byte, a rota local do iframe com a chamada de ticket 57 / 49 ms, e o consumo do ticket no Central 24 / 17 ms. O documento recebeu 0 de 17 recursos do cache no primeiro acesso e 14 de 17 no segundo. Os logs do Central às 17:42 registraram 7 tickets em 7 aberturas e zero consultas `permissao`. Uma atualização `_conta/estado` ocorreu na janela, antes das aberturas, sem repetição por módulo. O caminho de acesso autorizava o mesmo token primeiro em `permissao` e de novo em `iframe-ticket`. A chamada separada foi removida.

O handshake cliente → Central foi medido isoladamente em 101,8, 185,2 e 103,7 ms. O Central confirmou o desafio no cliente e concedeu uma chave com TTL de 900 s. O teste abriu uma sessão separada, sem trocar a chave em uso. O OPcache permaneceu ativo durante a medição. Sua contribuição individual para a latência e a causa do pico de TTFB permaneceram indeterminadas.

## Recebimento pela arquitetura

O Chromium expôs duas diferenças corrigidas na rodada, o tamanho da raiz nos módulos legados e o autofocus do 2FA cross-origin. No Windows, a publicação SSH funcionou com o Git Bash antes do Bash do WSL no PATH e com a conversão de caminhos normal para o `jq`. As skills de pipeline e Windows podem incluir essa sequência e indicar o filtro para rodar `TailwindRecursosTest` separado da suíte principal.

Revisão do Macro-Arquiteto e homologação humana pendentes. O MCP Hub de despacho não estava disponível nesta sessão. Este lote e o checklist registram o recebimento para a topologia dupla.
