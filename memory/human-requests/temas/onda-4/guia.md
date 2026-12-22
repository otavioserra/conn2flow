---
id: "ONDA-TEMAS-04"
title: "Temas • Acessibilidade, cobertura, Claro e Escuro"
status: "implemented-pending-homologation"
date: "2026-12-22"
author: "architect"
target_repo: "conn2flow"
summary_short: "Cinco blocos, revisão por etapa e uma devolutiva ao Master."
---

# Onda 4 • Acionamento humano único

Projeto conn2flow. Governança em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow. Implementação em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373. Base anterior db852059d em origin/main. Ler [parecer anterior](../onda-3/guia.md) e BATCH-402 a 405 na worktree. A homologação das ondas anteriores continua humana. Aguardar o envio do prompt para executar. Dupla autonomo_monitorado.

## Quadro de status • 22/12/2026

| REQ | Batch | Estado | Commit |
| --- | --- | --- | --- |
| REQ-396 | BATCH-406 | implemented-pending-homologation | `0ab781e67` |
| REQ-397 | BATCH-407 | implemented-pending-homologation | `f74850691` |
| REQ-398 | BATCH-408 | implemented-pending-homologation | `1f99cac62`, `2f1112bde` (derivados) |
| REQ-399 | BATCH-409 | implemented-pending-homologation | `579fa52e3` |
| REQ-400 | BATCH-410 | implemented-pending-homologation | `424fe0f9a`, `65fae2ad8` (amostra E2E 399/400), `b43871bef` (iframes no Escuro) |

Revisão independente aprovada nas cinco e na correção `b43871bef`; integradas na `main` em 2026-12-22, sem homologação humana. Rodada Linux final registrada no [BATCH-410](../../../implementation/BATCH-410.md).

## Orientações do operador para as próximas ondas

**Validação por amostra.** Uma tela por tipo (lista, formulário, diálogo, editor e dashboard com Editbar), carregada **já no tema**, em um idioma e duas larguras. O revisor segue o mesmo teto. A E2E completa roda uma vez, no fim. Lotes em sequência e uma olhada humana geral depois.

**Dívida de cor e estilo fixos.** Levar o que está fixo em JS, PHP e HTML para a estrutura de recursos (HTML, CSS e variáveis, servidos do banco). Frente a ser aberta pelo Arquiteto Master. Literais na linha de base da sentinela:

| Tipo | Literais | Observação |
| --- | ---: | --- |
| JS | 188 | 94 em `dashboard.toolbar.js` |
| PHP | 36 | |
| HTML | 2.333 | boa parte em modelos de página do autor |
| CSS | 863 | |

A onda 4 somou 40 (38 em HTML, 2 em CSS). A regra escrita encontrada proíbe textos fixos; para cor, falta texto explícito.

## Fila e delegação

Arquiteto de Execução com Opus 5.6. Até quatro subagentes diretos Sonnet 5.6 simultâneos incluindo o revisor, sem redelegação. Confirmar os modelos no cliente e registrar os usados. Não inventar IDs nem substituir modelo sem informar a indisponibilidade ao operador. Usar c2f-persona-executor e c2f-persona-reviewer. Em todo despacho repetir projeto, raiz absoluta, REQ, BATCH, branch, topologia, autonomia, limites, evidências e pendências. Um dono por arquivo e um único coordenador para integração, Git e pipeline.

- [x] A • [REQ-396](req-396.md) / BATCH-406. Nome, foco e retorno dos avisos e modais. Reabrir o aceite da 394 depois da prova.
- [x] B • [REQ-397](req-397.md) / BATCH-407. Verificação de identidade da rota e cobertura pendente. Categoria B, independente de A.
- [x] C • [REQ-398](req-398.md) / BATCH-408. Leitor de PDF e compatibilidade. D faz revisão independente dos blocos sem editar a implementação.
- [x] [REQ-399](req-399.md) / BATCH-409. Tema Claro após consolidar o contrato dos controles. A implementa, B testa e C audita superfícies sem sobrepor arquivos. D revisa.
- [x] [REQ-400](req-400.md) / BATCH-410. Escuro após Claro, com consolidação da matriz. Mesmo limite global de quatro. Sem mudanças paralelas em controles.css, catálogo ou derivados.

Não iniciar [REQ-401](req-401.md), REQ-390, temas de acesso ou projetos externos. Se um bloco travar, continuar as partes independentes e não marcar o aceite bloqueado como aprovado. Uma devolutiva ao final salvo bloqueio incontornável.

