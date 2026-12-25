---
id: "BATCH-450"
req: "REQ-440"
title: "Bundle Tailwind consolidado por projeto, camadas CSS e aviso de atualização"
status: "in-progress"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Implementação da DEC-140 (bundle consolidado, opt-in), do BL-168 e do aviso de atualização legível nos quatro temas. Em andamento."
---

# BATCH-450: bundle Tailwind consolidado por projeto

[REQ-440](../human-requests/req-440.md) · [DEC-140](../decisions/DEC-140-bundle-tailwind-consolidado-por-projeto.md). Base: `f1a725afd`.

## 1. Live Todo

- [x] Requisição, lote e decisão abertos.
- [ ] Compilação, `css:rebuild` e `css:audit`.
- [ ] Runtime, camadas CSS (BL-168), editor visual e Editbar.
- [ ] Aviso de atualização nos quatro temas.
- [ ] Derivados, uma única vez.
- [ ] Regressão no Linux e revisão independente.
- [ ] Publicação no dev1, com backup, e comparação antes e depois.
- [ ] Recibos e índices.

## 2. Frentes

Quatro implementadores, com um dono por arquivo e o mesmo contrato técnico.

| Frente | Arquivos |
| --- | --- |
| Compilação e CLI | geração de recursos, `css:rebuild`, `css:audit` |
| Runtime e editor | `gestor/bibliotecas/gestor.php`, editor visual, Editbar |
| Aviso de atualização | recursos do Dashboard e testes de tema |
| Documentos e provas | `memory/`, medições e roteiros |

## 3. Medições

Feitas em 2026-12-25 numa cópia isolada de um projeto real, com 8 núcleos. A coluna "Prévia" usou o código anterior às correções da revisão: refazer com o final.

| Medida | Modo antigo | Prévia |
| --- | --- | --- |
| `css:rebuild --todos --dry-run` | 5 min 23 s | 2 min 28 s |
| `resources:sync` completo, forçado | 36,1 s | 26,5 s |
| Ciclo após mudar um layout (281 folhas nos dois) | 18,4 s | 12,7 s |
| HTML somado de 74 medições públicas | 22,3 MB | 8,4 MB |
| CSS dentro do HTML, nas mesmas 74 | 15,5 MB | 1,6 MB |

A diferença em `resources:sync` **não** é ganho do modo: o número de folhas compiladas é o mesmo, e o bundle é trabalho a mais. O ganho está em `css:rebuild` e no peso das páginas.

## 4. Testes

A preencher.

## 5. Revisão independente

Primeira rodada: correções pedidas e registradas na DEC-140.

- Cobertura estrita por regra, sem exceção por uso. O bundle inclui as classes das folhas que substitui.
- Critério próprio para o delta do editor: mesma classe, mesmo contexto e mesmos valores; diferente, é emitido.
- Regra do runtime por página, a partir da folha do layout final.
- Manifesto com `css_bytes`, detalhes em arquivo separado e trava única no build.
- `css:rebuild` obrigatório depois de deploy e ao desligar.

Segunda rodada: aprovado com ajustes. Roteiros de publicação corrigidos: o `css:rebuild` que não compila agora falha, a etapa do projeto e as duas voltas só terminam com ele, e uma parada antecipada solta a trava. Provado com 35 casos simulados.

Cobertura medida na segunda rodada: 972 de 1.050 recursos; bundle de 338 KB, 42 KB com gzip.

Achados da prova na cópia, encaminhados à frente da CLI:

- Com `resources/` antigo no disco, o `css:rebuild` gerava bundle sem classes do cabeçalho e do rodapé e mesmo assim as dava como cobertas. Mudavam 50 de 74 medições.
- O `css:rebuild --todos` caía com "MySQL server has gone away" onde o `wait_timeout` do banco é de 10 s.

Parecer final: a preencher.

## 6. Pendências

- Conferir as correções e medir de novo com o código final.
- Sobras: [BL-174](../backlog/temas/BL-174-verificacao-de-atualizacao-sem-origem.md), [BL-175](../backlog/temas/BL-175-delta-do-editor-depende-do-bundle.md) (alta), [BL-176](../backlog/temas/BL-176-editor-sem-layout-e-peso-da-tela.md), [BL-177](../backlog/temas/BL-177-contraste-do-aviso-no-original.md), [BL-178](../backlog/temas/BL-178-templates-do-core-com-folha-propria.md) e [BL-179](../backlog/temas/BL-179-comparacao-do-delta-casos-menores.md).

- Homologação humana no dev1.
