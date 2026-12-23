---
id: "ONDA-TEMAS-03"
title: "Temas • Provas de cobertura e superfícies compartilhadas"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "architect"
target_repo: "conn2flow"
summary_short: "Quatro blocos com acionamento único depois da integração da onda 2."
---

# Onda 3 • Guia do Arquiteto de Execução

## Parecer de 22/12/2026 • integração confirmada, aceite parcial

A árvore de db852059d coincide com 39aeaecb5. O Master conferiu commits, código e recibos BATCH-402 a 405 na worktree, sem repetir o Lab ou as suítes. Os relatórios registram 3.060 PHPUnit com 10 pulados, 1.541 Vitest, 109 Playwright com 2 pulados. Aceito o aumento de CSS e JS registrado, com consultas estáveis. A última edição de documentos e teste não teve revisão independente. Homologação humana não assinada.

Corrigir a interpretação da onda 2: houve seis falsas aprovações causadas por destino incorreto. Três foram refeitas. Das 109 rotas elegíveis, 104 tiveram execução real, uma somente montagem e quatro ficaram pendentes. As 450 coletas sem desvio não cobrem a matriz inteira. Foram alcançadas 778 de 812 combinações, com 28 pendentes e seis exclusões. A medição final por componente inclui limites de idioma e simulação. Manter prova da URL e da identidade real. Não instalar plugins.

O critério de foco da REQ-394 permanece bloqueado. O aviso é o de manutenção AJAX 503 em manutencaoAvisar, não o redirecionamento de sessão 401. O nome acessível, a entrada do foco, sua contenção e a restauração serão reavaliados na REQ-396. Leitor de PDF conferido como fixture, sem rota consumidora. Registrar oito dados de teste e resíduos locais preservados. O relato de troca de token da conta 1 e das seis leituras anônimas requer isolamento de conta e rede nos ensaios seguintes. Sem descarte ou rotação adicional neste parecer.

Próximo acionamento em [onda 4](../onda-4/guia.md). Não repetir a abertura abaixo.

## Histórico da onda 3

Projeto conn2flow. Governança em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow. Implementação em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373. Base técnica da onda 2 em ef5b8da2, já integrada. Não reaplicar merges. Ler o [parecer](../onda-2.md). O acionamento humano ao fim deste guia autoriza a fila indicada, sem assinar homologação humana da onda anterior. Dupla autonomo_monitorado. Até dois subagentes simultâneos, sem redelegação. Em cada repasse declarar projeto, raiz, branch, REQ, BATCH, proprietário de arquivos, provas e pendências.

- [x] [REQ-392](req-392.md) / BATCH-402 • registros mínimos e matriz de cobertura.
- [x] [REQ-393](req-393.md) / BATCH-403 • controles do editor HTML.
- [ ] [REQ-394](req-394.md) / BATCH-404 • sessão e manutenção.
- [x] [REQ-395](req-395.md) / BATCH-405 • leitor de PDF e regressão consolidada.

## Procedimento

Conferir Git, preflights da REQ e BL, branches, locks e destino. Buscar origin/main atual e trabalhar em feat/req-392-395-temas-onda-3 na worktree existente. Preservar arquivos sem rastreamento e verificar diferenças reais de conteúdo e fins de linha antes de trocar branch. Não substituir a main local divergente nem integrar branches alheias. Não limpar árvore ou junctions. Se surgirem conflitos, preservar e avançar no trabalho independente. Na convivência com REQ-371 conferir USUARIO_GRAVATAR_CHAVE e as reservas de aparência. Nas demais frentes executar Req388SentinelaCorTest na base integrada. Não alterar a linha de base da sentinela para ocultar falhas.

Somente o Lab v3.1-conn2flow.local depois do envio do prompt humano. Nenhum outro Lab ou projeto. Antes de dados de teste cumprir as condições da REQ-392. Guardar IDs e autoria em registro local, sem segredos ou dados de clientes. Não excluir ou substituir registros. Sem efeitos externos ou escrita manual em derivados. Em alterações visuais, versionar recursos, executar ./c2f manager:update-all completo em foreground, sequencial, com logs e sem --skip-css. Em testes locais sem mudanças de produto, somente checks locais. Não rodar o pipeline para simular geração de dados.

## Aceite comum

Matriz pt-br/en, 1440 e 393 px, zoom 200%, mouse e teclado. Comparar flag desligada e Original contra a referência, Clássico contra tokens e contraste, incluir tema externo sintético. Testar estados ativos, foco, erro, desabilitado e vazio quando aplicáveis. Sem regressões funcionais, sem recolorir conteúdo autoral. Contraste normal ≥4,5:1 e controles ≥3:1. Registrar dívidas herdadas separadamente. Medir CSS bruto, gzip, cache quente e consultas em sessão equivalente. Flag desligada por padrão. Sem Claro ou Escuro nesta fila.

Uma revisão independente por bloco, com repetição dos testes após correção. Commit seletivo, push e merge autorizados somente para a frente de temas aprovada nas verificações. Conferir diff staged com caminhos explícitos, sem arquivos de terceiros nem provas brutas. Antes de integrar, confirmar a base remota, executar regressões, sentinela, galeria, E2E, PHPUnit e Vitest. Sem força, tags, release ou deploy remoto. Uma entrega final ao Master com SHAs, evidências, mapa das rotas, estados não atingidos e limites reais. Não é necessário parar entre blocos sem impedimento.

## Prompt de acionamento

```text
Continue como c2f-persona-execution-architect no conn2flow.
Governança em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow.
Implementação em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373.
Leia memory/human-requests/CURRENT.md, memory/human-requests/temas/onda-2.md, memory/human-requests/temas/onda-3/guia.md e req-392.md a req-395.md nessa última pasta.
REQ-392 a 395 / BATCH-402 a 405 · feat/req-392-395-temas-onda-3 a partir da origin/main atual · dupla autonomo_monitorado · até dois subagentes simultâneos.
Inicie a Live Todo e execute a onda 3 com revisão por bloco e retorno único. Autorizo dados fictícios mínimos no Lab v3.1-conn2flow.local conforme o guia, sem exclusões ou efeitos externos.
Preserve as outras frentes. Git seletivo da frente de temas conforme o guia, sem release ou deploy remoto. Registre evidências nos lotes e devolva ao Master a matriz final e as pendências.
```
