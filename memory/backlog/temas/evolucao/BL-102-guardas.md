---
id: "BL-102"
title: "Guardas independentes para recursos e extensões"
status: "BACKLOG"
date: "2026-12-17"
author: "architect"
target_repo: "conn2flow"
summary_short: "Pesquisa futura de integridade fora do alcance de sobrescritas do projeto."
---

# BL-102 — Guardas independentes para recursos e extensões

Pesquisa futura de integridade fora do alcance de sobrescritas do projeto.

## Proposta e critérios para promoção

Fora da REQ-373. Comparar verificação integrada ao build com verificador separado, base de confiança externa ao pacote e privilégios distintos. Mapear alteração de rota, formulário, ação, permissão, contrato DOM e script. Registrar origem, desvio e exceções aprovadas. Prever revisão humana, falso positivo, evidência de adulteração do próprio verificador e modo diagnóstico. Não prometer inviolabilidade nem bloquear customizações legítimas.

Origem em [planejamento R3](../../../human-requests/temas/plano.md). Ideia para refinamento após retorno humano, sem execução neste lote.

## Hipótese de níveis para estudo posterior

Reusar as versões e hashes atuais dos recursos. Para os arquivos do sistema manter um manifesto de referência independente por versão do Core, com caminho canônico, proprietário, digest e classificação dos módulos essenciais. Distinguir o roteador gestor/gestor.php da biblioteca gestor/bibliotecas/gestor.php. Não aceitar que o próprio pacote de projeto redefina seu nível ou sua referência.

| Nível proposto | Exemplo | Comportamento a validar |
| --- | --- | --- |
| A | Tema ou recurso próprio | Validar escopo e registrar alteração |
| B | HTML de página substituído pelo projeto | Preservar a capacidade e alertar se mudou o contrato de origem |
| C | Extensão funcional ou módulo sensível | Conferir permissão específica e evidências de compatibilidade |
| D | Roteador gestor/gestor.php ou caminho crítico reservado | Impedir substituição pelo deploy comum de projeto. Exigir processo de atualização do Core ou autorização excepcional independente vinculada ao alvo e à alteração |

Níveis provisórios de integridade, distintos das categorias de compilação. Simular em ambiente isolado uma alteração legítima, uma tentativa sem permissão e uma falha parcial. Preferir rejeição antes de escrever. Se a operação já começou, verificar uma recuperação com cópia conhecida e íntegra e preservar alterações concorrentes. Registrar decisão, versão, ator, escopo e motivo sem segredos. Validar que uma exceção expirada ou para outro pacote não se aplica. Nenhuma implementação, concessão de permissão ou rollback autorizado por este backlog.
