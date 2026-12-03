---
id: "BATCH-340"
title: "Modo Demo efêmero, IndexedDB e barra Demo"
status: "implemented-pending-review"
date: "2026-12-03"
author: "executor"
target_repo: "conn2flow"
summary_short: "SQLite descartável por visitante, recuperação pelo IndexedDB e barra Demo PT-BR e EN."
summary_medium: "A sessão entra no Dashboard como Administrador Demo. O navegador salva o snapshot assinado, restaura edições e permite reset e exportação."
---

# BATCH-340 — REQ-331

Projeto público `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-331-demo-efemero-indexeddb-e-toolbar` filha de `003869ea` (REQ-330). Topologia `dupla`, autonomia `autonomo_monitorado`. A interface, os assets e os recursos exigiram a compilação da Categoria C. [Requisição](../human-requests/req-331.md)

- [x] Conferir a REQ-331, a DEC-138, o estado Git e a dependência SQLite.
- [x] Implementar bootstrap, auto-login, isolamento de arquivos e coleta de sessões expiradas.
- [x] Proteger a configuração do host, restringir uploads e simular SMTP.
- [x] Exportar, restaurar e resetar a sessão com integração IndexedDB.
- [x] Integrar a barra Demo bilíngue, ações extensíveis e compensação compartilhada com a Editbar.
- [x] Compilar recursos, minificar os scripts e verificar os fluxos no Chromium.
- [x] Executar PHPUnit e Vitest e registrar os resultados.
- [ ] Revisão técnica e homologação humana.

## Implementação

- O modo `DEMO_MODE=ephemeral` usa um cookie HttpOnly por navegador, clona a seed em um diretório privado e emite a sessão do Administrador Demo pelo mecanismo normal do Gestor. Cada sessão tem SQLite, uploads e logs próprios. A coleta remove as sessões que ultrapassam o tempo de inatividade.
- Os endpoints `/_api/demo/{export-snapshot,restore-snapshot,reset}` usam POST, CSRF e a geração da sessão. O export gera gzip assinado e remove tokens e sessões da cópia. Os limites são 64 MiB para SQLite e 16 MiB para gzip. O download `.c2fdemo` contém o snapshot assinado da instância.
- A restauração valida assinatura, cabeçalho, integridade, histórico Phinx e schema. Migra uma cópia descartável e reaplica os recursos da seed compilados a partir dos `*Data.json`. A origem registrada na seed protege registros criados pelo visitante, inclusive se o Core acrescentar um recurso com a mesma chave. Registros com `user_modified = 1` são preservados na íntegra. O SQLite ativo só é trocado após a validação da cópia.
- A barra busca seus componentes e textos pelo Sistema de Recursos e compartilha a compensação CSS da Editbar. `demo.toolbar.actions` recebe uma lista de descritores `url` e `label`. `DEMO_ACTION_URL` configura o primeiro link opcional do filtro.
- Os uploads aceitos ficam em armazenamento temporário por sessão. O IndexedDB retém o banco. A caixa de saída simulada e o registro de origem são estado operacional gravado no SQLite durante build ou execução.

## Evidências

| Critério | Resultado |
| --- | --- |
| CA-1 | Chromium partiu de um contexto limpo, recebeu cookie HttpOnly, redirecionou para `/dashboard/` e abriu o painel autenticado sobre o SQLite da sessão. |
| CA-2 | O POST real da Editbar salvou uma alteração e a exportação automática a gravou no IndexedDB. Um segundo contexto abriu outra base sem a edição. Após a remoção do SQLite do primeiro contexto, a restauração retornou HTTP 204 e a edição reapareceu. A suíte também exercitou uma migration pendente, preservação de edição com `user_modified = 1` e colisão com chave criada pelo visitante. |
| CA-3 | Chromium verificou painel, site, alternância PT-BR e EN, viewport de 390 px, logo, download `.c2fdemo` e reset HTTP 204. No desktop, a barra Demo mediu 44 px e a Editbar começou em 44 px, com compensação total de 74 px aplicada aos elementos fixos e sticky. Vitest verificou a remoção da barra e de seus atributos na extração de HTML. |
| CA-4 | O upload de um arquivo inerte com extensão `.php`, a edição de ambiente e a exportação sem CSRF receberam HTTP 403 no Chromium. PHPUnit verificou bloqueio de executáveis e ZIP, preservação do `.env`, SMTP simulado e coleta de arquivos expirados. |
| CA-5 | `resources:sync` compilou 5.148 recursos. `css:rebuild` regenerou as duas variantes da Editbar em um SQLite descartável, sem erros. `assets:minify --verificar` encontrou zero derivados desatualizados. A publicação explícita para o DocumentRoot de teste entregou 460 assets com zero falhas. PHPUnit executou 2.274 testes e 26.449 asserções sem falhas, erros, warnings ou skips, com quatro depreciações de PHP e quatro do PHPUnit. Vitest aprovou 775/775 em 73 arquivos. |

Capturas locais em `gestor/temp/req331-validation/`, com os nomes `dashboard-1366.png`, `site-1366.png` e `dashboard-390-en.png`. As provas de navegador usaram a seed compilada e o Gestor pelo servidor HTTP local. [Checklist](../validation/VALIDATION-CHECKLIST.md)

O PHPUnit rodou em Linux com os arquivos do stage extraídos em LF, MariaDB descartável com socket Unix e o repositório Site adjacente em leitura para as duas verificações cruzadas.

## Relatório para o AI Workspace — REQ-081

- **Atritos.** O teste real detectou que a serialização MySQL de sessão invalidava o CSRF no SQLite. Também revelou a diferença entre a chave `modulo` declarada nos metadados de templates e a chave presente no schema SQLite. A rotina de coleta precisou tolerar a enumeração de arquivos auxiliares removidos durante a mesma iteração no Windows.
- **Solução validada.** O escape passou pelo driver do banco. A restauração passou a usar as colunas reais do schema e o registro de origem da seed. O CSS derivado foi regenerado contra um SQLite isolado por meio de `css:rebuild --gestor=gestor --env=<arquivo>`.
- **Ajustes para as skills.** Registrar na skill de banco que valores JSON persistidos por APIs legadas precisam do escape do driver. Acrescentar à de validação o uso de uma árvore LF quando testes PHP comparam trechos literais de fontes num checkout Windows.
