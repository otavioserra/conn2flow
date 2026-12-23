---
title: "CLI: IA e MDD"
description: "Comandos c2f da família ai, argumentos e opções declarados no código."
section: reference
order: 20
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/AiArchiveMemoryCommand.php
  - cli/src/Commands/AiMcpSetupCommand.php
  - cli/src/Commands/AiPruneMemoriesCommand.php
  - cli/src/Commands/AiSyncCommand.php
verified_at: 7dce22e9
---

# CLI: IA e MDD

A família `ai:*` tem 4 comandos registrados em Application.php. Eles servem a quem trabalha com agentes de IA no repositório: conferem as skills dos kits de agentes, conectam o servidor MCP às ferramentas e mantêm a memória de engenharia (a pasta `memory/`, no fluxo MDD) dentro do tamanho combinado.

Execute php cli/c2f.php <comando> --help na raiz do Core para conferir a ajuda da versão instalada. O console usa contratos próprios; --help é interceptado antes de execute(). A sintaxe abaixo vem de cada comando.

## `ai:archive-memory`

Arquiva os documentos mais antigos das pastas de `memory/`, deixando na raiz de cada pasta só os mais recentes (10 por padrão). Use quando uma pasta da memória passou desse limite. Código: `cli/src/Commands/AiArchiveMemoryCommand.php`. Aliases: `ai:archive-sdd`, `memory:archive`, `ai:archive`, `sdd:archive`.

```text
Usage: c2f ai:archive-memory [options]   (alias: ai:archive-sdd)

REQ-341 (v2): keeps only the most recent sequenced files in EVERY canonical and thematic folder of
memory/ (recursive; legacy fallback: sdd/): human-requests, implementation, reports, validation, backlog,
decisions and thematic subfolders such as human-requests/3d-catalog/.
Older files move to <folder>/archive/original/ and <folder>/archive/compacted/index.md holds a
deterministic summary (no LLM). Infrastructure folders (archive, scripts, process, inbox, learnings,
proxies, handoffs, sessions, raw) are never governed. A block delimited by THEMATIC-FOLDERS markers in
memory/index.md catalogs the folders (manual content outside the block is preserved). Heavy evidence
in validation/ is reported, never moved or deleted (DEC-136).
Only the markdown links affected by the moves are rewritten (links that point to a
moved file, and the relative links inside each moved file); every other link keeps its exact text.

Options:
  --repo=PATH       Repository root to process (default: the current Core repository).
  --keep=N          How many sequenced files stay in each folder root (default: 10).
  --protect=A,B     Extra file names that must never be archived.
  --folders=A,B     Top-level memory folders to process (default: all canonical and thematic folders).
  --no-recursive    Do not descend into thematic subfolders (default is recursive).
  --by-date         Also govern dated documents without a sequence number, ordered by frontmatter date.
  --no-root-index   Do not update the THEMATIC-FOLDERS catalog block in memory/index.md.
  --prune-raw       Plan hygiene of memory/raw/active entries older than --raw-days=N (default 14).
                    With --apply (and without --dry-run) writes the compacted trace in raw/archive/compacted/
                    and MOVES the entries to raw/archive/original/. Nothing is ever deleted (DEC-136).
  --status=A,B      Only files whose status (frontmatter `status:` or a `**Status**:` line) is in the
                    list may be archived, e.g. --status=HOMOLOGATED,REVIEWED. Other files are held in
                    the root and occupy the active window, so pending reviews are never selected by
                    numeric order alone.
  --repair-links    Also re-anchor links already broken by earlier manual archiving.
  --dry-run         Show the plan without moving files or rewriting links.
  --verbose         List every archived file and every rewritten link.
```

Os arquivos antigos vão para `<pasta>/archive/original/`, e `<pasta>/archive/compacted/index.md` guarda um resumo deles; nada é apagado. Só os links afetados pela mudança são reescritos. Rode primeiro com `--dry-run` para ver o plano sem mover nada; `--verbose` lista cada arquivo e cada link alterado.

## `ai:mcp-setup`

Registra o servidor MCP `conn2flow-hub` nas configurações do Claude Desktop, do Cursor e do VS Code. Use uma vez por máquina, para que os agentes dessas ferramentas enxerguem as ferramentas do Conn2Flow. Código: `cli/src/Commands/AiMcpSetupCommand.php`.

```text
Usage: c2f ai:mcp-setup

Detects and injects 'conn2flow-hub' MCP server into Claude Desktop, Cursor, and VS Code settings.
```

O comando executa o script `setup-mcp-connectors` (`.ps1` no Windows, `.sh` nos demais) da pasta `conn2flow-ai-workspace`, que precisa estar ao lado do repositório do Core. Sem essa pasta, termina com erro e informa os caminhos procurados.

## `ai:prune-memories`

Mede o arquivo de memória de execução e diz se ele precisa de poda. Use no fechamento de um trabalho, antes de decidir resumir a memória. Não altera o arquivo. Código: `cli/src/Commands/AiPruneMemoriesCommand.php`.

```text
Usage: c2f ai:prune-memories

Validates memory/MEMORIA-ENGENHARIA-EXECUCAO.md (fallback: sdd/) with a 50KB / 200-line warning, a 75KB / 300-line mandatory pruning ceiling, and a ~25KB post-pruning target.
```

Abaixo de 50 KB e 200 linhas, informa que o arquivo está saudável; a partir desse ponto, só avisa. O código de saída vira 1 apenas no teto de 75 KB ou 300 linhas, quando a poda passa a ser obrigatória. Sem o arquivo, avisa e sai com 0.

## `ai:sync`

Apesar do nome, não copia nada: confere se cada kit de agentes (`.claude/`, `.cursor/`, `.gemini/`, `.github/` e `.codex/`) tem todas as skills obrigatórias e se cada skill traz o bloco de gatilho. Use depois de criar ou alterar uma skill. Código: `cli/src/Commands/AiSyncCommand.php`.

```text
Usage: c2f ai:sync [options]

Verifies the integrity and contracts of the 50 Core and MDD skills in .claude/, .cursor/, .gemini/, .github/ and .codex/.

Options:
  --verbose     Display details of each verified skill contract.
```

A saída é uma tabela por kit com o total de skills, as obrigatórias encontradas e as que têm o bloco de gatilho. Pastas de kit que não existem são ignoradas. Se faltar alguma skill obrigatória ou algum bloco, o comando lista o que falta e sai com código 1.
