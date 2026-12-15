---
id: "BL-079"
title: "Conciliar requisitos PHP do README e do instalador"
status: "ICEBOX"
date: "2026-12-13"
author: "architect"
target_repo: "conn2flow"
summary_short: "Verificar o mínimo suportado por release e distinguir a versão PHP 8.5 usada por Otávio dos requisitos publicados."
summary_medium: "Verificar o mínimo suportado por release e distinguir a versão PHP 8.5 usada por Otávio dos requisitos publicados.\nExecução supervisionada com evidências por lote e homologação de Otávio."
---

# BL-079 — Versões de PHP na documentação

Em 13/12/2026 Otávio confirmou o uso satisfatório de PHP 8.5. O [README](../../README-PT-BR.md) menciona 8.1+ e o [guia](../../ai-workspace/pt-br/docs/guides/installation.md) menciona 8.3+. Adiado por decisão do operador.

- [ ] Conferir a release, matriz de CI, sintaxe, extensões, PHP CLI e servidor web antes de fixar o mínimo.
- [ ] Distinguir versão mínima, versões testadas e versão recomendada. Conferir guias PT-BR e EN e mensagens do instalador em lote próprio.
- [ ] Não alterar os guias ou o instalador na onda Home.