## Prova por componente

Adotar amostragem final por componente conforme decisão do operador. Registrar seleção, URL pedida e final, identidade real do componente, idioma, viewport, estado, tema e evidência. Corrigir desvios antes de contar. Separar montagem de tela, simulação, execução real e não alcançados. Incluir teste com redirecionamento deliberado em fixture. Não usar os números da onda anterior como testes novos.

Para cada família afetada, escolher ao menos um caso comum, um estado de interação e uma exceção de isolamento. Referências obrigatórias: shell e topbar, perfil, lista e formulário, switch e select, abas, tabela, busca, menus flutuantes, alerta, exclusão e manutenção, cartões, widget e lousa, editor, prévia do autor, QR e PDF. Em pt-br e en, tela de 1440 e 393 px, teclado, repouso, hover, foco, erro e desabilitado onde aplicável. Zoom de 200% em uma rota por módulo afetado, distinguindo zoom real e emulação. Uma divergência expande a cobertura da família atingida. A amostra substitui a varredura visual final exaustiva, sem dispensar testes automatizados.

Comparar flag realmente desligada em ambiente de teste, Original, Clássico, Claro, Escuro e fixture de projeto. Não chamar simulação no navegador de prova da flag do servidor. Exigir contraste normal ≥4,5:1 e controles ≥3:1 nos novos temas, zero regressão nova e zero alteração de autoria. Manter dívidas legadas explícitas. Provar alteração e restauração sem flash, preferência por conta, CSS transferido frio/quente, consultas e serialização do conteúdo. A galeria e os fluxos reais se complementam. Sem mutação global de paleta ou exclusão automática.

## Operação

1. Preflight de cada REQ e BL e conferência de branch, SHA, status, remotes, locks e destino. Buscar origin/main vigente. A main local diverge. Não resetar, trocar ou integrar trabalho alheio. Verificar relatório Playwright modificado e diferenças CRLF na worktree. Preservar arquivos e evidências. Criar branch feat/req-396-400-temas-onda-4 na worktree existente a partir da base remota validada, sem limpeza. Guardar a prova de convivência com a reserva de Gravatar da REQ-371 quando aplicável.
2. Apenas v3.1-conn2flow.local. Não ativar manutenção global, não usar a conta 1 nem trocar seu token. Usar identidade fictícia isolada e autorizada ou fixtures locais. Bloquear acesso externo de navegador e Node no ensaio. Sem criar registros adicionais no Lab compartilhado, apagar os oito existentes, remover clones, restaurar backup ou mexer em credenciais. Não publicar evidências brutas ou dados sensíveis.
3. Em C, versionar estáticos e recursos, conferir SQL e executar ./c2f manager:update-all --target=conn2flow-v31-local completo, um pipeline por vez em foreground com logs e somente após confirmar mapeamento. Em B apenas checks locais e leitura autorizada. Revisar minificados finais, inventário, Req388SentinelaCorTest, galeria, regressões de 373/389, E2E, PHPUnit, Vitest, documentação e diff. Não ampliar exceções nem renovar sentinela só para obter verde. Após correções revisar o bloco inteiro.
4. Autorização Git vigente somente para a frente de temas. Commits seletivos com caminhos explícitos e push da branch. Integrar somente entregas revisadas e validadas contra a origin/main atual, sem força. Flag desligada por padrão. Não publicar tag, release ou deploy remoto. Registrar no relatório os SHAs, estado da 394, matriz de rotas e estados, amostra por família, riscos, regressões, medidas, limites e reversão. Somente humano homologa.

## Prompt

~~~text
Assuma c2f-persona-execution-architect no conn2flow com Opus 5.6 na coordenação e Sonnet 5.6 em até quatro subagentes diretos simultâneos, revisão incluída.
Raiz de governança C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow. Implementação C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373.
Leia memory/human-requests/CURRENT.md, temas/onda-3/guia.md, temas/onda-4/guia.md e temas/onda-4/req-396.md a req-400.md sob memory/human-requests/.
REQ-396 a 400 / BATCH-406 a 410 · feat/req-396-400-temas-onda-4 a partir de origin/main atual · dupla autonomo_monitorado.
Inicie a Live Todo. Feche o foco da REQ-394, confira a cobertura real e o PDF e entregue Claro e Escuro com amostra por componente. Um retorno consolidado após os checkpoints.
Somente Lab v3.1-conn2flow.local e Git seletivo da frente de temas conforme o guia. Sem REQ-401, release, deploy remoto ou projetos privados.
~~~
