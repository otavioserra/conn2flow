---
title: "Crie um plugin"
description: "Estruture o manifesto, módulos e recursos de um plugin, compile seus dados, gere o pacote e valide a instalação no ambiente local."
section: guides
sources:
  - dev-plugins/templates/plugin/manifest.json
  - gestor/bibliotecas/plugins-installer.php
  - cli/src/Commands/PluginBuildCommand.php
  - cli/src/Commands/PluginResourcesCommand.php
verified_at: e5b61f8e
---

# Crie um plugin

Neste guia, você vai montar um plugin do Conn2Flow seguindo o formato esperado pelo instalador oficial — do manifesto e estrutura de pastas até a compilação de recursos, empacotamento e teste local.

## Passo 1: Parta do modelo oficial e estruture o manifesto

O template de autoria fica em `dev-plugins/templates/plugin/`. Um pacote de plugin completo organiza seus arquivos nas seguintes pastas e arquivos:

- `manifest.json` — metadados e identificação do plugin
- `modules/` — módulos administrativos ou funcionais do plugin
- `resources/` — páginas, layouts, componentes e variáveis por idioma
- `db/data/` — arquivos `*Data.json` compilados
- `db/migrations/` — migrações de banco de dados do plugin

Ao extrair um arquivo ZIP, o instalador procura o manifesto na raiz do pacote, na subpasta `plugin/` ou de forma recursiva. No `manifest.json`, três campos são obrigatórios:

- `id`: aceita apenas letras minúsculas, dígitos, hífen (`-`) e sublinhado (`_`).
- `name`: nome legível do plugin.
- `version`: versão semântica no formato `x.y.z`.

> [!IMPORTANT]
> O nome obrigatório do manifesto é `manifest.json`. Não presuma que um arquivo `plugin.json` (comum em outros ecossistemas) será reconhecido pelo instalador do Conn2Flow.

## Passo 2: Crie os módulos e compile os recursos

Desenvolva os módulos e recursos dentro do pacote, mantendo sempre os pares de idioma necessários (`pt-br` e `en`).

Antes de empacotar, acione o compilador de recursos do plugin ativo pela CLI para atualizar os arquivos `*Data.json`:

```sh
php cli/c2f.php plugin:resources
```

Confira os `*Data.json` gerados em `db/data/` para garantir que todas as páginas, variáveis e módulos do plugin foram incluídos corretamente.

## Passo 3: Gere o pacote de build

Para chamar o script de build local e gerar o pacote do plugin, execute:

```sh
php cli/c2f.php plugin:build private
```

Para ver todas as opções e variações de sintaxe dos comandos de plugin, consulte a [CLI de plugins](../reference/cli/plugin.md).

## Passo 4: Valide a instalação e a desinstalação

Na hora da instalação, a biblioteca `plugins-installer.php` cuida de todo o ciclo de segurança: obtém o pacote (local ou via GitHub), calcula o checksum SHA-256, valida o `manifest.json`, extrai em uma pasta temporária de *staging* e só então substitui a pasta final — podendo inclusive criar um backup automático caso já exista uma instalação anterior.

> [!TIP]
> Teste sempre a instalação **e** a desinstalação completas do seu plugin em um ambiente local com dados descartáveis antes de distribuí-lo.
