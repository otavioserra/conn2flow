---
id: "ONDA-TEMAS-02"
title: "Temas • Integração do piloto e sequência de cobertura"
status: "implemented-pending-homologation"
date: "2026-12-21"
author: "architect"
target_repo: "conn2flow"
summary_short: "Um acionamento para consolidar o piloto e executar inventário, galeria e cobertura do Clássico."
---

# Onda 2 • Acionamento humano único

## Parecer do Master • 21/12/2026

Integração confirmada no histórico de origin/main em ef5b8da2. As instruções de abertura abaixo são históricas. Homologação humana pendente. O lote foi executado e a cobertura do Clássico segue parcial. Ver [próxima onda](onda-3/guia.md).

- BATCH-397 e BATCH-398 implementados. BATCH-399 com 98 de 109 rotas em escopo (89,9%), incluindo admin-plugins/executar apenas em tela montada. Não chamar a rota real. Quatro exclusões completam 113. A matriz de lab1 ainda marca 97/12. lab2 fecha forms/view em seis rotas revisitadas e leva a 98/11. Dos 812 estados, 601 foram alcançados. Repouso com zero cores residuais no recorte medido não comprova todos os estados.
- Aceito o aumento de controles.css de 28.520 para 30.928 bytes gzip (+2.408 B). Rede quente 0 B e consultas estáveis no cenário medido. Manter flag desligada por padrão. Cobrar nova medição nas próximas mudanças.
- Conferência documental e de Git, sem reexecutar Lab ou suítes pelo Master. A árvore de produto do commit de teste 78621da9 corresponde à integrada. Reconciliar os 12 alvos_ia sem presumir causalidade. A rotina dashboard_remover_pagina_instalacao_sucesso já existia antes da onda e explica a possibilidade de retirada automática, sem atribuir a requisição exata.
- Registros de teste mínimos condicionados ao envio do prompt da onda 3 e aos controles da REQ-392. Sem execução automática pela publicação deste parecer. Não incluir mudanças das frentes paralelas. Nas integrações com 371 verificar a reserva do Gravatar além da aparência.

## Abertura histórica • não repetir

Projeto conn2flow. Governança em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow. Implementação em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373, branch inicial feat/req-373-temas. Dupla com c2f-persona-execution-architect. A partir do envio do prompt pelo operador, execução autonomo_monitorado desta fila, máximo dois subagentes simultâneos, sem redelegação e com um único responsável por arquivo. Cada despacho inclui papel, projeto, raiz absoluta, branch, REQ, BATCH, escopo, autonomia, provas e pendências. Se não houver delegação disponível, registrar e executar em sequência. O operador autorizou commit seletivo, push e merge na main da frente de temas em 21/12. Não requer nova permissão Git dentro deste escopo. A homologação formal é humana. Não assinar pelo operador.

## Live Todo • quatro blocos em sequência

- [x] [REQ-373 R3](req-373.md) / BATCH-383. Aplicar a segunda revisão do [parecer](parecer-373.md). O piloto está implementado e corrigido. Conferir a árvore de trabalho, preservar a prova de 19/19 e consolidar o lote antes de iniciar as alterações novas. Não repetir o desenvolvimento do piloto.
- [x] [REQ-387](req-387.md) / BATCH-397. Inventário Python em leitura, incluindo origem dinâmica e matriz por rota. Categoria B.
- [x] [REQ-388](req-388.md) / BATCH-398. Galeria técnica com componentes reais e documentação. Categoria C.
- [x] [REQ-389](req-389.md) / BATCH-399. Cobertura administrativa do Clássico em grupos verificáveis, regressão e custo final. Categoria C.

Mostrar Live Todo e registrar revisão independente e evidências por bloco. Após correção repetir verificações do bloco todo. Sem parar entre blocos aprovados. Se houver falha em uma integração, manter o trabalho em branch e avançar nas partes independentes. Interromper só a operação afetada diante de bloqueio real, choque de autoria, alteração destrutiva ou decisão humana necessária. Não incluir REQ-390, outras frentes, novos temas, mudanças de autenticação ou projetos externos. Ao fim, entregar um relatório copiável para o Master com commits, SHA de cada integração, resultados, rotas pendentes, reversão e próximos passos.

## Git, concorrência e validação

1. Consultar CURRENT e rodar mdd req preflight da REQ e dos BL promovidos na raiz de governança. Conferir status, branch, worktrees, remotes e ancestralidade atual antes de cada operação. A governança está em outra árvore. Integrar somente os respectivos documentos técnicos e trechos de índices, sem copiar arquivos de trabalho alheios ou substituir CURRENT, checklist ou diário inteiros. Não transferir dados privados, evidências brutas, credenciais ou capturas identificáveis ao repositório público. Registrar versões e provas resumidas.
2. O coordenador realiza commits seletivos por lote com caminhos explícitos. Conferir diff staged e diff --check incluindo os novos arquivos. Auditar derivados e separar ruído como incrementos de versão de AlvosIaData sem vínculo comprovado. Subir cada branch pelo nome explícito, sem força. Não usar git add global, reset ou limpeza. Registrar SHAs. Preservar a worktree e junctions neste acionamento.
3. REQ-374 (sistema e segurança), 372 e 386 são frentes independentes. Não aguardar, publicar, absorver ou integrar branches delas. Trabalhar só na worktree autorizada. Atualizar a referência origin/main e integrar somente a main publicada antes da prova final. Se a main incorporar 371, combinar a regra de usuario_preferencia_chave_reservada com USUARIO_GRAVATAR_CHAVE. O Git pode perder a proteção sem conflito textual. Conferir teste Req373AparenciaRuntimeTest e reservas da aparência e do Gravatar. Se 371 ainda não chegou, registrar alerta de integração no lote e garantir que a suíte combinada cobre as duas proteções quando coexistirem. Revisar também perfil, roteador, topbar e controles. Não antecipar código de outras frentes.
4. Apenas Lab v3.1-conn2flow.local autorizado. Confirmar destino, disponibilidade, locks e origem antes de cada pipeline. Em alterações visuais ou integração que mude o resultado, regerar derivados e cli/demo-wasm.allowlist, executar ./c2f manager:update-all completo em foreground e sequencial, sem --skip-css, sem cópia manual ou retirada. Em B apenas checks locais. Conferir segurança, Vitest, PHPUnit em processo único, aceite com externo e comparação visual na composição efetiva. Reutilizar provas atuais se o conteúdo validado e a base forem idênticos. Manter flag desligada por padrão no produto. Sem deploy remoto, release ou tag.
5. Após revisão e validação, integrar o piloto na main e depois a onda concluída em branch própria a partir da base validada, na mesma worktree. Respeitar proteção da branch e política de PR. Somente avançar a main para resultado testado e com origem atual confirmada. Se o remoto avançar, reavaliar a composição e repetir provas afetadas antes de tentar novamente. Nunca sobrescrever main nem trocar o checkout de outro agente. Confirmar SHA remoto e comunicar o ponto de integração no recibo. Nenhuma autorização de integração de lotes de terceiros.
