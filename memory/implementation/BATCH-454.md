---
id: "BATCH-454"
req: "REQ-444"
title: "Auditoria das ações administrativas: primeiro fatiamento"
status: "implemented-pending-homologation"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "triade"
autonomy: "autonomo_monitorado"
summary_short: "Tabela auditoria_eventos, pontes nas auditorias atuais, cinco eventos novos e tela somente leitura admin-auditoria."
---

# BATCH-454: auditoria das ações administrativas

[REQ-444](../human-requests/req-444.md). Base do inventário e do plano: `97bbc4c9a`. Decisão: [DEC-141](../decisions/DEC-141-registro-consolidado-de-auditoria-administrativa.md) (proposta). Lacunas `L1` a `L13`: [inventário](../reports/REPORT-2026-12-27-req-444-inventario-auditoria.md).

**Passo 0**: a poda da memória de execução (`04`) é o commit `a4eac0149`.

## 1. Entrega

Uma tabela, uma biblioteca, pontes nas funções de auditoria atuais, cinco eventos novos e uma tela que só consulta. Fecha L1 a L8, e L9 apenas na tabela nova. Sem exportação, expurgo ou importação dos logs antigos.

## 2. Plano

| Bloco | Conteúdo |
| --- | --- |
| Dados | Migration `20261227120000_create_auditoria_eventos_table.php`; índices `(instalacao_id, instante)` e `(instalacao_id, classe, instante)`; sem remoção no `down` |
| Biblioteca | `gestor/bibliotecas/auditoria.php`: gravação, mapa de ações, redação por lista permitida e leitura filtrada pela instalação |
| Pontes | `autoridade_auditar()`, `ambiente_segredos_auditar()`, `cadastro_convite_auditar()` e a auditoria do cadastro público |
| Eventos novos | `sessao-encerrada` / `sessoes-encerradas`, `pat-criado`, `pat-revogado` e `ambiente-alterado` (só nomes das chaves) |
| Módulo | `gestor/modulos/admin-auditoria/`, classe `S`, grupo `administracao-sistema`, só para `administradores`, textos pt-br e en |
| Config | `AUDITORIA_RETENCAO_DIAS`, padrão `0` |
| Derivados | `assets:minify` antes de `resources:sync`; Tailwind; `cli/demo-wasm.allowlist`; listas de módulos dos testes e do inventário de UI |

Cuidados de implementação:

- A recuperação do segundo fator pelo servidor gera duas linhas de log; gravar uma.
- `pat-revogado` e `sessao-encerrada` só geram evento quando há linha afetada.
- Ler `banco_last_id()` e `banco_linhas_afetadas()` antes de auditar, porque o `INSERT` os altera.
- Falha ao gravar a auditoria não interrompe a ação principal.
- A entrada no módulo e cada chamada AJAX (`eventos`) conferem permissão; não há ação de escrita.

Ordem: migration, biblioteca e testes de unidade; pontes e eventos novos com integração; módulo, textos, permissão e classe `S`; derivados; regressão completa e revisão independente; deploy único no dev1 com `css:rebuild`.

## 3. Decisões de coordenação a confirmar pelo Master

Tomadas sem o Master nesta onda:

1. Gravação de melhor esforço, depois da ação.
2. Retenção padrão `0`, sem expurgo.
3. IP e navegador não são gravados.
4. Leitura só para o perfil `administradores`.
5. Eventos sem id de instalação ficam ocultos quando o id passa a existir, com aviso da quantidade.
6. Menu do módulo no grupo `administracao-sistema`.

## 4. Critérios de aceite

- [x] Os eventos prioritários (concessões, fatores/2FA, sessões, PAT e configuração) entram em `auditoria_eventos` com autor, instalação, canal, recurso, horário, resultado e diferença redigida. Provado por teste automatizado. No dev1, só a classe `sessoes`, e o `sessao-encerrada` sai sem `recurso_id` ([BL-196](../backlog/sistema/BL-196-sistema.md)); as demais classes ficam para a homologação.
- [x] Autor desconhecido ou servidor fica sem id de conta, nunca a conta 1; `publicacao-incerta` é `incerto`. Teste automatizado.
- [x] Campo não declarado é descartado e ação desconhecida não grava. Teste automatizado.
- [x] Valores-isca de PAT, prefixo, TOTP, `pubID`, hash, lacre, senha, e-mail, nome, IP e valor do `.env` não aparecem na tabela, no AJAX nem no HTML. Teste automatizado. No dev1, a única linha gravada não traz PAT, e-mail, nome, IP nem user-agent.
- [x] Uma instalação não lê eventos de outra, mesmo com `instalacao_id` na requisição; conexão distribuída não grava nem lê. Só em teste automatizado; não provado em ambiente real.
- [x] Sem permissão, página e AJAX são negados; a tela não tem ação de escrita. Teste automatizado e, no dev1, conta do perfil `consumidores` e visitante sem login.
- [x] Perfil administrativo personalizado sem o módulo novo: `autoridade_cobre_em_uso()` medida antes e depois da semente. Teste automatizado.
- [x] Prazo de retenção só informa a contagem; nada é apagado. Teste automatizado.
- [x] Core neutro, flags de aparência desligadas e versões de JS/CSS alterados incrementadas. O único JS novo é o do módulo `admin-auditoria` 1.0.0; nenhuma flag de aparência mudou no commit.

