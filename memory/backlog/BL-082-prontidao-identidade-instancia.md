---
id: "BL-082"
title: "Prontidão do Gestor e identidade da instância"
status: "IN-DISCUSSION"
date: "2026-12-13"
author: "architect"
target_repo: "conn2flow"
summary_short: "Distinguir resposta da API de uma instância identificada com banco e esquema operacionais."
summary_medium: "Distinguir resposta da API de uma instância identificada com banco e esquema operacionais.\nProposta do Home para avaliação do arquiteto do Core. Sem autorização de implementação."
---

# BL-082 — Prontidão do Gestor e identidade da instância

Origem [Home · REQ-025 / BATCH-023, fases 1 e 2A](../../../conn2flow-home/memory/implementation/desktop/batch-023.md) · C3 · 13/12/2026.

Em [api.php](../../gestor/controladores/api/api.php), /_api/health retorna healthy e timestamp. /_api/status informa 1.0.0 constante. Esse valor pode representar versão da API e não comprova a release do Gestor. O Home precisa distinguir painel estático, Lab e instalação própria.

- [ ] Preservar a resposta pública de vivacidade para consumidores atuais. Especificar contrato versionado de prontidão e avaliar verificador local ou consulta autenticada. Resposta pública mínima, sem identidade sensível, caminhos, SQL ou configurações.
- [ ] Separar versão da API, versão instalada e identificador opaco persistente da instância. Definir geração na instalação, estabilidade na atualização e comportamento de restauração e clonagem.
- [ ] Verificar conexão e esquema esperados em leitura com prazo limitado. Testar banco indisponível, esquema pendente, outra instância saudável, resposta HTML e acesso sem permissão. Falta de evidência conserva estado desconhecido.
- [ ] Home só oferece acesso avançado com origem, identidade e prontidão confirmadas. Reconferir no clique e preservar autorização pelo Gestor. O verificador interno do Home pode antecipar o piloto sem criar endpoint público.
