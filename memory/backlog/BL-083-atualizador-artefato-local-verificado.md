---
id: "BL-083"
title: "Atualização offline com caminho e integridade explícitos"
status: "IN-DISCUSSION"
date: "2026-12-13"
author: "architect"
target_repo: "conn2flow"
summary_short: "Desvincular a seleção do pacote local dos diretórios convencionais de desenvolvimento."
summary_medium: "Desvincular a seleção do pacote local dos diretórios convencionais de desenvolvimento.\nProposta do Home para avaliação do arquiteto do Core. Sem autorização de implementação."
---

# BL-083 — Atualização offline com caminho e integridade explícitos

Origem [Home · REQ-025 / BATCH-023, fases 1 e 2A](../../../conn2flow-home/memory/implementation/desktop/batch-023.md) · C4 · 13/12/2026.

O [atualizador](../../gestor/controladores/atualizacoes/atualizacoes-sistema.php) procura gestor.zip em conn2flow-github e tenta também a árvore de teste Docker. O requisito é permitir origem explícita fora dessas convenções. Escopo separado da instalação inicial e do fluxo de migrações do [BL-066](BL-066-atualizador-cli-etapa-banco-em-subprocesso.md).

- [ ] Especificar opção CLI de caminho local e SHA-256 esperado por fonte confiável. Preservar invocação legada documentada. Caminho explícito inválido deve falhar sem buscar outro pacote ou acessar a rede.
- [ ] Validar integridade e versão antes da extração e preservar a seleção ao reiniciar o atualizador. Recusar pacote ausente, truncado, incompatível ou divergente sem alterar instalação ou banco.
- [ ] Demonstrar atualização offline em diretório com espaços e sem Docker. Registrar versão anterior, destino e hash, sem dados sensíveis. Ensaiar recuperação de arquivos e banco juntos após falha de migração. Identificar limites do snapshot atual.
