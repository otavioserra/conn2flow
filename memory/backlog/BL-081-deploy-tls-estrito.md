---
id: "BL-081"
title: "Verificação TLS obrigatória no deploy autenticado"
status: "IN-DISCUSSION"
date: "2026-12-13"
author: "architect"
target_repo: "conn2flow"
summary_short: "Eliminar a desativação de TLS para projetos locais e validar a confiança também na verificação pós-deploy."
summary_medium: "Eliminar a desativação de TLS para projetos locais e validar a confiança também na verificação pós-deploy.\nProposta do Home para avaliação do arquiteto do Core. Sem autorização de implementação."
---

# BL-081 — Verificação TLS obrigatória no deploy autenticado

Origem [Home · REQ-025 / BATCH-023, fases 1 e 2A](../../../conn2flow-home/memory/implementation/desktop/batch-023.md) · C2 · 13/12/2026.

Bloqueia envio autenticado ao Home. [ProjectDeployCommand.php](../../cli/src/Commands/ProjectDeployCommand.php) chama [deploy-project-v2.sh](../../ai-workspace/en/scripts/projects/deploy-project-v2.sh). O ramo local usa -k mesmo com --cacert e envia Bearer a /_api/project/update. [instalacao-manifesto.php](../../gestor/bibliotecas/instalacao-manifesto.php) também tem verificação HTTP com validação de certificado desativada. Distinguir os dois fluxos. Não há evidência de vazamento.

- [ ] Manter validação de cadeia e nome para todo destino, inclusive local, .local e .test com porta explícita. Conferir variantes PT/EN e transportes equivalentes. Não reclassificar ambiente para contornar a regra.
- [ ] Documentar confiança do sistema ou CA configurada por ambiente e migração para usuários locais. Sem fallback inseguro. Restringir redirecionamentos para impedir envio de credencial a outra origem.
- [ ] Testar em serviço isolado com credenciais sintéticas e certificados válidos, expirados, não confiáveis e de nome divergente. Comprovar ausência de requisição autenticada em falha, sem segredos nos logs. Conferir curl no Windows e Linux.
- [ ] Verificação pós-deploy deve sinalizar falha de confiança separada de indisponibilidade e não atestar sucesso com TLS inválido. Preservar destinos remotos válidos e documentar recuperação. [Referência curl](https://curl.se/docs/sslcerts.html).