## 5. Alvo de validação

| Alvo | O que conferir |
| --- | --- |
| PHPUnit | Redação, mapa de ações, RBAC, paridade de textos e suíte completa |
| MariaDB | Isolamento, um evento por classe, falha de gravação e suíte completa |
| Vitest | Escape, filtros, paginação, lista vazia, erro, sessão expirada e suíte completa |
| Tela no dev1 | 1280 e 390 px, pt-br e en |

## 6. Fora do lote

Em ordem de prioridade: [BL-186](../backlog/sistema/BL-186-sistema.md) (exportação redigida), [BL-187](../backlog/sistema/BL-187-sistema.md) (permissões e equipe), [BL-188](../backlog/sistema/BL-188-sistema.md) (expurgo e retenção), [BL-189](../backlog/sistema/BL-189-sistema.md) (falhas de entrada e saídas de sessão), [BL-190](../backlog/sistema/BL-190-sistema.md) (cron, Comunicação e variáveis), [BL-191](../backlog/sistema/BL-191-sistema.md) (lacre e transação), [BL-192](../backlog/sistema/BL-192-sistema.md) (`historico`) e [BL-193](../backlog/sistema/BL-193-sistema.md) (capa do módulo). Achado à parte: [BL-194](../backlog/sistema/BL-194-sistema.md).

Sobras da revisão independente: [BL-195](../backlog/sistema/BL-195-sistema.md) (senha e reativação de conta do nativo reduzido), [BL-196](../backlog/sistema/BL-196-sistema.md) (contagem no `vinculo-revogado` e evento sob trava) e [BL-197](../backlog/sistema/BL-197-sistema.md) (teste intermitente e teste da Meta). Sem posição na ordem das oito acima; sugestão: tratar o BL-195 primeiro, por ser de segurança.

## Evidências

### Entrega implementada

- Tabela `auditoria_eventos`, com chave primária `int` (a identidade `bigint` do Phinx quebra no SQLite).
- Biblioteca `gestor/bibliotecas/auditoria.php`, com redação por lista permitida na gravação.
- Pontos de gravação de concessões, fatores/2FA, sessões, PAT e configuração, de melhor esforço, depois da ação.
- Módulo `admin-auditoria` 1.0.0, somente leitura: único POST `eventos`, filtro pela instalação atual, eventos sem id de instalação ocultos com aviso.
- `AUDITORIA_RETENCAO_DIAS=0`; nenhum `DELETE` ou `UPDATE` na tabela.
- Evento de sessão só quando ao menos uma sessão foi encerrada; `pat-revogado` lê o status anterior.
- Os testes de isca acharam um vazamento real durante a implementação (segredo TOTP em base32 aceito nos campos `codigo` e `chave`), corrigido.

### Defeito de integração achado pela regressão do Site

A ponte em `autoridade-administrativa.php` carregava `auditoria.php` com `require` rígido e derrubava `ContasAssinaturaReq279Test` do `conn2flow-site` (8 métodos, SQLite e MariaDB), cuja montagem copia uma lista fixa de bibliotecas.

**Correção C (carga tolerante), feita no Core**: as oito pontes só incluem `auditoria.php` se o arquivo existir (`autoridade-administrativa.php:1925`, `ambiente-segredos.php:205`, `cadastro-convite.php:353`, `usuario.php:1403` e `:1535`, `perfil-usuario.php:6043`, `admin-environment.php:658` e `:692`). As duas inclusões rígidas dentro de `auditoria.php` também ficaram tolerantes. O teste `tests/Integration/AuditoriaReq444PontesTest.php`, com `tests/Fixtures/AuditoriaPontes.php`, falhava em 14 de 14 antes e passa agora. O `ContasAssinaturaReq279Test` do Site voltou a passar sem ser editado: SQLite 9 passam e 9 pulados; MariaDB 18 de 18.

