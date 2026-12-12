---
title: "Projetos e sobreposições"
description: "Entenda como um projeto roda sobre o core compartilhado do Conn2Flow, como o deploy sincroniza arquivos, banco e CSS, e como o sistema protege edições feitas no painel."
section: concepts
order: 80
sources:
  - cli/src/Commands/ProjectUpdateAllCommand.php
  - cli/src/Commands/ProjectSyncDbCommand.php
  - cli/src/Commands/ProjectSyncCoreCommand.php
  - gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php
verified_at: 3b099ff0
---

# Projetos e sobreposições

No Conn2Flow, você não modifica o núcleo do sistema para construir um site ou aplicativo específico. Em vez disso, cada **projeto** funciona como uma camada própria — com conteúdo, configuração, layouts e recursos específicos — que roda sobre o Gestor compartilhado.

Essa separação permite atualizar o core com segurança sem perder o que pertence ao seu projeto, além de manter o fluxo de publicação previsível.

## Como o projeto é atualizado no ambiente

O destino e o modo de transporte de um projeto vêm da configuração do próprio projeto — nunca copie arquivos manualmente para pastas de teste ou espelho. Para publicar mudanças, a CLI oferece comandos dedicados:

- `project:update-all <id>`: encadeia todas as etapas de atualização de um projeto e finaliza com `css:rebuild --project=<id>`.
- `project:sync-core` e `project:sync-db`: executam etapas específicas quando você precisa atualizar apenas uma parte do fluxo.

Lembre-se de que sincronizar apenas arquivos deixa o banco de dados e o CSS compilado na versão anterior. Sempre que a mudança envolver HTML, metadados ou recursos, execute a atualização completa. Para ver o passo a passo de publicação, consulte o [guia de deploy](../guides/deploy-a-project.md).

> [!WARNING]
> O deploy pela API (`project:deploy`, via rota `/_api/project/update`) regenera o `sitemap.xml` inteiro logo após atualizar o banco. Já a sincronização direta por SSH (`project:update-all` em um projeto configurado com `deploy_mode: ssh`) não passa por essa rota e **não** atualiza o sitemap automaticamente.

## Separação entre recursos globais e do projeto

O compilador e o atualizador de banco distinguem o que é do core do que pertence a cada projeto:

- **Marcação por projeto:** registros gravados ou alterados durante o deploy de um projeto recebem a marcação `project=<id>` no banco de dados.
- **Preservação em updates do core:** quando o core é atualizado posteriormente, ele respeita os recursos do projeto de acordo com as regras declaradas em `schema-metadata.json`.
- **Proteção de edições feitas no painel:** campos editados manualmente no painel podem ficar protegidos pela flag `user_modified`. Quando um novo deploy traz uma versão atualizada daquele recurso, o valor novo é salvo nos campos `*_updated` sem sobrescrever a edição local, aguardando aplicação explícita.

Para entender em detalhes como recursos são compilados, sincronizados e mesclados no banco, veja [recursos](resources.md).
