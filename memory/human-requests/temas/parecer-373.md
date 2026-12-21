---
id: "PARECER-373"
title: "Revisão Master do piloto R3 e retorno de correções"
status: "reviewed-with-reservations"
date: "2026-12-21"
author: "architect"
target_repo: "conn2flow"
summary_short: "Preservar piloto e corrigir recuperação, integração das preferências e provas de compatibilidade antes do merge."
---

# REQ-373 R3 / BATCH-383 • Parecer do Master

Parecer sobre a [requisição](req-373.md) em conn2flow, raiz C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow. Implementação em C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373, feat/req-373-temas, base 8304c48c, sem commit no momento da revisão. Ler memory/implementation/BATCH-383.md e memory/raw/active/req373/saidas nessa segunda raiz. Dupla supervisionada. Aprovação visual parcial do operador registrada no lote. A homologação formal e autorizações Git continuam pendentes.

## Primeira revisão • correções solicitadas em 21/12 (histórico)

- [ ] **Alta • Recuperação de recursos.** Em gestor/controladores/agents/arquitetura/recuperacao-dados-recursos.php, rdr_resolve_lang (211–215) assume pt-br para a base. Os caminhos de arquivos e metadados (222–243) incorporam idioma. As duas configurações em gestor/resources/tables_config.json (216–260) usam themes/themes.json. Assim a recuperação pode dirigir a base e a parcela local ao mesmo caminho. A falha anterior do recuperador afeta diretamente o novo recurso. Preservar language_agnostic na leitura da configuração, resolver a raiz corretamente e testar o ciclo gerar → recuperar em diretório temporário → gerar. Provar base e variação com mesmo ID e CSS distinto, tema só de idioma e ausência de mudanças nos demais recursos. Sem executar recuperação sobre autoria real. Se a correção genérica exigir ampliar o contrato, proteger explicitamente o caso afetado e devolver o impacto ao Master antes de integrar.
- [ ] **Alta • Preferências.** A proteção de admin_appearance funciona na prova apresentada. O predicado em gestor/bibliotecas/usuario-preferencias.php:63 e o caminho em gestor/modulos/dashboard/dashboard.php:658 e 3626 ainda permitem chaves desconhecidas. Corrigir a afirmação de bloqueio geral. Inventariar e testar as chaves legítimas antes de restringir o gravador do Dashboard a elas, preservando extensões comprovadas e os controles de acesso. Testar chave desconhecida e reservadas, com flag ligada e desligada. Na integração preservar também a reserva de USUARIO_GRAVATAR_CHAVE da REQ-371. Não aceitar a simples escolha de um lado do conflito. Não ampliar a outros endpoints.
- [ ] **Compatibilidade • Layout alternativo.** Em gestor/gestor.php:3796–3808 a topbar passa a incluir controles mesmo sem adesão ao tema. Criar fixture isolada de layout próprio com topbar sem marca de temas e sem controles prévios. Comparar CSS, JS, menu, foco e formulários com a base nas duas larguras, inclusive flag desligada. Se houver diferença funcional ou visual indevida, restringir a inclusão ou corrigir a integração. Concluir a prova de HTML próprio no mesmo ID em Lab ou fixture de integração que percorra SQL e renderização.
- [ ] **Aceite • Contraste.** Oito casos do Clássico sem falhas e 28 ocorrências no tema fictício em oito casos. Isolar se a causa é valor da fixture ou regra compartilhada. Corrigir na origem. Executar novamente os 19 itens com o externo incluído, sem relaxar os limites. Manter a versão problemática como teste negativo se útil. Registrar os contrastes herdados do Original separadamente. Repetir hashes da autoria na rodada final, login convencional com conta fictícia se disponível e teste de avatar. Não simular sucesso nos cenários sem prova.
- [ ] **Recibo.** Corrigir versões conforme os dados finais e identificar separadamente a versão no SQL. Em 21/12 os arquivos gerados mostram Original 1, Clássico global 2 e pt-br 1. Registrar correções, testes, erros herdados e limites em BATCH-383 e checklist. Atualizar evidências sem segredos ou dados privados. Manter a cópia de segurança e a worktree.

