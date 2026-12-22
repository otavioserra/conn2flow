---
id: "ONDA-TEMAS-05"
title: "Onda 5 ? Apar?ncia nos recursos e isolamento do conte?do"
status: "proposed"
date: "2026-12-22"
target_repo: "conn2flow"
author: "architect"
summary_short: "Onda 5 ? Apar?ncia nos recursos e isolamento do conte?do."
---

# ONDA-TEMAS-05 ? Onda 5 ? Apar?ncia nos recursos e isolamento do conte?do

Projeto conn2flow em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow. Implementa??o em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373. Dupla autonomo_monitorado ap?s envio do prompt pelo operador. Um retorno consolidado.

## Parecer sobre a Onda 4

Integra??o confirmada em a34dc1d3b. Parecer favor?vel ? continuidade. BATCH-410 registra teste Linux em b43871bef com as mesmas tr?s falhas da base, duas em CliProjectEnvironmentTest e uma no Demo. REQ-394 desbloqueada pela 396. Onda 4 aguarda homologa??o humana. Das 113 rotas, 104 reais, cinco montadas e quatro fora. Dos 778 estados alcan?ados em 812, 444 tiveram o componente conferido. O contraste do foco ainda exige trabalho no Claro (2,04:1) e menu da amostra externa (1,32:1).

## Execu??o

Diagn?stico separado antes de release, com commit e resultado independentes da fila visual. Se o diagn?stico ficar bloqueado, registrar o risco e prosseguir com temas. N?o liberar vers?o.

- [ ] [REQ-415](req-415.md) / BATCH-425 ? Demo WASM ? atualiza??o no Linux

Fila visual sequencial. N?o esperar nova autoriza??o entre lotes.

- [ ] [REQ-416](req-416.md) / BATCH-426 ? Editbar ? recursos e menus no Escuro
- [ ] [REQ-417](req-417.md) / BATCH-427 ? Estilos administrativos em JavaScript e PHP
- [ ] [REQ-418](req-418.md) / BATCH-428 ? HTML administrativo e CSS de recursos
- [ ] [REQ-419](req-419.md) / BATCH-429 ? Janelas administrativas com iframe
- [ ] [REQ-420](req-420.md) / BATCH-430 ? Contrato p?blico de temas e foco

Opus 5.6 coordena. At? quatro subagentes diretos no total, incluindo revis?o independente, sem redelega??o. Opus 5.1 para tarefas complexas conforme indica??o final do operador, Opus 5.6 tamb?m permitido para trabalho complexo e revis?o. Sonnet 5.6 apenas para tarefas simples como invent?rio e documenta??o. Conferir disponibilidade, informar diverg?ncias e registrar modelos reais. Usar personas executor e reviewer. Um dono por arquivo. S? o coordenador integra e publica. Cada despacho inclui projeto, ra?zes absolutas, branch, REQ, BATCH, topologia, autonomia, limites, evid?ncias e pend?ncias.

## Regra de autoria

O invent?rio da Onda 4 registra 188 literais em JS (94 na Editbar), 36 em PHP, 2.333 em HTML e 863 em CSS. S?o ocorr?ncias para classificar. N?o h? meta de zerar cores de conte?do ou paletas. Conferir inclusive o acr?scimo de 38 em HTML e dois em CSS. A apresenta??o fixa do painel pertence aos recursos versionados. Consumir HTML, CSS e vari?veis pelo SQL, sem leitura direta da semente em runtime. Reutilizar componentes, manter hooks, autoria por idioma, prefer?ncias, layouts de projeto e valores din?micos. Versionar ativos, conferir hash, SQL, derivados e minificados. N?o mascarar a d?vida alterando a linha de base da sentinela sem justificar cada diferen?a.

## Teto de prova compartilhado

Uma tela por tipo no conjunto da onda, pt-br, 1440 e 393 px. Lista, formul?rio, di?logo de imagem, editor e dashboard com Editbar. Revisor usa a mesma sele??o e evid?ncias. Abrir j? no tema, conferir identidade ap?s navega??o e interagir com o ponto alterado. Priorizar Escuro e comparar o necess?rio nos demais temas. Cobrir flag desligada, Original, Cl?ssico, Claro, Escuro e tema externo em testes dirigidos sem produto cartesiano visual. Durante ajustes executar s? testes afetados. No fim uma rodada completa em Linux limpo com derivados finais, PHPUnit, Vitest, navegador, sentinela, galeria e auditoria de documenta??o. Comparar falhas com base e repetir s? o que foi corrigido. A inspe??o geral posterior cabe ao operador.

## Opera??o

Ler CURRENT, preflight MDD, status, refer?ncias, concorr?ncia e locks. Usar a worktree preservada e branch feat/req-415-420-temas-onda-5 a partir de origin/main atualizada. N?o resetar a main local. Preservar relat?rio Playwright, diferen?as locais e evid?ncias. A frente REQ-372 tamb?m altera dashboard.toolbar.js. Conferir diferen?as antes de editar e integrar, sem trazer mudan?as alheias. N?o tocar nas REQs 390, 401 ou 402 a 414.

Apenas Lab v3.1-conn2flow.local. Publicar cedo cada lote visual revisado via ./c2f manager:update-all --target=conn2flow-v31-local ap?s confirmar alvo, origem e locks. Um pipeline por vez, foreground e logs. Sem c?pia manual, credenciais, conta 1, grava??o de dados de teste compartilhados ou remo??es. Usar fixtures locais e bloquear rede externa dos ensaios. Manter ADMIN_APPEARANCE_ENABLED desligada por padr?o.

Git seletivo por caminhos expl?citos. Push e integra??o na main apenas para a frente de temas revisada e validada contra a base atual, sem for?a. Para o Demo manter proposta separada para decis?o se exigir mudan?as fora dos temas. Sem projetos privados, release, tag, deploy remoto ou limpeza da worktree. Relatar SHAs, invent?rio antes/depois, amostra, SQL, desempenho, riscos, provas ausentes, revers?o e situa??o do Demo. S? o humano homologa.
