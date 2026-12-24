---
title: "Documentação do Conn2Flow"
description: "Comece pelo caminho certo para o seu perfil: guias práticos, conceitos fundamentais e referência técnica conferida contra o código-fonte do Conn2Flow."
section: home
order: 0
profile_business: negocios-e-operacao
profile_agencies: agencias-e-criadores
profile_developers: desenvolvedores-e-arquitetos
verified_at: 5b4348ab
---

# Documentação do Conn2Flow

Bem-vindo à documentação oficial do **Conn2Flow**. Aqui você encontra desde o passo a passo para colocar um site no ar até a referência técnica completa de bibliotecas, módulos, APIs e comandos de terminal.

O Conn2Flow é um framework PHP para construir sites, portais e sistemas administrativos a partir de **recursos versionados** (páginas, layouts, componentes, templates e variáveis) que são sincronizados com o banco de dados. Toda esta documentação vive ao lado do código-fonte, e cada página registra o commit exato contra o qual foi conferida.

## Escolha a trilha para o seu perfil

### Negócios e Operação
Se você gerencia o dia a dia do site — catálogo, cupons, assinaturas, pedidos, relatórios e apresentações —, comece por aqui:

- [Administração do site em Tailwind](guides/site-administration.md): visão prática dos módulos de produtos, cupons, afiliados, fretes, pedidos, assinaturas, gateways e apresentações.
- [Interface administrativa](concepts/admin-interface.md): como funcionam campos, seletores, abas, permissões e controles compartilhados do painel.
- [Visão do Conn2Flow](concepts/vision.md): entenda a proposta da plataforma e como ela organiza operação e crescimento.
- [Novidades por versão](whats-new/index.md): acompanhe o que mudou nas últimas entregas.

### Agências e Criadores
Se você implanta projetos para clientes, personaliza páginas, monta menus ou mantém sites multilíngues, esta é a sua rota:

- [Instalação](guides/installation.md): baixe o instalador web, prepare o servidor e deixe o Conn2Flow pronto para uso em poucos minutos.
- [Recursos do sistema](concepts/resources.md): entenda como páginas, layouts, componentes e variáveis são versionados e sincronizados com o banco.
- [CSS e Tailwind](concepts/css-and-tailwind.md): como funciona a estilização das páginas e do painel administrativo.
- [Sistema multilíngue](concepts/multilingual.md) e [Widgets](concepts/widgets.md): publique conteúdo em vários idiomas e reaproveite blocos dinâmicos.
- [Atualize e publique um projeto](guides/deploy-a-project.md): como sincronizar alterações, validar o resultado e publicar com segurança.
- [Trocar o token OAuth antigo por uma chave de API](guides/replace-oauth-with-pat.md): o token antigo foi encerrado; crie a chave antes de atualizar o Core.

### Desenvolvedores e Arquitetos
Se você estende o Core, cria módulos administrativos, empacota plugins ou automatiza pipelines de entrega, vá direto ao que importa:

- [Prepare o ambiente de desenvolvimento](guides/development-environment.md): suba a pilha Docker local (MySQL, phpMyAdmin, PHP 8.5 opcional e túnel Cloudflare).
- [Use o Conn2Flow Dev Tools no VS Code](guides/dev-tools-vscode.md): opere SDD, Core, projetos e diagnósticos direto da barra lateral do editor.
- [Crie um módulo administrativo](guides/create-a-module.md) e [Crie um plugin](guides/create-a-plugin.md): do scaffold inicial ao empacotamento e instalação com validação SHA-256.
- [Temas do painel e galeria da UI 3.0](guides/ui-themes.md): tokens de aparência, tema de projeto, migração de telas e galeria de componentes.
- [Arquitetura do sistema](concepts/architecture.md), [Projetos](concepts/projects.md) e [Hooks](concepts/hooks.md): os fundamentos para estender a plataforma sem quebrar atualizações.
- [Entenda os releases no CI](guides/ci-cd.md) e [Como escrever e publicar a documentação](guides/documentation.md): automação de releases no GitHub e contrato da documentação viva.

## Referência técnica

Quando precisar consultar um comportamento exato, assinatura de função, rota ou comando:

- [CLI do Core](reference/cli/index.md): todos os comandos `php cli/c2f.php` para gestor, projetos, recursos, banco, CSS e documentação.
- [Referência de API](reference/api/index.md): autenticação, projetos, módulos, gateways e distribuição.
- [Biblioteca modelo.php](reference/libraries/modelo.md): templates, variáveis e blocos HTML.
- [Módulo menus](reference/modules/menus.md): exemplo completo de módulo de navegação por widget.

> [!NOTE]
> A documentação está sendo consolidada a partir do código-fonte em ondas contínuas. Assuntos ainda não migrados para esta árvore permanecem disponíveis no acervo legado do repositório, em `ai-workspace/pt-br/docs/`.
