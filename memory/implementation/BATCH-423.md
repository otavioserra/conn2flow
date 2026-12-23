---
id: "BATCH-423"
req: "REQ-413"
title: "Autoridade no catálogo, nos textos e nos pacotes de plugin"
status: "implemented-pending-homologation"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-423 — REQ-413: catálogo, textos e pacotes

Executor D da Onda 3. Modelo: Opus 5.6. Sem commit, deploy ou publicação. Não encerra a REQ-381. Homologação humana pendente.

## Antes e depois

| Situação | Antes | Depois |
| --- | --- | --- |
| Quem não tem uma operação ou módulo sensível troca o nome exibido, em pt-br ou en | gravava | recusa |
| O mesmo operador troca `plugin` ou `host` de módulo sensível | gravava | recusa |
| O mesmo operador troca o título, que é o rótulo do menu (decisão do coordenador após a revisão) | gravava | recusa, nos dois idiomas |
| Grupo, ordem, ícones e presença no menu | livres | livres |
| Textos de módulo sensível, em Módulos e em Variáveis | gravavam | recusa para quem não tem o módulo |
| Tela de edição | não explicava | mostra a razão e os perfis que usam o item |
| Pacote de plugin pela web muda item sensível, conta, perfil, permissão ou traz migração | gravava | recusa antes de mover arquivos, com a lista de itens |
| Dados do pacote falham no meio | ficava parte gravada e o plugin aparecia instalado | dados desfeitos, situação `erro`, repetir refaz |
| Duas instalações do mesmo plugin ao mesmo tempo | misturavam | a segunda é recusada |
| Scripts de `controladores/plugins` abertos pela web | o de banco executava | 403, ou resposta vazia no outro |
| Plugin que traz perfil padrão próprio (REQ-410, a pedido do coordenador) | dois padrões no idioma, ou o da instalação trocado | mantém o da instalação; só define onde o idioma ainda não tem perfil, e só um |

Após a revisão R3 (achados A, B, D, E e baixos):

| Situação | Antes | Depois |
| --- | --- | --- |
| Reinstalar a v1 depois que a v2 falhou nos dados | "checksum inalterado": arquivos da v2, situação `ok` | refaz arquivos e dados |
| Pacote recusado (23) ou plugin ocupado (25), pela tela | plugin marcado com `erro` | situação anterior preservada |
| Pacote pela web tiraria do cadastro o perfil padrão hoje aceito | gravava | recusa, `PACOTE_PADRAO` |
| Incluir na lista de publicação o padrão aceito em uso | gravava e o cadastro parava | recusa, `PADRAO_PUBLICA` |
| Falha no meio da gravação de vários textos | parte gravada e retorno de sucesso | tudo desfeito e recusa |
| JSON inválido no pacote | mensagem de falha geral | mensagem própria |
| Outra mudança de autoridade durante a gravação do pacote | podia ocorrer | espera; se a trava não vier, o pacote é recusado sem mudar nada |

A trava dura do fim da conferência ao fim da instalação. O MariaDB de produção derruba em 10 s a conexão parada e a trava cairia com ela; achado nesta correção, a sessão passa a ter prazo longo. No SQLite não há trava fora da transação.

A linha de comando continua sem conferência. O contexto vem de `PHP_SAPI`, nunca da requisição.

## Mapa das mutações

| Caminho | Situação |
| --- | --- |
| `modulos`, `modulos-operacoes`: adicionar, editar, situação, excluir | guardados (REQ-405 e esta) |
| `modulos/variaveis/` e `variables/` | guardados |
| `modulos-grupos` | livre: é organização do menu |
| `admin-plugins` → `plugins-installer.php` → script de banco | guardado pela web, livre na linha de comando |
| `plugin_upsert_module()` (sem chamador) | guardado pela web |
| Atualizador do sistema, compilação e publicação de projeto | fora: contexto oficial ou exige publicador |
| `gestor_variaveis_alterar()` (jwt, paypal, páginas) | fora: chaves fixas no código |

## Arquivos

- `gestor/bibliotecas/`: `autoridade-administrativa.php`, `plugins-installer.php`, `plugins-consts.php`.
- `gestor/controladores/plugins/`: `atualizacao-plugin.php`, `atualizacao-plugin-banco-de-dados.php`.
- `gestor/bibliotecas/{banco,configuracao}.php`, após a revisão: a falha de escrita chega a quem chamou.
- `gestor/modulos/`: `modulos`, `modulos-operacoes`, `variables`, `admin-plugins` (`.php` e versão no `.json`); `interface.json` (10 textos por idioma).
- Testes: `CatalogoAutoridadeReq413IntegracaoTest`, `CatalogoAutoridadeReq413BibliotecaTest`, `PluginInstaladorReq413IntegracaoTest`; fixtures `PluginInstaladorReq413.php`, `AutoridadeProcesso.php`, `AutoridadeBancoIsolado.php`.

## Testes

| Prova | Resultado |
| --- | --- |
| Telas por HTTP, SQLite, contra o código anterior | 6 de 7 reprovam; a que passa é a do gestor autorizado |
| As mesmas no código atual (Windows) | 7 passam |
| Instalador completo em MariaDB, linha de comando e web, contra o código anterior | 3 de 4 reprovam; passa a instalação oficial |
| Perfil padrão trazido por plugin, antes da mudança | reprova |
| Biblioteca (SQLite e MariaDB) e instalador no código atual, Linux | 19 passam, 319 asserções, 0 pulados |
| Mutações em cópia: sem transação, sem a guarda do nome, contexto declarado pela requisição | as 3 são detectadas |
| REQ-404 e REQ-405 em processos separados, com os novos, SQLite e MariaDB | 72 passam, 1000 asserções (antes do ajuste do perfil padrão) |
| Vizinhos no Windows: segurança, plugins, sincronizador, variáveis, contas e perfis | nenhuma rodada em paralelo terminou limpa; ver abaixo |

