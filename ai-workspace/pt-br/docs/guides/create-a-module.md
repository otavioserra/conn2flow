---
title: "Crie um módulo administrativo"
description: "Gere o esqueleto inicial de um módulo pela CLI, revise controller, permissões e recursos bilíngues e publique no ambiente local."
section: guides
sources:
  - cli/src/Commands/ModuleCreateCommand.php
  - gestor/modulos/menus/menus.json
  - gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php
verified_at: e5b61f8e
---

# Crie um módulo administrativo

Neste guia, você vai criar um novo módulo administrativo no Core do Conn2Flow — desde a geração da estrutura inicial pela CLI até a revisão de segurança e a sincronização com o banco de dados local.

## Antes de começar

- Tenha o ambiente local do Core pronto e em execução.
- Execute os comandos sempre a partir da **raiz do repositório do Core**.

## Passo 1: Gere o scaffold do módulo

Antes de criar o módulo, você pode consultar todas as opções aceitas pelo comando de geração:

```sh
php cli/c2f.php module:create --help
```

Em seguida, crie o esqueleto do módulo informando o identificador desejado e, opcionalmente, o nome da tabela no banco:

```sh
php cli/c2f.php module:create meu-modulo --table=minha_tabela
```

O comando normaliza automaticamente o identificador para letras minúsculas em *kebab-case* e usa sublinhados como padrão para o nome da tabela. Como proteção, se o diretório `gestor/modulos/<id>/` já existir, o comando retorna erro sem sobrescrever nada.

O scaffold cria toda a base inicial do módulo:
- `<id>.php` (controller principal)
- `<id>.json` (manifesto e metadados do módulo)
- `<id>.js` (comportamento client-side)
- Recursos nos dois idiomas (`pt-br` e `en`), incluindo páginas e variáveis iniciais.

## Passo 2: Revise o código gerado e os recursos

O código gerado é um ponto de partida — ele **não substitui a revisão funcional nem a revisão de segurança**. Antes de publicar ou integrar o módulo:

1. Revise o controller e todas as operações geradas: conferência de permissões, validação de entrada, proteção CSRF, registro de histórico e nomes exatos das colunas/tabelas.
2. Ajuste as páginas e vínculos em `resources/<idioma>/` e no manifesto `<id>.json`.

Se quiser uma referência de como um módulo real completo se organiza em produção, consulte [menus](../reference/modules/menus.md). Para entender como páginas, templates e variáveis são compilados, leia [recursos](../concepts/resources.md).

## Passo 3: Sincronize com o banco local

Como o runtime do Conn2Flow serve páginas e estilos a partir do banco de dados, rode o pipeline local do Core para compilar os novos recursos e aplicá-los ao ambiente de desenvolvimento:

```sh
php cli/c2f.php manager:update-all
```

Ao final da execução, verifique se o compilador reportou algum recurso órfão ou aviso de sincronização antes de considerar o módulo pronto para uso.
