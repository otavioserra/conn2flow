---
id: "BATCH-411"
req: "REQ-401"
title: "Identificador de campos na validação do navegador"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/integracao-core-pre-release"
base: "3da456e28"
commit: "3ff6dd3b2"
topology: "dupla"
autonomy: "supervisionado"
summary_short: "Quinze regras não achavam o campo e o reenvio do editor HTML pulava a validação; os dois corrigidos no runtime Tailwind."
---

# BATCH-411: REQ-401

Raiz: worktree `conn2flow-req373`.

## Causa

1. O PHP já emitia o `identificador` da regra, mas `interface-tailwind.js` só procurava `campo`. Quando `campo` é a coluna do banco (`nome`, `caminho`) e o controle tem outro name (`pagina-nome`, `paginaCaminho`, `template-nome`), a regra era pulada em silêncio.
2. **Fora do texto da REQ, achado na execução:** com o CSS compilado defasado, o editor HTML reenvia o formulário por `$(form).trigger('submit')`, que não dispara o evento nativo. Nesse caminho nenhuma regra rodava. O ouvinte passou a ser registrado pelo jQuery.

## Precedência

`name=campo`, `id=campo`, `name=identificador`, `id=identificador`, `campo[]`, `identificador[]`, só entre os controles do formulário enviado e refeita a cada envio. `campo` vem primeiro para que nenhuma regra que já casava mude de campo. Duplicado: vale o primeiro, como antes. Ausente ou desabilitado: ignorado. Radio e checkbox: vale a opção marcada.

## Mudança

- `gestor/assets/interface/interface-tailwind.js`: busca do campo, foco no primeiro inválido (abre a aba que o esconde), motivo junto do campo ligado por `aria-describedby`, aviso por cima da pré-visualização do editor e validação do reenvio.
- `gestor/bibliotecas/interface.php`: só comentário. A validação do servidor não mudou.
- `gestor/modulos/interface/interface.json`: espaço duplo numa mensagem pt-br.
- Testes: `tests/Unit/JS/req401-validacao.test.js` e `tests/E2E/req401-validacao.spec.js`.

## Antes e depois

Levantamento no Gestor real sobre SQLite: 98 regras renderizadas. O total de 107 citado na REQ não foi reproduzido; as 15 candidatas foram confirmadas.

| Módulo (adicionar, editar e clonar) | campo → identificador | Regras | Antes | Depois |
| --- | --- | --- | --- | --- |
| admin-templates | nome → template-nome | 3 | não casa | casa |
| admin-paginas | nome → pagina-nome | 3 | não casa | casa |
| admin-paginas | caminho → paginaCaminho | 3 | não casa | casa |
| publisher-pages | nome → pagina-nome | 3 | não casa | casa |
| publisher-pages | caminho → paginaCaminho | 3 | não casa | casa |

Regras que trocaram de campo: 0. `variables/ids-obrigatorios` segue sem campo na tela, como antes.

## Provas

| Suíte (Windows) | Runtime anterior | Agora |
| --- | --- | --- |
| Vitest `req401-validacao` | 10 falhas, 2 passam | 12 passam |
| Playwright `req401-validacao` | 8 falhas, 2 passam | 10 passam |
| Vitest completo | não rodado | 1811 passam, 2 pulados |
| PHPUnit focado | não rodado | 216 passam |
| Playwright `req396-foco-dialogos` | não rodado | 51 passam, 1 pulado |

- Os 3 módulos, nas 3 operações e em pt-br e en: inválido fica no navegador, com foco e mensagem; válido segue.
- Servidor: sem o evento `submit`, nome curto (três módulos) e caminho vazio (páginas e publicador) continuam recusados e nada é gravado.
- Evidências em `memory/raw/active/req401/`.

## Revisão independente

Aprovada com ressalvas baixas (`memory/raw/active/req401/revisao.md`). B1 a B4 foram corrigidas depois do parecer, e as duas mutações que sobreviviam agora são detectadas. De B5, só o espaço duplo foi corrigido.

## Limites e não provado

- A barra final do caminho só é exigida no navegador; o servidor aceita sem ela. Uma página criada por API sem a barra será barrada ao editar, com mensagem. As 280 páginas da semente cumprem.
- Abas do próprio editor HTML não abrem sozinhas (não usam `data-c2f-abas`); nenhuma regra atual está nelas.
- A checagem de caminho repetido durante o envio não existe no runtime Tailwind; só o servidor a faz.
- Não verificado: leitor de tela, módulos do conn2flow-site em execução e telas de edição sem registro na semente.

## Pacote pré-release: pipeline, Lab e bateria

- Commit `3ff6dd3b2`; `.min.js` e demais derivados em `b6fb233b1`.
- Pipeline único `./c2f manager:update-all --target=conn2flow-v31-local`: código 0 ([log](../raw/active/integracao-pre-release/pipeline-v31.log)).
- Lab v3.1, nos três módulos (1440 e 393 px): nome vazio (e caminho vazio em páginas e publicador) barrado no navegador ao adicionar e editar, com foco, aviso e nenhuma gravação; criação válida executada a 1440 px. Evidências em `raw/active/integracao-pre-release/lab-v31/`.
- Bateria Linux em `5839982ea`: PHPUnit 3214 sem falha (12 pulados); Playwright 376 sem falha (5 pulados); Vitest 1813 com 1 falha na rodada completa (limite de 5 s por disputa de CPU, código 1) e 0 falhas sozinho (2 pulados). A falha não é de teste da REQ-401.
- Detalhe do pacote na [nota de consolidação](../reports/consolidacao-pre-release-core-2026-12-23.md).

## Reversão

Reverter o commit do lote e regenerar os derivados. Não há migration nem mudança de dados.

## Modelos

Executor Opus 5.6; revisor Opus 5.6.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
