---
title: "Visão do Conn2Flow"
description: "Por que o Conn2Flow trata páginas, módulos e recursos como dados versionáveis, e como painel, CLI e API trabalham juntos."
section: concepts
order: 130
sources:
  - gestor/controladores/api/api.php
  - cli/c2f.php
  - gestor/gestor.php
verified_at: b1a69317
---

# Visão do Conn2Flow

Em muitos sistemas web, o que você edita no painel administrativo fica preso dentro de formulários e telas — difícil de versionar, revisar ou automatizar. O Conn2Flow parte de uma ideia diferente: **páginas, módulos e recursos são dados estruturados**, pensados desde o início para serem compilados, inspecionados e implantados de forma previsível.

Na prática, isso muda a forma como você trabalha no dia a dia. O painel administrativo continua existindo para quem precisa gerenciar conteúdo visualmente, mas ele é **uma das interfaces** para esses dados, e não a fonte de verdade do sistema.

## Três superfícies sobre os mesmos dados

O Conn2Flow separa a forma de operar o sistema em três caminhos complementares, cada um no seu papel:

- **Painel administrativo:** voltado à gestão cotidiana de conteúdo e configurações, sem transformar o HTML do painel na origem definitiva do projeto.
- **CLI (`c2f`):** concentra a automação de recursos, banco de dados, projetos e releases, permitindo repetir operações com segurança no terminal ou em pipelines.
- **API:** expõe operações próprias com autenticação por token, voltadas a integrações externas e fluxos automatizados.

Enquanto isso, o roteador público segue servindo as páginas diretamente a partir do banco de dados. Essa separação permite automatizar entregas e evoluir o projeto sem acoplar a publicação ao trabalho manual no painel.

## Governança do repositório vs. runtime

Quem olha o repositório encontra requisições, decisões, lotes e validações organizados em `sdd/`. Esse fluxo ajuda humanos e agentes a coordenar mudanças com rastreabilidade, mas vale deixar claro o limite: trata-se de uma **regra de governança do projeto**, e não de uma restrição imposta pelo runtime PHP.

Para entender os contratos realmente implementados no código, consulte a [arquitetura](architecture.md) e o [guia de documentação](../guides/documentation.md).

## Direção de produto e o que existe hoje

Integrações e aplicações complementares já podem consumir as superfícies oferecidas pelo core. Ao mesmo tempo, planos como gateway de IA, coordenação entre repositórios e clientes móveis representam a **direção de produto** do ecossistema — não se deve deduzir deles endpoints, permissões ou disponibilidade que o código deste repositório ainda não implementa.
