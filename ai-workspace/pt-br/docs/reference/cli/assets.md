---
title: "CLI: Assets"
description: "Comandos c2f da família assets, argumentos e opções declarados no código."
section: reference
order: 30
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/AssetsFontsCommand.php
  - cli/src/Commands/AssetsMinifyCommand.php
  - cli/src/Commands/AssetsPublishCommand.php
  - cli/src/Commands/AssetsVendorCommand.php
verified_at: 7dce22e9
---

# CLI: Assets

A família `assets:*` tem 4 comandos registrados em Application.php. Eles preparam os arquivos estáticos fora do horário de requisição: minificam o JavaScript, baixam bibliotecas e fontes de terceiros para servir do próprio site e publicam tudo em `dist/`, de onde o servidor web entrega sem passar pelo PHP.

Execute php cli/c2f.php <comando> --help na raiz do Core para conferir a ajuda da versão instalada. O console usa contratos próprios; --help é interceptado antes de execute(). A sintaxe abaixo vem de cada comando.

## `assets:fonts`

Baixa as fontes do Google Fonts que o projeto usa e gera uma folha de estilos local, para que nenhuma visita faça requisição ao Google. Use quando quer tirar a dependência do Google Fonts (por privacidade ou desempenho). Código: `cli/src/Commands/AssetsFontsCommand.php`.

```text
Usage: c2f assets:fonts --project=ID [--url=CSS_URL] [--subsets=latin,latin-ext] [--listar]

Downloads the Google Fonts families a project declares and rewrites them as a local
stylesheet under contents/project/fonts/, so no visitor request reaches Google.

Options:
  --project=ID  Project whose resources are scanned (and where files are written).
  --url=URL     Use this Google Fonts CSS URL instead of scanning the resources.
  --subsets=..  Comma-separated subsets to keep (default: latin,latin-ext).
  --todos       Keep every subset, including cyrillic/greek/vietnamese.
  --listar      Report what would be downloaded, without writing anything.
```

Sem `--url`, o comando procura as URLs do Google Fonts nos recursos do projeto; se não achar nenhuma, avisa. Os arquivos vão para `contents/project/fonts/`. O comando não altera os recursos: no fim, ele lembra de trocar o `<link>` do Google pela folha local. Uma falha de download ou um filtro de subset que não deixa nenhuma face terminam com código 1. `--listar` mostra o que seria baixado sem gravar.

## `assets:minify`

Gera as versões minificadas (`.min.js`) do JavaScript do Core. É a etapa 1 dos pipelines `manager:update-all` e `project:update-all`; rode sozinho depois de editar um JavaScript, ou com `--verificar` numa checagem automática. Código: `cli/src/Commands/AssetsMinifyCommand.php`.

```text
Usage: c2f assets:minify [--verificar] [--forcar] [--listar]

Generates <name>.min.js next to each own JavaScript file and records provenance in
gestor/assets/minify-manifest.json. The static controller prefers the minified file
when DEVELOPMENT_ENV is false.

Options:
  --verificar  Only report which derivatives are stale (exit 1 if any). Writes nothing.
  --forcar     Regenerate every derivative, even the ones already current.
  --listar     Show what would be processed, without writing anything.
```

A minificação usa o `terser` de `node_modules` (rode `npm install` na raiz do Core se ele faltar). Sem o derivado, o sistema continua servindo o arquivo de autoria, maior mas correto. `--verificar` não grava nada e sai com código 1 se algum derivado estiver desatualizado.

## `assets:publish`

Copia os assets do Core e dos módulos para `dist/` no DocumentRoot, com o mesmo caminho da URL pública. Use para que o servidor web entregue esses arquivos direto; é a última etapa dos pipelines de atualização. Código: `cli/src/Commands/AssetsPublishCommand.php`.

```text
Usage: c2f assets:publish [--project=ID] [--public=PATH] [--dev] [--clean] [--dry-run]

Copies the core and module assets to <public>/dist/, keeping the published path
identical to the public URL, and writes <public>/dist/.manifest.json with the SHA-1
of every published file (used as the cache-busting token in the HTML tags).

Options:
  --project=ID   Resolve the DocumentRoot from environment.json (devProjects). With
                 deploy_mode="ssh", publishes locally and rsyncs into ssh_public_path.
  --public=PATH  DocumentRoot to publish into. Defaults to PUBLIC_PATH in gestor/.env.
  --dev          Publish the authored JavaScript instead of the .min.js derivative.
  --clean        Remove obsolete managed assets locally and mirror staging over SSH.
  --dry-run      Report what would be published, writing nothing.
  --instalado    Publish inside the SSH target, from the files installed there (Core pipeline).
  --opcional     Used by pipelines: a missing DocumentRoot is reported, not an error.
  --confirmar-remoto  Required to push dist/ to a VM over SSH.
  --simular-remoto    Print the rsync command line without executing it.
```

O `.manifest.json` gravado em `dist/` guarda o SHA-1 de cada arquivo, usado como versão nas tags HTML para invalidar o cache. Sem `dist/`, as mesmas URLs continuam funcionando pelo controlador de arquivos estáticos, só que passando pelo PHP. Use `--dry-run` para ver o que seria publicado. Para um destino remoto por SSH, `--confirmar-remoto` é obrigatório e `--simular-remoto` mostra a linha do `rsync` sem executar.

## `assets:vendor`

Baixa para `gestor/assets/vendor/` as bibliotecas de terceiros registradas no Core, para servi-las do próprio site em vez do CDN. Use depois de instalar o Core ou de registrar uma biblioteca nova. Código: `cli/src/Commands/AssetsVendorCommand.php`.

```text
Usage: c2f assets:vendor [--lib=NAME] [--forcar] [--listar]

Downloads every file declared in assets_externos_registro() into
gestor/assets/vendor/<lib>/<version>/. Existing files are kept unless --forcar.

Options:
  --lib=NAME  Only this library (default: all registered).
  --forcar    Re-download files that already exist.
  --listar    Show what would be downloaded, without writing anything.
```

Arquivos já baixados são mantidos, a menos que você passe `--forcar`. Com tudo baixado, `assets_externos_url()` passa a servir do disco. Se algum download falhar, o comando avisa que essas bibliotecas continuam vindo do CDN e sai com código 1. Veja a [biblioteca assets-externos](../libraries/assets-externos.md).
