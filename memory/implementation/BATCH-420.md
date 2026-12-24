---
id: "BATCH-420"
req: "REQ-410"
title: "Perfil padrão por idioma só muda por troca explícita"
status: "implemented-pending-homologation"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-420 — REQ-410: preservar o perfil padrão por idioma

Executor A da Onda 3 (BATCH-419). Modelo: Opus 5.6. Sem commit, deploy, publicação ou migration. Revisão independente concluída (seção no fim); homologação humana pendente.

## Antes e depois

| Situação | Antes | Depois |
| --- | --- | --- |
| Criar qualquer perfil | apagava o padrão de todos os idiomas | não mexe no padrão |
| Marcar um perfil como padrão | apagava o padrão dos outros idiomas e marcava as linhas do perfil em todos | troca só no idioma do registro |
| Desmarcar, inativar ou excluir o único padrão ativo de um idioma | gravava; cadastro e conversão paravam | recusa, com o nome do idioma; escolher outro antes |
| Dar permissão administrativa ao único padrão em uso | gravava; o cadastro passava a recusá-lo | recusa, orientando a escolher outro padrão antes. Padrão que já estava inelegível continua editável |
| Padrão mudou com a tela aberta | a última gravação vencia | a troca é recusada; salvar outros campos continua e não desfaz a troca alheia |
| Perfil inativo, de equipe, de outro idioma, que publica pela API ou com permissão administrativa | virava padrão, e o cadastro o recusava depois | recusa ao salvar, sem gravar nada |
| Nenhum ou mais de um padrão no idioma | a tela não avisava | avisa e orienta; ativar a chave no perfil certo resolve |
| Excluir um perfil que ainda tinha a marca (idioma com dois padrões), após a revisão | a linha guardava a marca e a atualização devolvia dois padrões | a exclusão limpa a marca, e a atualização ignora a marca de linha excluída |
| Incluir na lista de publicação do Ambiente o padrão aceito em uso, após a revisão | gravava e o cadastro parava | recusa com orientação (prova no BATCH-423) |
| Tela | só a chave | padrão atual de cada idioma e confirmação com o que sai, o que entra e o impacto |

## Desenho

- Leitura e troca em `cadastro-publico.php`, com a elegibilidade da REQ-374: `cadastro_publico_perfil_padrao_estado`, `cadastro_publico_perfis_padrao_ativos` e `cadastro_publico_perfil_padrao_trocar`. Contrato para o Site em `c2f-onda3/contrato-perfil-padrao.md`.
- A troca roda dentro de `autoridade_perfil_mudar()`, na mesma trava e transação, por último: vale o perfil como ficou, com as permissões do mesmo envio.
- `usuarios_perfis_mudar()` compara os padrões ativos antes e depois de toda escrita da tela. Idioma que perdeu o seu, ou cujo padrão deixou de ser aceito pelo cadastro (`cadastro_publico_perfis_padrao_aceitos`), desfaz tudo. A recusa de autoridade da REQ-405 tem prioridade na mensagem.
- Só é pedido o que difere do que a tela mostrou (`padrao_versao`). A troca exige `padrao_confirmado`, gravado pelo diálogo.
- Página personalizada sem os campos novos continua salvando, mas não troca o padrão.
- Auditoria: `padrao-alterado`, com operador, idioma e ids.
- Não há cópia nem importação de perfis nas telas do Core.

## Provas

| Prova | Resultado |
| --- | --- |
| 6 testes HTTP novos contra o código anterior | os 6 reprovam |
| Os mesmos no código atual (roteador real, SQLite, pt-br e en, cadastro público real) | 6 passam |
| Duas trocas simultâneas em processos separados, recusa e volta atrás | SQLite e MariaDB passam; banco descartável removido |
| Tela: cancelar, confirmar, único padrão, padrão inativo (Vitest) | 3 passam; suíte Vitest completa: 1496 passam, 0 falhas |
| Chromium, 1200 e 390 px, HTML e JS do disco: teclado, Esc, foco de volta, sem rolagem lateral | conferido; não é o painel autenticado |
| Leitura do Site 277 (`scheduling_clients_perfil_cliente`, sem alterar o Site) | início `4/2`; após criar outro perfil `4/2`; após troca em pt-br `5/2`; com o comando antigo `0/0` |
| `PerfilPadrao`, versão final, em MariaDB | 17 testes, 192 asserções, 0 falhas |
| Perfil padrão, autoridade, contas e hooks de perfis, versão final, em SQLite | 71 testes, 773 asserções, 0 falhas, 20 pulados (só rodam em MariaDB) |
| Autoridade e contas da REQ-405, versão final, em MariaDB | 53 testes, 804 asserções, 0 falhas |
| Atualizador, semente, cadastro e hooks | 128 testes, 856 asserções, 0 falhas, 1 pulado |
| Regressão da REQ-405 pelas telas (`ContasPerfisReq405`) | passa. A primeira rodada teve 4 falhas causadas por este lote (página sem os campos novos), corrigidas |
| Autoridade da REQ-405 em processos separados (`AutoridadeContasReq405`) | SQLite e MariaDB passam, depois de acrescentar a coluna `padrao` à tabela do teste |
| Vizinhos: cadastro, convite, recursos, autorização, atualizador (antes do fechamento) | 366 testes, 0 falhas |

