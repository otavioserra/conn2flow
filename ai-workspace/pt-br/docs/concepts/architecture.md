---
title: "Arquitetura do Conn2Flow"
description: "Como o roteador, os módulos, os recursos e o banco de dados se conectam para montar cada página."
section: concepts
order: 10
sources:
  - gestor/gestor.php
  - gestor/config.php
  - gestor/bibliotecas/gestor.php
verified_at: ad58064f
---

# Arquitetura do Conn2Flow

Quando alguém acessa uma URL em um site Conn2Flow, o servidor não busca um arquivo `.html` solto no disco. Em vez disso, uma aplicação PHP central — chamada **Gestor** — recebe o pedido, descobre qual página corresponde àquele endereço no idioma ativo, verifica se o visitante pode vê-la, roda a lógica do módulo associado e monta o HTML final a partir do banco de dados.

Essa arquitetura separa claramente **onde você cria** (arquivos versionados no repositório) de **onde o site serve** (registros no banco SQL). O resultado é um fluxo previsível tanto para páginas públicas quanto para telas administrativas.

## O ponto de entrada

O Gestor é dividido em dois momentos logo na chegada da requisição:

- **`gestor/config.php`** prepara o terreno: carrega configurações, caminhos do sistema e definições de idioma.
- **`gestor/gestor.php`** assume o controle: interpreta a rota, valida permissões, consulta a página no banco e monta a resposta.

Para acompanhar passo a passo essa ordem — incluindo os desvios para rotas de API e arquivos estáticos — veja o [ciclo de requisição](request-lifecycle.md).

## Módulos e recursos: da autoria ao banco

No Conn2Flow, cada funcionalidade vive em um **módulo** dentro de `gestor/modulos/<id>/`. Um módulo pode reunir:

- controlador PHP (a lógica da funcionalidade);
- arquivo JSON de metadados;
- scripts JavaScript;
- widgets;
- recursos próprios em `resources/<idioma>/`.

Recursos que valem para todo o sistema — como layouts compartilhados e páginas globais — ficam em `gestor/resources/<idioma>/`.

O caminho entre editar um arquivo e vê-lo no ar acontece em duas etapas:
1. O **compilador** lê os arquivos de autoria e gera os arquivos `*Data.json`.
2. O **atualizador** grava esses registros no banco SQL.

Em execução normal, o runtime consulta páginas, layouts, componentes e variáveis diretamente no banco. Vale lembrar que uma página só é encontrada se existir no **idioma ativo** e com o **caminho correspondente**. Para aprofundar esse fluxo e como estendê-lo, consulte [recursos](resources.md) e [hooks](hooks.md).

> [!IMPORTANT]
> Editar somente um arquivo HTML em `resources/` não altera a página publicada: o pipeline precisa atualizar os dados do banco e reconstruir o CSS derivado.

### Telas administrativas e rotas livres

Módulos administrativos costumam apoiar-se nas funções `interface_iniciar()` e `interface_finalizar()`, que cuidam de CRUD, checagem de permissões e montagem padrão da tela. Ainda assim, esse padrão não é obrigatório: controladores e rotas específicas continuam totalmente possíveis quando uma funcionalidade precisa de comportamento próprio.

## Onde cada parte mora

Para se localizar rapidamente no repositório, cada diretório tem uma responsabilidade bem definida:

| Diretório / Arquivo | Papel na arquitetura |
| --- | --- |
| `gestor/gestor.php` | Roteamento das requisições e montagem final da resposta. |
| `gestor/bibliotecas/` | Funções compartilhadas pelo sistema, como `gestor.php`, `interface.php`, `banco.php` e `widgets.php`. |
| `gestor/modulos/` | Comportamento, lógica e recursos específicos de cada módulo. |
| `gestor/controladores/` | Fluxos dedicados para API, entrega de arquivos estáticos e rotinas de atualização. |
| `cli/` | Comandos de autoria, compilação e implantação executados pelo terminal. |
