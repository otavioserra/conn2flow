---
id: "BL-184"
title: "configuracao: módulos grandes não salvam no limite padrão do PHP e outros formulários perdem o CSRF no corte"
status: "IN-DISCUSSION"
date: "2026-12-26"
author: "executor"
target_repo: "conn2flow"
summary_short: "Com max_input_vars=1000, módulos como perfil-usuario não salvam, e outros formulários grandes perdem o _csrf_token no corte."
---

# BL-184 — `configuracao`: módulos grandes não salvam no limite padrão do PHP e outros formulários perdem o CSRF no corte

- **Tipo**: Bug / UX
- **Status**: IN-DISCUSSION (rascunho, não promovido)
- **Severidade sugerida**: MÉDIA
- **Origem**: Core REQ-442 / BATCH-452, 2026-12-26
- **Componentes**: `gestor/bibliotecas/configuracao.php`, `gestor/assets/configuracao/configuracao.js`

## Contexto observado

1. Depois da REQ-442 nada mais é apagado e a recusa é clara, mas um módulo com muitas variáveis continua sem poder ser salvo com `max_input_vars=1000`.
2. `perfil-usuario` tem 519 variáveis em pt-br, mais de 1.000 campos.
3. Correção de dado do [BL-022](BL-022-configuracao-apaga-variaveis-post-truncado.md): o código não confirma "6 campos por variável / ~160 variáveis". Uma variável só exibida envia até 2 campos, e só a editada ou incluída envia até 6. O limite é atingido com pouco menos de 500 variáveis (conta por leitura dos templates, não medida).

## Proposta

Enviar só o que mudou, ou tudo num único campo JSON.

## Mesmo risco em outras telas

- Qualquer formulário grande perde o `_csrf_token` no corte e mostra "Sessão expirada". O conserto geral seria no `global.js`.
- Se o envio passar de `post_max_size`, o PHP descarta o POST inteiro e o usuário vê o 403 genérico.

## Menores, anteriores ao lote

- `gestor/modulos/modulos/modulos.php:309` e `gestor/modulos/variables/variables.php:44` auditam um POST recusado como `catalogo-alterado`.
- Dois operadores salvando ao mesmo tempo: o segundo regrava valores antigos por cima dos do primeiro e recria variável que o outro excluiu.