**Ressalva**: a correção é posterior à reverificação do revisor. Foi provada por teste e pela regressão completa, mas não passou por segunda revisão.

### Teste intermitente

`CadastroConviteEscritorRealReq385Test::testPaginaDoConviteTemCabecalhosProtegidosENaoTrazOSegredo` falhou uma vez na cópia do revisor, sem mensagem guardada; depois passou 15 de 15 vezes. Causa desconhecida ([BL-197](../backlog/sistema/BL-197-sistema.md)).

### Achado operacional

Ao entrar com uma conta de teste no dev1, `dashboard_remover_pagina_instalacao_sucesso()` apagou as páginas 1277 e 1278 (`instalacao-sucesso`, pt-br e en). Registrado no [BL-194](../backlog/sistema/BL-194-sistema.md).

### Divergências do plano

- O plano dava o módulo só ao perfil `administradores`; a revisão exigiu também uma regra de quem pode concedê-lo, separada da comparação de privilégios (DEC-141, item 7).
- As pontes não gravam recusas anônimas (DEC-141, item 9).
- A carga da biblioteca nas pontes passou de `require` rígido para tolerante (correção C, concluída e não revisada).
- O backlog ganhou BL-195 a BL-197, além de BL-186 a BL-194.

### Fechamento

| Item | Resultado |
| --- | --- |
| PHPUnit, MariaDB e Vitest (números finais) | PHPUnit 4748: 4560 passam, 188 pulados, 0 falhas. MariaDB 351 de 351, mais `CronProcessosReq442Test` 21 de 21 em servidor privado. Vitest 2136 de 2138, 2 pulados |
| Hashes de commit e push | `a4eac0149` (Passo 0) e `145f51297` (`feat(req-444)`, 45 arquivos de código, testes e derivados); commit de registros: ver histórico da branch. Push: _pendente no momento do recibo_ |
| Deploy no dev1 com `css:rebuild` | Feito em 27/12/2026, 13h55 às 13h59, somente no dev1 (detalhe abaixo) |
| Homologação humana | Pendente ([VALIDATION-CHECKLIST](../validation/VALIDATION-CHECKLIST.md), seção BATCH-454) |

### Regressão final

Clone LF no Lab, estado idêntico ao commit. Linha de base do BATCH-452: PHPUnit 4686 (4511 passam, 175 pulados), MariaDB 346 de 346 e Vitest 2126 de 2128.

Não rodados:

- E2E completa. Só o caso `admin-auditoria` da galeria (1 de 1, dados fictícios, 1440 e 393 px).
- 7 testes de wrappers `.bat`/Git Bash (`PluginReleaseReq434Test`, `ReleaseManualModeReq423Test`), que não executam nos jobs do Lab.

### Deploy no dev1

- Publicado somente no Lab dev1 (`https://dev1-conn2flow.local/`), junto com o Site `c18624cce`, por `manager:update-all --target=conn2flow-dev1-local` a partir de `git archive` do commit (as sobras alheias da árvore não foram publicadas), seguido do `project:deploy` do Site e de `css:rebuild` (Tailwind 4.3.3).
- 5.093 de 5.093 arquivos do dev1 iguais ao commit.
- Migration `20261227120000` aplicada e tabela `auditoria_eventos` criada; módulo `admin-auditoria` 1.0.0 vinculado só a `administradores`.
- 34 choques pendentes, os mesmos de antes; nenhuma retirada.
- Efeito normal do pipeline: todas as sessões foram zeradas (`gestor_sessao_del_all()`).
- Sem merge na `main`, tag, release ou produção.

Backup anterior em `/root/req303-dev1/pre-20261227-135342-deploy/`, com restauração provada:

- banco: SHA-256 `eb93274ff57025f86b493b0369a03f0e1d6ace76976d5aefe3904b3e355562a4`;
- arquivos: SHA-256 `8bcd17bece57c43d3cb939ba0544736afcf7c9d7d6b7e446847b099da7834cc1`.

### Prova no dev1 depois do deploy

Conta de teste do perfil `consumidores`, sem administrador.

| Entrada | Observado |
| --- | --- |
| GET de `admin-auditoria/` com a conta de teste | Leva ao `/dashboard/`, sem mensagem |
| POST `eventos` com a conta de teste | 401 |
| GET sem login | Leva a `/signin` |
| POST sem login | 401 `AUTH_REQUIRED` |
| Encerrar uma sessão pela tela de perfil | Única linha da tabela: `sessoes`, `sessao-encerrada`, `ok`, `web`, `conta` do usuário de teste, instalação preenchida, `diferenca {"total":"1"}` |

