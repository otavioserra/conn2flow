---
title: "Entenda os releases no CI"
description: "Como funcionam os dois workflows de release no GitHub Actions: gatilhos, bateria de testes, geração de artefatos e cuidados com a tag latest."
section: guides
sources:
  - .github/workflows/release-gestor.yml
  - .github/workflows/release-instalador.yml
verified_at: e5b61f8e
---

# Entenda os releases no CI

Neste guia, você vai entender como o Conn2Flow empacota e publica novas versões pelo GitHub Actions, qual a diferença entre o release do Gestor e o release do Instalador, e o que cada workflow valida antes de publicar os arquivos finais.

## Os dois workflows de release

O repositório mantém dois workflows independentes em `.github/workflows/`:

| Workflow | Gatilhos | Artefatos publicados |
|---|---|---|
| `release-gestor.yml` | Tags `gestor-v*` e despacho manual | `gestor.zip` e checksum SHA-256 |
| `release-instalador.yml` | Tags `instalador-v*` e despacho manual | `instalador.zip` e `instalador.zip.sha256` |

Antes de gerar qualquer pacote, ambos os workflows validam a consistência entre `README`, `CHANGELOG` e as versões declaradas.

## O que acontece em cada pipeline

### Release do Gestor (`release-gestor.yml`)
1. Prepara o ambiente com **PHP 8.4** e **Node 22**, instala as dependências do Composer e sobe um serviço **MySQL 8**.
2. Executa as migrações via **Phinx** e roda a suíte completa de testes: **PHPUnit**, **Vitest** e **Playwright**.
3. Remove os arquivos-fonte de recursos e as dependências de desenvolvimento para deixar o pacote enxuto.
4. Empacota o `gestor.zip`, calcula o checksum e publica tudo como uma GitHub Release.

### Release do Instalador (`release-instalador.yml`)
1. Compacta o diretório `gestor-instalador/` no arquivo `instalador.zip`.
2. Gera o arquivo de integridade `instalador.zip.sha256`.
3. Publica os dois artefatos como uma GitHub Release.

## Cuidado com a URL `releases/latest`

> [!IMPORTANT]
> Os dois workflows marcam sua publicação com `make_latest: true`. Por isso, a URL genérica `releases/latest` do GitHub pode apontar tanto para uma release do Gestor quanto para uma release do Instalador, dependendo de qual foi publicada por último. Para baixar o instalador corretamente, siga sempre o [guia de instalação](installation.md), que filtra especificamente a série `instalador-v*`.

## Release do Core não é deploy de projeto

Publicar um release no GitHub disponibiliza pacotes oficiais do Core ou do Instalador — isso **não** atualiza nem publica automaticamente os projetos hospedados. Para publicar um projeto específico, use o comando [`project:deploy`](../reference/cli/project.md).
