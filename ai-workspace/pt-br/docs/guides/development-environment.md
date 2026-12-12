---
title: "Prepare o ambiente de desenvolvimento"
description: "Suba a pilha Docker local do Conn2Flow, escolha a variante PHP 8.5 se precisar, configure o túnel Cloudflare opcional e sincronize o Core."
section: guides
sources:
  - dev-environment/docker/docker-compose.yml
  - dev-environment/docker/Dockerfile.php85
  - dev-environment/docker/docker-compose.php85-mysql.yml
  - dev-environment/docker/docker-compose.php85-pgsql.yml
  - cli/src/Commands/ManagerUpdateAllCommand.php
verified_at: e5b61f8e
---

# Prepare o ambiente de desenvolvimento

Neste guia, você vai subir o ambiente local de desenvolvimento do Conn2Flow usando Docker Compose, conhecer as variantes disponíveis de PHP e banco de dados e executar a sincronização inicial do Core para que o sistema reflita suas alterações no navegador.

## Antes de começar

- Tenha **Docker** e **Docker Compose** instalados e em execução na sua máquina.
- Verifique se as portas locais padrão não estão ocupadas por outro serviço:
  - **80** — servidor web (HTTP)
  - **3306** — MySQL 8
  - **8081** — phpMyAdmin

## Passo 1: Suba a pilha Docker padrão

Os arquivos de configuração do ambiente ficam em `dev-environment/docker/`. O `docker-compose.yml` padrão monta `../data/sites/localhost/public_html` como `DocumentRoot` do contêiner `app`, inicia o MySQL 8 e o phpMyAdmin, e ainda disponibiliza Redis e Memcached sob o perfil `optional`.

Acesse a pasta do Docker, inicie os contêineres em segundo plano e confira se todos subiram corretamente:

```sh
cd dev-environment/docker
docker compose up -d
docker compose ps
```

Depois que todos os serviços aparecerem como ativos (`Up`), o site local passa a responder na porta `80` e o phpMyAdmin na porta `8081`.

## Variantes alternativas com PHP 8.5

Se precisar testar ou desenvolver em PHP 8.5, o repositório oferece duas pilhas alternativas baseadas em `Dockerfile.php85` (`php:8.5-apache`):

- `docker-compose.php85-mysql.yml` — PHP 8.5 com MySQL
- `docker-compose.php85-pgsql.yml` — PHP 8.5 com PostgreSQL

A imagem `Dockerfile.php85` já vem com as extensões `pdo_mysql`, `pdo_pgsql`, `mysqli`, `mbstring`, `gd`, `zip` e `xml` instaladas.

> [!NOTE]
> As pilhas alternativas publicam a mesma porta HTTP (`80`) da pilha padrão. Execute apenas uma pilha por vez para evitar conflito de portas. Comentários antigos nesses arquivos ainda mencionam `banco-v2.php`, mas essa biblioteca já foi removida do Core.

## Passo 2 (Opcional): Exponha o ambiente com túnel Cloudflare

Para testar webhooks ou compartilhar temporariamente seu ambiente local, o Compose inclui o serviço `cloudflared` sob o perfil `tunnel`. Ele lê as credenciais da pasta `../data/cloudflared` em modo somente leitura.

Coloque suas credenciais fora do repositório versionado e suba o túnel com o comando abaixo:

```sh
docker compose --profile tunnel up -d
```

Para acompanhar a conexão e ver eventuais avisos do túnel em tempo real, abra os logs do contêiner:

```sh
docker compose logs -f cloudflared
```

> [!WARNING]
> A imagem do `cloudflared` é *distroless* (não possui shell interno para acesso interativo). Nunca exponha um ambiente local usando credenciais ou bancos de produção.

## Passo 3: Sincronize o Core com o ambiente local

O Docker monta o espelho de testes, mas editar arquivos de autoria do Core **não atualiza automaticamente o banco de dados** — e é do banco que o runtime serve páginas e estilos.

Sempre que alterar código ou recursos do Core, volte à raiz do repositório e rode o pipeline de atualização do gestor. Ele compila os recursos, sincroniza os arquivos para o espelho local e aplica as atualizações no banco:

```sh
php cli/c2f.php manager:update-all
```

> [!IMPORTANT]
> Execute pipelines de atualização sempre **um por vez**, de forma sequencial, aguardando a conclusão antes de iniciar outro comando.

## Próximos passos

- Entenda como arquivos de autoria chegam ao banco em [Recursos do sistema](../concepts/resources.md).
- Consulte todas as opções do comando de atualização na [CLI do gestor](../reference/cli/manager.md).