Nenhum dado vazou. Não foi confirmado se o POST levou o token CSRF, então o 401 não isola qual barreira recusou. A linha gravada não traz PAT, e-mail, nome, IP nem user-agent.

**Achado**: o evento sai sem `recurso_id`, então não dá para saber qual sessão foi encerrada ([BL-196](../backlog/sistema/BL-196-sistema.md)).

Não provado no Lab:

- auditoria de PAT (a tela de perfil não oferece a aba ao perfil `consumidores`), 2FA, concessões e configuração;
- a tela de consulta aberta por um administrador com dados reais;
- isolamento entre instalações em ambiente real (só em teste automatizado).

## Revisão independente

Revisor em Opus, persona `c2f-persona-reviewer`, em duas passadas.

### 1ª passada: aprovado com ressalvas, sem crítico nem alto

| Achado | Severidade | Descrição | Destino |
| --- | --- | --- | --- |
| M1 | Médio | Com o perfil `administradores` reduzido e sem contas, um delegado só com `usuarios` e `usuarios-perfis` recebia a auditoria implícita e conseguia concedê-la ao próprio perfil | Corrigido: comparar separado de conceder; fechado também o caminho de mover a própria conta para o nativo reduzido (itens do Core em uso) |
| M2 | Médio | Visitante anônimo enchia a tabela (30 POSTs em `signup-invite/` sem CSRF, 30 linhas) | Corrigido: recusa anônima de convite e entrada com chave de acesso sem desafio válido não viram linha; continuam no log em disco |
| M3 | Médio | Proteções `cobre_core` e continuidade sem teste | Corrigido com dois testes, provados por mutação |
| B1 | Baixo | Iscas fora do formato real do PAT | Corrigido; o formato `slug` recusa `c2f_pat_` e valores que comecem com 32 hexadecimais |
| B2 | Baixo | Troca do aplicativo OAuth sem o nome da chave | Corrigido; o teste cobre Google, e a Meta usa o mesmo código, sem teste próprio ([BL-197](../backlog/sistema/BL-197-sistema.md)) |
| B3 | Baixo | Com a auditoria retirada do nativo e dada a outro perfil, o nativo recebe `TERCEIRO_PRIVILEGIADO` ou `CONCESSAO_ACIMA` sobre essa conta: impede um perfil "só auditor", e não dá para negar a auditoria a quem tem todo o resto | Decisão do Master ([DEC-141](../decisions/DEC-141-registro-consolidado-de-auditoria-administrativa.md)) |
| B4 | Baixo | Evento enfileirado sob trava é gravado no fim da requisição mesmo após `ROLLBACK`; sem chamador atual | Documentado em comentário no código; [BL-196](../backlog/sistema/BL-196-sistema.md) |
| B5 | Baixo | `vinculo-revogado` não diz quantas chaves e sessões caíram | Backlog: [BL-196](../backlog/sistema/BL-196-sistema.md) |

### 2ª passada (reverificação): aprovado com ressalvas

M1, M2, M3, B1 e B2 fechados; 8 mutações, todas detectadas. Achados novos, baixos:

| Achado | Descrição | Destino |
| --- | --- | --- |
| N1 | DEC-141 defasada: faltavam a regra de quem concede o módulo e a recusa anônima fora da tabela; a última consequência ainda pedia teste antes do deploy | DEC-141 atualizada |
| N2 | Custo de fechar o M1: se um terceiro perfil em uso tem um item do Core que o nativo não tem (testado com `admin-cron`), o administrador personalizado que cobre o nativo não consegue mais mover contas para ele (`OK` antes, `CONCESSAO_ACIMA` agora) | Falha para o lado seguro; registrado na DEC-141 |

Risco baixo que permanece, anterior ao lote no essencial: um delegado que cobre o nativo reduzido pode trocar a senha (ou reativar) uma conta desse nativo; o novo é que essa conta agora lê a auditoria. Correção sugerida no [BL-195](../backlog/sistema/BL-195-sistema.md).

Observação: por SQL direto, passar a permissão do nativo para o perfil do delegado deu `OK`, mas a tela exige identificador livre e não foi achado uso real.

## Recibo

- **Status**: `implemented-pending-homologation`.
- **Entrega**: `145f51297` na branch `feat/req-437-integracao-sistema-temas`, após a poda `a4eac0149`; publicada só no dev1.
- **Validação**: regressão completa sem falhas; revisão independente aprovada com ressalvas, sem segunda revisão da correção C.
- **Pendências**: push; homologação humana; confirmação da DEC-141 e das decisões da seção 3 pelo Master; backlog BL-186 a BL-197.
