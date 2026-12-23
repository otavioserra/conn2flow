---
id: "BATCH-407"
req: "REQ-397"
title: "Identidade das telas, bloqueio de rede e reconciliação da cobertura"
status: "homologated-pending-human-check"
date: "2026-12-22"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-396-400-temas-onda-4"
base: "230be6545"
commit: "f74850691"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Verificador de identidade de tela e bloqueio de rede no navegador e no Node, com controles negativos. 113 rotas: 104 com execução real, 5 só em montagem, 4 fora de escopo. Dos 28 estados pendentes, 24 montam localmente e 4 não existem na tela. Dois defeitos achados na Equipe."
---

# BATCH-407: REQ-397 (identidade e cobertura)

Categoria B: testes, medição e leitura. Nada em `gestor/`, sem pipeline. No Lab, só SELECT e a leitura de uma chave do `.env`; nenhuma sessão aberta.

## Verificador e bloqueio

- `tests/E2E/apoio/identidade.js`: compara a URL pedida com a final (idioma, caminho, parâmetros) e a tela com a rota (módulo, opção, idioma, registro), com painel e título visíveis. O esperado sai dos JSON do Core. Clonar não declara o registro: exige uma `marca` visível da origem, como todo parâmetro que não seja o registro. Estado exige componente visível.
- `tests/E2E/apoio/rede.js`: guarda do navegador, com o destino do 302 barrado pelo protocolo do Chromium; regra de nomes do Chromium; e corte das conexões do Node, inclusive as HTTP mantidas abertas e os processos Node filhos.
- `tests/Fixtures/req397/servidor.php`: o PHP real de Equipe, Páginas de Lousa e Plugins em 127.0.0.1, com os 302 reais e dados fictícios.

Controles negativos em rota: 4 redirecionamentos reais e 8 telas erradas em 200 na URL certa (genérica, login, lista, outro registro, outro módulo). Em estado: desvio, genérica, lista, outro registro, outro módulo e componente ausente. Na rede: cada caminho chega ao servidor vigia local sem o bloqueio e nenhum chega com ele.

## Rotas e estados

Lista por rota e motivo em `memory/raw/active/req397/reconciliacao.md`, gerada por `python reconcilia.py` na mesma pasta.

| Rotas | |
| --- | ---: |
| execução real | 104 |
| somente montagem, sem prova no Lab | 5 |
| fora de escopo | 4 |

As 5: `admin-plugins/executar` (já era) e `admin-plugins/editar`, `dashboard-pages/editar`, `dashboard-pages/clonar` e `equipe`, que antes não tinham prova.

| Estados | |
| --- | ---: |
| alcançados no Lab | 778 |
| excluídos | 6 |
| só montagem local | 24 |
| não existem na tela (`equipe`: widgets e menu Opções, do dashboard) | 4 |

## Correções à Onda 3

- Dos 778 estados, 713 têm a URL final conferida; 65 não têm registro dela.
- Só 444 dos 778 conferiram o componente do estado. Em 132 a ação foi feita sem conferir o resultado, em 134 a exigência podia já valer antes da ação, 54 são telas de carregando e 14 só esperaram.
- "`dashboard-pages` usa editor simples, sem abas" é falso: as abas Modelos, Assistente IA e Código existem e abrem.
- "O GET de `admin-plugins/executar` instala o plugin" é falso no código atual: ele só desenha a tela (`admin-plugins.php:409-472`); instalar exige clique e POST. A proibição de abrir por GET continua.
- As coletas de rota não gravaram módulo nem registro. O título confere com a fonte nas 450; o registro exibido não foi provado nas 43 rotas com parâmetro.

## Defeitos achados na Equipe (não corrigidos)

1. O botão de ativar ou desativar membro mostra o texto `#acao#`. `equipe.php:103` troca só a primeira ocorrência, que é o `aria-label` (`equipe.html:80`).
2. A página não tem `data-c2f-area-tema`. O texto de ajuda fica com cor fixa: 4,38:1 no Clássico e 4,15:1 no tema fictício. Num tema escuro a tela inteira tende a ficar clara.

## Lab

Nenhuma conta de teste utilizável sem escrita de credencial. `ADMIN_APPEARANCE_ENABLED` está ligada no Lab.

## Amostra da onda

`memory/raw/active/req397/amostra.md`. `tests/E2E/req397-amostra.spec.js` executa lista, formulário, select, abas, tabela, busca, exclusão e editor e descobre os temas pela pasta. As suítes das REQ-388, 389 e 393 a 395 têm os temas escritos nelas e precisam receber Claro e Escuro. QR não tem montagem. **Hover, foco, desabilitado, erro de validação e zoom não são exercitados por este spec: ficam para as REQ-399 e REQ-400.**

## Testes

| Comando | Resultado |
| --- | --- |
| `npx vitest run tests/Unit/JS/req397-identidade.test.js` | 56 de 56 |
| `npx playwright test tests/E2E/req397-identidade.spec.js tests/E2E/req397-amostra.spec.js --reporter=line --workers=2 --output=<temporária>` | 59 de 59 |
| `req397-identidade`, `-g "lerTela" --repeat-each=50` | 50 de 50 |
| `req397-identidade`, `-g "bloqueio de rede" --repeat-each=50` | 250 de 250, antes da releitura |
| `req397-identidade`, `-g "bloqueio de rede\|execução" --repeat-each=5` | 35 de 35 |
| `req397-identidade`, `-g "estados de"`, repetido | 897 de 900, antes da releitura, ver abaixo |
| `npx vitest run` (completo) | 1.629 de 1.629, em 134 arquivos |

