---
id: "BATCH-342"
title: "Exportação e importação seletiva de pacotes .c2fdemo"
status: "implemented-pending-review"
date: "2026-12-05"
author: "executor"
target_repo: "conn2flow"
summary_short: "Pacote portável e gratuito do Demo com dois escopos, importação sanitizada e hooks."
summary_medium: "A barra Demo e o Dashboard exibem contagens e exemplos de cada escopo. O importador valida o pacote e remapeia a autoria para a instalação de destino."
---

# BATCH-342 — REQ-333

Repositório público `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-333-pacote-c2fdemo-exportacao-importacao` criada de `f675ed55`, com as três etapas anteriores da DEC-138. Topologia `dupla` e autonomia `autonomo_monitorado`. [Requisição](../human-requests/req-333.md)

- [x] Conferir Git, briefing, dependências e DEC-138.
- [x] Registrar hashes na semente e implementar o formato, a seleção segura e os hooks.
- [x] Conectar a CLI, a barra Demo e o Dashboard bilíngue.
- [x] Consolidar evidências da execução final de PHPUnit, Vitest e Chromium.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

## Formato e operação

- `.c2fdemo` v1 é JSON UTF-8 compactado em gzip. A raiz tem `manifesto`, `dados` e `midias`. O manifesto declara `formato`, `versao` e `escopo`. Cada tabela leva registros com `origem` (`seed` ou `user`) e `campos`. Cada mídia usa caminho relativo como chave e conteúdo Base64 como valor.
- `_c2f_demo_seed_hashes` registra a chave natural e o SHA-256 dos campos portáveis de cada registro da semente. O exportador compara os campos atuais e considera `user_modified`. O cartão completo inclui a semente mais as alterações. O cartão seletivo inclui somente criações e edições. O snapshot assinado para a recuperação de sessão IndexedDB continua com o endpoint anterior.
- A allowlist do v1 abrange páginas livres, layouts e componentes sem módulo, descritores de módulos, definições de formulários e arquivos de mídia suportados. Um módulo ausente no destino entra como descritor inativo. A instalação de código e a concessão de permissões ficam com o instalador. Registros da semente com chave já presente no destino são preservados. As edições do visitante passam pela validação e pela sanitização antes da gravação.
- O Dashboard aceita o arquivo de um administrador autenticado via POST com CSRF. Em instalações com CLI, `c2f demo:import FILE.c2fdemo --preview` mostra os dois resumos. Para aplicar o pacote, use `--scope=full_demo_plus_user` ou `--scope=user_only`, com `--author=ID` para indicar um usuário ativo. `--gestor=PATH` aponta para a instalação e `--env=PATH` seleciona seu arquivo de configuração. O padrão é `user_only` com autor 1.
- O importador usa parâmetros preparados, transação, limite de descompressão e MIME verificado. Em caso de conflito de mídia, retira os arquivos criados pela tentativa e desfaz as alterações do banco. Tabelas de credenciais e as chaves de configuração estão fora do contrato. A recompilação usa a rotina existente do Tailwind em cada recurso importado. Se o compilador estiver indisponível, o resultado informa que o CSS ficou pendente.
- Os três hooks são actions do namespace `demo`. `pacote.exportar` recebe o manifesto e as contagens. `pacote.importar.antes` recebe manifesto, autor de destino e prévia validada. `pacote.importar.depois` recebe o mesmo contexto e o recibo da transação confirmada.

## Evidências

| Critério | Resultado |
| --- | --- |
| CA-1 | Chromium passou nos fluxos efêmero (PT-BR e EN em 390 px) e PHP-WASM. A prévia distinguiu registros da semente e do visitante. O download seletivo WASM levou a edição e o PNG enviado. O E2E cobriu também snapshot assinado, restauração offline, atualização e rollback. |
| CA-2 | Dashboard SQLite com prévia e importação seletiva de página nova. O Chromium abriu a página publicada e mediu a classe Tailwind recompilada. A CLI retornou `css: ok` em SQLite. Em MariaDB 11.8.8 descartável, o PHPUnit rodou migrations e a CLI real e confirmou conteúdo, caracteres com apóstrofo e autoria remapeada para o usuário 42. |
| CA-3 | PHPUnit recusou tabelas de credenciais, colunas fora do esquema, pontuação SQL em identificador, extensão PHP, MIME divergente e caminhos fora de `contents/`. SQLite e MariaDB preservaram usuários, tokens e a configuração de teste. |
| CA-4 | O teste registrou callbacks de projeto para as três actions e conferiu os escopos e o recibo recebido após a gravação. |
| CA-5 | PHPUnit 2.293 testes e 30.943 asserções em Linux com checkout LF e MariaDB isolado, sem falhas ou skips. A suíte relatou quatro depreciações PHP e quatro do PHPUnit. Vitest 775/775 em 73 arquivos. Playwright Chromium passou. O compilador gerou as duas variantes do componente e a verificação de 79 derivados JavaScript apontou zero desatualizados. |

Implementação em `3f852b9b`. As capturas e os logs locais estão em `gestor/temp/req333-validation/`. [Lista de validação](../validation/VALIDATION-CHECKLIST.md)

## Relatório para o AI Workspace

- **Atritos.** A tabela `modulos` tem identidade por ID e idioma. O tipo persistido de página livre é `pagina`. O ensaio em WSL no checkout Windows encontrou comparações sensíveis a CRLF e o binário Windows do esbuild. O ambiente isolado normaliza esses arquivos pelo Git e instala o binário Linux.
- **Solução validada.** As chaves naturais e os tipos persistidos foram alinhados ao schema real. A execução final usou `git -c core.autocrlf=false archive`, dependências npm do Linux e um socket MariaDB privado.
- **Ajuste para as skills.** Registrar na skill de validação do Demo a dupla verificação da prévia e do conteúdo baixado. No WASM, o E2E deve manter um pedido direto ao endpoint de snapshot para cobrir a persistência independentemente do pacote.