Três rodadas dos vizinhos no Windows (287, 287 e 162 testes) tiveram uma falha cada, sempre em um teste diferente da REQ-405:

1. `testRenomeacaoNoMeioNaoDesviaAEscritaDoPerfil` (SQLite): causa não provada; havia carga paralela. Passou isolado 3 vezes, na rodada seguinte e no Linux.
2. `testPerfilNaoPassaDaAutoridadeDoOperador`: a REQ-410 mudou a mensagem e o teste durante a rodada. Passou isolado depois.
3. `testPerfilRenomeadoAntesDaAtualizacaoContinuaAdministrando`: faltou memória no Windows. Passou isolado.

Os pulados nessas rodadas (33, 33 e 8) não foram conferidos um a um; incluem os casos de MariaDB, que rodaram no Linux.

Depois das correções da revisão, tudo no Linux, PHP 8.5, SQLite e MariaDB descartável:

| Prova | Resultado |
| --- | --- |
| Testes das correções contra o código revisado | 15 reprovam: 14 na primeira rodada e o da gravação demorada |
| REQ-413 | 26 testes, 411 asserções, 0 falhas, 0 pulados |
| REQ-404 | 28 testes, 419 asserções, 0 falhas, 0 pulados |
| REQ-405 | 53 testes, 808 asserções, 0 falhas, 0 pulados |
| REQ-410 | 30 testes, 270 asserções, 0 falhas, 0 pulados |
| REQ-374, 385 e 406 | 123 testes, 6042 asserções, 0 falhas, 0 pulados |
| Demais vizinhos | 732 testes, 6105 asserções, 0 falhas, 1 pulado: há `.env` nesta árvore |
| Mutação que o R3 não detectou: troca do padrão sem a trava interna | detectada, SQLite e MariaDB |

Na primeira rodada houve 4 falhas. Três na REQ-404: o executor B alterou a tela do Ambiente e o teste dela durante a rodada; repetida, passou. Uma na REQ-405: o teste ainda provava que o título era livre, e foi ajustado à decisão nova.

`testRenomeacaoNoMeioNaoDesviaAEscritaDoPerfil` era instável por usar tempo fixo (provado pelo R3). Passou a esperar sinais entre os processos; repetido 3 vezes, passou em todas.

Não executado: suíte completa, Lab, painel autenticado no navegador, leitor de tela, instalação a partir do GitHub. A suíte completa rodou depois (ver "Regressão integrada").

## Limites

- O código PHP do pacote não é examinado: quem instala plugin pela web executa código no servidor.
- Falha depois de mover os arquivos desfaz os dados, não os arquivos nem as migrações do pacote. O backup da versão anterior continua lá.
- Pacote instalado por quem tem tudo não passa pela conferência de último administrador.
- O pacote só é comparado com o padrão que hoje é aceito; o que já estava recusado não bloqueia.
- Pela linha de comando, uma sincronização com mais de 10 s ainda pode perder a conexão que grava a situação final. É anterior a este lote.
- `plugin_move_to_final` pode não copiar arquivos da raiz do pacote. É anterior a este lote (R3) e ficou como estava.
- Página de pacote marcada como sem permissão não é avaliada.

## Pendências

- Homologação humana.
- `atualizacao-plugin-banco-de-dados.php` difere do trecho da BATCH-420: retira a coluna `padrao` da linha em vez de copiar o valor atual. Cobre também linha com chave numérica, idioma em outra caixa e dois padrões num idioma novo.
- Derivados: gerados no fechamento (ver abaixo).

## Revisão independente

R3 (Opus 5.6). Primeiro veredito: aprovado com ressalvas (A: reinstalar a v1 depois de uma v2 falha dizia inalterado; B: a tela marcava `erro` numa recusa; A e B antes do fechamento; E, integridade: pacote concedia ao perfil padrão). Nenhuma brecha de elevação. O executor D corrigiu. Veredito final: **aprovado** para o dev1.

Três achados baixos que ficaram: (1) pela linha de comando, `--dry-run`, `--no-resources` e `--only-migrations` gravam o checksum sem aplicar os dados; (2) `atualizacao-plugin.php` lê a situação anterior antes da trava e uma execução recusada pode pôr `atualizando` sobre `ok`; (3) pacote de operador com todas as permissões pode definir o dono do perfil padrão.

## Regressão integrada

Operador T (Claude Sonnet 5.6), 22/12, sobre a composição `main` (26ba1b11e) + Sistema, sem Temas, em Linux (PHP 8.5.12): PHPUnit 3445 testes, 3386 passam, 59 pulados, 0 falhas; MariaDB 68/68 e mais 9/9 do instalador de plugin (REQ-413); Vitest 1500/1500; E2E em Chromium, depois do ajuste das especificações, `req378-segredos` 9/9 e `req385-convite` 7/7. Dos pulados, 54 pedem MariaDB e passaram nas rodadas próprias, exceto 3 de `PublisherIndexWidget` (pedem o banco `conn2flow_test`); os outros 5 são antigos. Os números são do conjunto, não só deste lote.

## Derivados gerados

`VariaveisData.json` e allowlist do Demo. `ModulosData.json` e `schema-metadata.json` regenerados sem mudança de conteúdo. Nenhum registro removido (DEC-136). Sem commit nem publicação; homologação humana pendente.

## Publicação no dev1 (22/12/2026)

Publicado só em `dev1-conn2flow.local`, às 19:37–19:38, sem reversão; os demais Labs seguem na Onda 2. Provado no dev1. Homologação humana pendente. Consolidado: BATCH-419, na árvore de governança.