As 3 falhas em 900 vieram do navegador, nenhuma de identidade ou componente: um `ERR_NO_BUFFER_SPACE` (o Windows sem soquetes livres), uma montagem que não ficou pronta e um `Page crashed`. A segunda tem a mesma assinatura de um CSS que não carrega, reproduzida de propósito, mas o pedido perdido não foi registrado; agora o erro o nomeia. O `Page crashed` não se repetiu em 120 execuções do mesmo teste e **ficou sem causa provada**. O revisor mediu depois 0 falhas em 400 com a guarda e 0 em 400 sem ela. Outros agentes usavam a máquina.

No Vitest, uma execução anterior teve 1 falha em `req393-editor-tema.test.js`, que passa isolado (11 de 11, três vezes). Arquivo alheio a este lote; causa não investigada.

A amostra aceita o defeito 2 como conhecido só no Clássico e no tema fictício; num tema novo ele reprova.

## Não provado

As quatro rotas no Lab; a flag do servidor desligada (o teste troca o atributo no navegador); zoom de 200%, hover, foco e desabilitado nestas montagens; QR; o verificador contra o Lab.

## Revisão independente: achados e correções

Aprovado com ressalvas em 22/12/2026. Corrigido:

| Achado | Correção |
| --- | --- |
| O teste "lerTela só lê" era instável: o indicador das abas muda um quadro depois | leitura e observação na mesma tarefa do navegador, com controle de que o medidor acusa |
| Só o parâmetro `id` era conferido: `?log=` de outro arquivo passava | parâmetro que não é o registro exige `marca` ou `tolera` |
| Página cortada por erro fatal ou painel vazio passava | painel e título visíveis obrigatórios; exceção só com `dispensa` |
| POST de leitura com `opcao=excluir` na URL passava | ação na URL barra qualquer método; `ajaxOpcao` da URL também conta |
| 302 para outra porta do mesmo host ou para rota proibida passava | barrado pelo protocolo do Chromium, inclusive em cadeia (na primeira rodada, só em navegação; ver a releitura) |
| Os specs de tela não usavam a regra de nomes do Chromium | `test.use(NAVEGADOR)` nos dois |
| Host liberado por nome barrava `context.request`, que conecta pelo IP | passa só o par nome da lista e IP que saiu da consulta dele |
| `/perfil-usuario/` declara registro sem `id` na URL | caso declarado (`DA_SESSAO`): exige um registro, e um só |
| `editor-codigo-css` e `editor-codigo-css-auto` contados como conferidos | 40 estados movidos: 444 conferidos, 134 com exigência que podia já valer |
| Clique antes de o módulo terminar de iniciar | `abrir()` espera o último `ready` da página |
| `marca` aceitava elemento escondido; faltava teste de registro inesperado | só elemento visível; teste incluído |

### Releitura

Aprovada com ressalvas, com 1 bloqueante. Corrigido:

| Achado | Correção |
| --- | --- |
| Desvio de fetch, XHR e imagem para outra porta do mesmo host ainda chegava: o Chromium não informa `redirectedRequestId` nesses casos | o protocolo examina todo pedido; teste com fetch, XHR e imagem em GET 302 e fetch e XHR em POST 307, para outra porta, rota proibida e ação na URL |
| Parâmetro provado por valor igual ao do registro (`?id=1&versao=1`) | comparação pela chave; cada parâmetro sem prova pede a própria marca (`marcas`) |
| Erro ou aviso do PHP depois do título passava | mensagem do PHP no texto da tela reprova; exceção só com `dispensa: ['erro']` |
| Rota e ação codificadas na URL passavam | caminho e chaves decodificados antes de comparar, também no corpo do POST |
| O teste do host liberado por nome não caía sem a checagem de nome ou de IP | nada é pedido antes do bloqueio; um caso para cada checagem |
| A montagem descrevia uma conta do Lab | texto retirado |

Mutações, cada uma derruba o teste dela: voltar a depender de `redirectedRequestId`, tirar a checagem de nome, tirar a de IP, comparar caminho sem decodificar, comparar chave literal, provar parâmetro por valor, aceitar uma marca para todos e ignorar o erro do PHP. 8 de 8.

Lacunas da guarda, também em `rede.js`: processo que não é Node; `node:dgram`; `worker_threads` sem importar o arquivo; sessão HTTP/2 já aberta antes do bloqueio (reproduzido); e, no navegador, o destino de redirecionamento em página aberta depois da guarda, onde só vale a regra por nome de host. Web Worker e service worker do navegador não foram exercitados.

## Dificuldades

- Os brutos da Onda 3 não são versionados e parte está numa pasta temporária. O extrato necessário está em `dados.json`; `extrai.py` depende dos brutos.
- O primeiro bloqueio do Node deixava passar conexões já abertas; o teste acusou e o corte passou a valer também na escrita.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
