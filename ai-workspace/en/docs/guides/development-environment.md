---
title: "Set up the development environment"
description: "Bring up the local Conn2Flow Docker stack, pick the PHP 8.5 variant if you need it, configure the optional Cloudflare tunnel and synchronize the Core."
section: guides
sources:
  - dev-environment/docker/docker-compose.yml
  - dev-environment/docker/Dockerfile.php85
  - dev-environment/docker/docker-compose.php85-mysql.yml
  - dev-environment/docker/docker-compose.php85-pgsql.yml
  - cli/src/Commands/ManagerUpdateAllCommand.php
verified_at: e5b61f8e
---

# Set up the development environment

In this guide you will bring up Conn2Flow's local development environment with Docker Compose, get to know the available PHP and database variants, and run the initial Core synchronization so the system reflects your changes in the browser.

## Before you start

- Have **Docker** and **Docker Compose** installed and running on your machine.
- Check that the default local ports are not taken by another service:
  - **80**: web server (HTTP)
  - **3306**: MySQL 8
  - **8081**: phpMyAdmin

## Step 1: Bring up the default Docker stack

The environment's configuration files live in `dev-environment/docker/`. The default `docker-compose.yml` mounts `../data/sites/localhost/public_html` as the `DocumentRoot` of the `app` container, starts MySQL 8 and phpMyAdmin, and also makes Redis and Memcached available under the `optional` profile.

Go to the Docker folder, start the containers in the background and check that they all came up:

```sh
cd dev-environment/docker
docker compose up -d
docker compose ps
```

Once every service shows as running (`Up`), the local site answers on port `80` and phpMyAdmin on port `8081`.

## Alternative variants with PHP 8.5

If you need to test or develop on PHP 8.5, the repository offers two alternative stacks based on `Dockerfile.php85` (`php:8.5-apache`):

- `docker-compose.php85-mysql.yml`: PHP 8.5 with MySQL
- `docker-compose.php85-pgsql.yml`: PHP 8.5 with PostgreSQL

The `Dockerfile.php85` image already ships with the `pdo_mysql`, `pdo_pgsql`, `mysqli`, `mbstring`, `gd`, `zip` and `xml` extensions installed.

> [!NOTE]
> The alternative stacks publish the same HTTP port (`80`) as the default stack. Run only one stack at a time to avoid port conflicts. Old comments in those files still mention `banco-v2.php`, but that library has already been removed from the Core.

## Step 2 (optional): Expose the environment through a Cloudflare tunnel

To test webhooks or share your local environment for a while, the Compose file includes the `cloudflared` service under the `tunnel` profile. It reads its credentials from the `../data/cloudflared` folder in read-only mode.

Keep your credentials outside the versioned repository and bring the tunnel up with the command below:

```sh
docker compose --profile tunnel up -d
```

To follow the connection and see any tunnel warnings in real time, open the container logs:

```sh
docker compose logs -f cloudflared
```

> [!WARNING]
> The `cloudflared` image is *distroless* (it has no internal shell for interactive access). Never expose a local environment with production credentials or databases.

## Step 3: Synchronize the Core with the local environment

Docker mounts the test mirror, but editing the Core's authoring files **does not update the database automatically**, and the runtime serves pages and styles from the database.

Whenever you change Core code or resources, go back to the repository root and run the manager's update pipeline. It compiles the resources, synchronizes the files to the local mirror and applies the updates to the database:

```sh
php cli/c2f.php manager:update-all
```

> [!IMPORTANT]
> Always run update pipelines **one at a time**, sequentially, waiting for each to finish before starting another command.

## Next steps

- Learn how authoring files reach the database in [System resources](../concepts/resources.md).
- See every option of the update command in the [manager CLI](../reference/cli/manager.md).
