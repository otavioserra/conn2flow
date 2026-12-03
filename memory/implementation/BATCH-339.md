---
id: "BATCH-339"
title: "Driver SQLite e semente do Modo Demonstrativo"
status: "implemented-pending-review"
date: "2026-12-03"
author: "executor"
target_repo: "conn2flow"
summary_short: "Entrega o driver PDO SQLite, os polyfills SQL e a semente determinística com Administrador Demo."
summary_medium: "Executa as migrations Phinx no SQLite, carrega os recursos oficiais e valida página pública, menu administrativo e widgets pelo boot do Gestor."
---

# BATCH-339 — REQ-330

Projeto `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-330-sqlite-driver-e-demo-seed` sobre `4f6e2d98`. Categoria A, topologia `dupla`, autonomia `autonomo_monitorado`. [Requisição](../human-requests/req-330.md)

- [x] Preparar a branch sobre a ponta sincronizada da `main`.
- [x] Implementar o driver PDO, o cursor, a introspecção e os polyfills.
- [x] Compilar a seed em PT-BR e EN e provisionar o Administrador Demo.
- [x] Validar o CRUD, os polyfills, as migrations, os recursos e o boot do Core.
- [x] Executar PHPUnit e Vitest e registrar as evidências.
- [ ] Revisão técnica pelo Macro-Arquiteto e homologação humana.

## Implementação

- `DB_CONNECTION=sqlite` usa `DB_DATABASE` como caminho do arquivo ou `:memory:`. O driver usa o cursor do banco distribuído, WAL para arquivos, `busy_timeout=5000` e chaves estrangeiras desativadas. O padrão `mysqli` preserva a conexão e as instruções existentes.
- `NOW()` e `CURDATE()` leem o relógio do runtime. `JSON_VALID()` e `JSON_MERGE_PATCH()` tratam escalares, objetos, arrays e `NULL` SQL. O merge preserva os dígitos dos números JSON, inclusive além da precisão de ponto flutuante.
- A auditoria de `mysqli_*` nos três arquivos indicados encontrou chamadas executáveis em `atualizacoes-choques.php` e `ia-provedores.php`. Choques usa o contador de `banco.php`. A integração de IA mantém a conexão SQLite disponível durante o pedido, inclusive para bancos em memória. O executor de `modulo-distribuido.php` já recebe PDO e as referências a `mysqli_result` naquele arquivo descrevem o cursor.
- `php cli/c2f.php demo:build-sqlite` carrega o schema pelo Phinx e importa os registros pelo leitor oficial de `db/data`. A preparação de dados, incluindo os tipos de página e os aliases de idioma, é compartilhada com o importador atual. O adaptador SQLite preserva o default de inserção `CURRENT_TIMESTAMP` para colunas cujo DDL MySQL também prevê atualização automática por `ON UPDATE`. Essa atualização implícita é uma diferença de dialeto no SQLite.
- O Administrador vem de `UsuariosData.json`, associado ao perfil `administradores` do idioma escolhido. O compositor vincula o índice de páginas e um formulário já fornecidos pelos recursos do Core ao Dashboard. A seed contém a identidade de entrada em `demo_seed` e guarda a senha do Admin como `NULL`. A emissão de sessão usa o mecanismo do Gestor quando `DEMO_MODE` é `ephemeral` ou `wasm` e o banco SQLite contém a identidade Demo ativa. A seed sai sem chaves de autenticação, sessões ou tokens.

## Evidências

| Critério | Resultado |
| --- | --- |
| CA-1 | `BancoSqliteTest` exercita seleção, cursores, inserção, atualização simples e acumulada, exclusão, upsert, escape, linhas afetadas, último ID e introspecção em tabela vazia. `ChoquesLoteReq286Test` usa o driver real. |
| CA-2 | Casos da RFC 7396 e testes de aspas simples, Unicode, `NULL` SQL, chaves nulas, números grandes e chaves escapadas. |
| CA-3 | 114 migrations Phinx e 5.277 registros de 20 arquivos de dados do Core. `PRAGMA integrity_check` retornou `ok`. Duas builds PT-BR produziram bytes e manifestos idênticos. A build EN resolveu o perfil e os widgets no idioma selecionado. |
| CA-4 | `DemoSqliteSeedTest` carregou `config.php` e `gestor.php` diretamente da seed com WAL. A página pública, o link administrativo de Páginas e os dois widgets renderizaram sem conexão MySQL. O teste confirmou a recusa da emissão de sessão sem `DEMO_MODE`. |
| CA-5 | PHPUnit 11.5 em Linux com PHP 8.5.12 executou 2.269 testes e 26.411 asserções, com zero falhas, erros, warnings ou skips. O runner registrou quatro depreciações de PHP e quatro do PHPUnit. O caminho `mysqli` foi exercitado com MariaDB 11.8.8 descartável, restrito a socket Unix. Vitest registrou 775/775 em 73 arquivos. |

Saída local em `gestor/temp/demo/seed.sqlite` e `gestor/temp/demo/seed.manifest.json`. Core 3.1.1. Arquivo de 14.041.088 bytes, equivalente a 1.809.114 bytes gzip no PHP local. SHA-256 `e1cde105768464f0fbece048da5d728239f3eabf0b0e6a8e861d8cee27e93bec`. O timestamp do manifesto vem dos metadados oficiais dos recursos para manter builds reproduzíveis.

## Recibo para o Macro-Arquiteto

`conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, REQ-330 / BATCH-339, `dupla`, `autonomo_monitorado`. Revisar a branch e conferir o contrato de entrada na seed antes da REQ-331. A integração nos lançadores efêmero e WASM pertence às etapas seguintes. O Hub de despacho não estava disponível nesta sessão. [Checklist técnico](../validation/VALIDATION-CHECKLIST.md)

## Relatório para o AI Workspace — REQ-081

- **Atritos.** O adaptador Phinx rejeitou a sintaxe de default e o `SHOW COLUMNS` de duas migrations. A primeira prova de boot mostrou que o importador normaliza os tipos de página e que a limpeza de sessões usa `TIMESTAMPADD`. O Windows exigiu o `openssl.cnf` do PHP para o teste de sessão.
- **Skills e evidências.** As skills de banco, testes, recursos, CLI, Windows e validação cobrem a separação dos ambientes. A execução isolada com PHP 8.5 em Linux confirmou também a necessidade de `Pdo\Sqlite::createFunction()` nessa versão. O caminho legado foi exercitado pelo pipeline Phinx e pela suíte de integração MariaDB.
- **Melhoria proposta.** Registrar no guia de banco e no de testes as adaptações de Phinx SQLite, o tratamento da API PDO no PHP 8.5 e o uso do artefato compilado para o teste de fumaça. A memória de execução chegou a 222 linhas, acima do alerta e abaixo do limite obrigatório de poda.