## Decisões de integração

Aceitar provisoriamente o custo de compatibilidade, sem meta arbitrária de redução. css-por-pagina.txt mostra painel 198896 → 229708 → 232292 bytes sem compressão em main, off e on. varredura-final.txt reporta zero diferenças com a flag desligada nas telas medidas e regressão ao retirar a ponte. A diferença total inclui CSS compartilhado e derivados. Não atribuir o delta inteiro a um único arquivo. Medir bytes transferidos com compressão e cache frio/quente no painel e perfil e discriminar folha compartilhada e CSS embutido. Otimizar em etapa própria se necessário. Manter flag desligada por padrão.

A branch da REQ-372 em a847cd63 contém 367 e 371. Verificar novamente ancestralidade e aprovação antes de integrar. Preferência de sequência: pacote 367/371/372 conforme liberações humanas, 374 se validada, 373 por último. A 374 ainda estava sem commit e pendente de validação. Não torná-la dependência técnica obrigatória. Se adiada, testar novamente a composição quando entrar. Reconciliar fontes antes de regenerar derivados e cli/demo-wasm.allowlist, validar com base integrada. Repetir regressões e compatibilidade de cadastro, preferências, topbar e Dashboard.

Revisão estática e conferência dos artefatos do Lab, sem nova execução de navegadores, suítes ou deploy pelo Master. git diff --check do conteúdo rastreado passou. Recomendar commit seletivo local após correções e autorização do operador. Não publicar material bruto sem revisão. Sem merge, push, release ou remoção. BL-096 e BL-100 aguardam retorno deste lote.

## Acionamento pelo operador

Usar o roteiro acima somente após o envio do prompt humano. Até dois subagentes simultâneos, sem redelegação. Escopo exclusivo de correções. Conferir disponibilidade do único Lab autorizado, v3.1-conn2flow.local. Não tocar outros Labs ou outras worktrees. Somente coordenador executa pipeline sequencial. Retornar ao Master com provas e pendências.

## Segunda revisão do Master • 21/12/2026 • prevalece sobre o parecer inicial

Favorável ao fechamento técnico do piloto e à integração controlada. Não equivale a assinatura humana. Em memory/raw/active/req373/rodada-2 da worktree, r2-aceite.json traz 19 PASSOU com externo, hashes-resumo.txt registra o mesmo SHA-256 e 2.202 linhas, e os arquivos de varredura registram zero diferenças nas telas cobertas. Conferidos escopo do recuperador restrito a themes, oito chaves exatas no Dashboard e teste de integração da reserva do Gravatar. Relatório do Executor registra 1.479 Vitest, 3.047 PHPUnit sem erros e 18 pulados. Os seis erros da primeira rodada eram efeito da divisão em processos. O Master não reexecutou as suítes ou o Lab.

Aceitar custo medido no piloto. Sobre a referência do painel, +31.613 B sem compressão com flag off, dos quais 21.390 B compartilhados, mais 2.584 B ao ativar. Não há comparação de rede com main. Reavaliar o custo do perfil. Manter flag desligada por padrão. Login e avatar provados em SQLite, limites do Lab, contraste herdado, recuperação MySQL e Tailwind v3 conforme BATCH-383. Não ampliar a recuperação a outras tabelas neste lote.

O operador autorizou commit seletivo, push e merge na main da frente de temas. O Arquiteto de Execução coordena Git ao receber o acionamento da [onda seguinte](onda-2.md). A autorização substitui a restrição Git anterior para esta frente. Não aguardar a REQ-374 nem incorporar trabalho dela ou de outras branches por conta própria. Conferir a base viva e proteger a combinação das reservas da 371 e 373 independentemente da ordem de chegada. Preservar o histórico das revisões, sem declarar homologação humana ou autorizar release.