Não executado: suíte PHP completa, Lab, conversão completa da 277 no painel, leitor de tela. A suíte completa rodou depois (ver "Regressão integrada").

## Atualização

A escolha da instalação vence a semente. `perfisPadraoDaInstalacao()`, em `atualizacoes-banco-de-dados.php`, roda em `sincronizarTabela()` antes da comparação: a semente só define o padrão no idioma que ainda não tem perfil. Não há reparo em massa.

| Caso, com o atualizador e a semente reais | Antes | Depois |
| --- | --- | --- |
| Outro padrão escolhido e depois atualização | dois padrões em pt-br | mantém o escolhido |
| `consumidores` renomeado e depois atualização | dois padrões em pt-br | mantém o renomeado |
| Instalação nova ou idioma novo | um por idioma | igual |

`atualizacao-plugin-banco-de-dados.php` segue a mesma regra para plugin que traga perfil padrão próprio; a prova está no BATCH-423.

Correções após a revisão R3 feitas pelo executor D. Os testes da exclusão, da atualização com sobra excluída, da lista de publicação e do pacote reprovam no código revisado e passam no atual. A troca chamada sozinha, sem trava por fora, ganhou teste: sem a trava interna ele reprova. REQ-410 em SQLite e MariaDB: 30 testes, 270 asserções, 0 falhas.

## Limites e achados

- Na recusa, o formulário recarrega e o que foi digitado se perde, como nas demais recusas desta tela.
- Instalações que já perderam o padrão não são reparadas: a tela orienta.
- Anterior a este lote: a edição lê e grava nome e demais campos do perfil nas linhas de todos os idiomas; o nome mostrado pode ser o do outro idioma.
- Se o único padrão de um idioma estava em linha já excluída antes desta versão, a atualização não escolhe outro: a tela orienta.
- A atualização também devolve `status='A'` a um perfil da semente que foi inativado ou excluído.

## Arquivos

`gestor/bibliotecas/cadastro-publico.php`; `gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php`; `gestor/modulos/usuarios-perfis/{usuarios-perfis.php,usuarios-perfis.js,usuarios-perfis.json}` e as páginas `adicionar` e `editar` em pt-br e en. Testes: `tests/Integration/{PerfilPadraoReq410,PerfilPadraoConcorrenciaReq410}IntegracaoTest.php`, `tests/Integration/PerfilPadraoAtualizacaoReq410Test.php`, `tests/Unit/PHP/AtualizadorPerfilPadraoReq410Test.php`, `tests/Fixtures/PerfilPadraoProcesso.php`, `tests/Unit/JS/usuarios-perfis-padrao-req410.test.js`; ajustes de apoio em `tests/Unit/PHP/UsuariosPerfisHooksReq316Test.php` e `tests/Integration/{AutoridadeContasReq405,ContasPerfisReq405}IntegracaoTest.php` (o item comum passou a ser provado em um perfil que não é o padrão).

Gerados no fechamento: ver "Derivados gerados".

Comandos: `php vendor/bin/phpunit -c phpunit.xml --filter 'PerfilPadrao'`; MariaDB com `C2F_TEST_MARIADB` (roteiro em `c2f-onda3/A/a-maria.sh`); `npx vitest run usuarios-perfis-padrao`.

## Revisão independente

R3 (Opus 5.6). Primeiro veredito: aprovado com ressalvas (C: dois padrões voltavam depois de exclusão e atualização; D, anterior ao lote: o padrão era aceito na lista de publicação; E, com a REQ-413: pacote concedia ao perfil padrão). O executor D corrigiu. Veredito final: **aprovado** para o dev1.

Achados baixos que ficaram: pacote instalado por operador com todas as permissões ainda pode definir o dono (`id_usuarios_dono`) do perfil padrão; a atualização reativa perfil da semente inativado ou excluído.

## Regressão integrada

Operador T (Claude Sonnet 5.6), 22/12, sobre a composição `main` (26ba1b11e) + Sistema, sem Temas, em Linux (PHP 8.5.12): PHPUnit 3445 testes, 3386 passam, 59 pulados, 0 falhas; MariaDB 68/68 e mais 9/9 do instalador de plugin (REQ-413); Vitest 1500/1500; E2E em Chromium, depois do ajuste das especificações, `req378-segredos` 9/9 e `req385-convite` 7/7. Dos pulados, 54 pedem MariaDB e passaram nas rodadas próprias, exceto 3 de `PublisherIndexWidget` (pedem o banco `conn2flow_test`); os outros 5 são antigos. Os números são do conjunto, não só deste lote.

## Derivados gerados

`usuarios-perfis.json` e `.min.js`, manifesto de minificação, `PaginasData.json` (adicionar e editar, pt-br e en), `VariaveisData.json` e allowlist do Demo. CSS pré-compilado das páginas sem mudança. Nenhum registro removido (DEC-136). Sem commit nem publicação; homologação humana pendente.

## Publicação no dev1 (22/12/2026)

Publicado só em `dev1-conn2flow.local`, às 19:37–19:38, sem reversão; os demais Labs seguem na Onda 2. Provado no dev1. Homologação humana pendente. Consolidado: BATCH-419, na árvore de governança.
