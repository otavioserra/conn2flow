---
title: "Use o Conn2Flow Dev Tools no VS Code"
description: "Configure e use o painel da extensão Conn2Flow Dev Tools no VS Code para navegar no SDD, executar pipelines do Core, gerenciar projetos e ver diagnósticos."
section: guides
sources:
  - .vscode/tasks.json
  - cli/src/Console/Application.php
  - cli/src/Commands/ModuleCreateCommand.php
verified_at: b1a69317
---

# Use o Conn2Flow Dev Tools no VS Code

Neste guia, você vai aprender a usar o painel **Conn2Flow Dev Tools** diretamente no VS Code para centralizar operações do dia a dia — sem precisar decorar comandos longos no terminal.

A extensão `conn2flow-tools` (mantida em `conn2flow-ai-workspace/vscode-extension/`) adiciona o ícone do Conn2Flow à barra de atividades do VS Code. Na versão atual da árvore (`src/providers/conn2flowTreeProvider.ts`, commit `a537050`), o painel organiza seu fluxo em seis seções: **Visão geral**, **SDD**, **Core**, **Projetos**, **Diagnósticos** e **Agentes**. Quando o projeto possui um manifesto de ações, uma seção adicional de **Ações personalizadas** também é exibida.

## Passo 1: Defina o escopo e o alvo

Antes de disparar qualquer operação, configure o contexto na seção **Visão geral**:

- Escolha o **escopo SDD**, o **projeto alvo**, o **idioma**, a **topologia** e o modo de **autonomia**.
- A seção **SDD** passa a oferecer atalhos diretos para `CURRENT.md`, especificações (`SPEC`), checklist de validação, requisições, lotes, decisões e handoffs do escopo selecionado.
- A seção **Projetos** exige um alvo explicitamente selecionado para habilitar os atalhos de atualização, sincronização de Core/arquivos e deploy. Caso precise agir em outro repositório pontualmente, o painel permite trocar o projeto sem alterar toda a configuração.

## Passo 2: Execute pipelines e acompanhe diagnósticos

Com o alvo definido, você pode acionar os principais fluxos da plataforma em poucos cliques:

- **Core:** o atalho `Update All` dispara o pipeline completo do gestor, ao lado de ações dedicadas para compilação de recursos, auditoria e reconstrução de CSS. Operações de release (gestor e instalador) passam por verificação de permissão e execução guiada.
- **Diagnósticos:** adapta os atalhos ao tipo de alvo selecionado. Em ambientes **Docker**, mostra status dos contêineres, logs do Apache/PHP e limpeza de logs; em ambientes **VM**, substitui essas ações por logs do PHP e do Nginx.
- **Agentes:** concentra a busca rápida, a abertura da documentação e o catálogo de skills.

A extensão executa os comandos em tarefas e terminais integrados do VS Code e abre formulários interativos sempre que uma operação pede parâmetros.

> [!WARNING]
> Revise sempre o projeto alvo e a ação selecionada antes de confirmar qualquer deploy. Em workspaces marcados como não confiáveis (*Restricted Mode*), o VS Code limita a execução de comandos da extensão.

Se preferir operar tudo via linha de comando, a [CLI do Core](../reference/cli/index.md) oferece a alternativa completa no terminal. Vale lembrar que a árvore da extensão e o arquivo `.vscode/tasks.json` funcionam como interfaces independentes.

## Instalação local da extensão (para desenvolvimento)

Se você precisa compilar ou testar uma versão local da extensão `conn2flow-tools`, o pacote requer **VS Code `^1.85.0`**.

Dentro do diretório `conn2flow-ai-workspace/vscode-extension/`, instale as dependências, compile o código TypeScript e gere o pacote instalável `.vsix`:

```sh
npm install
npm run compile
npm run package
```

Ao final, confira o nome e a versão do arquivo `.vsix` gerado e instale-o pelo menu de extensões do VS Code (*Install from VSIX...*).
