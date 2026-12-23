---
title: "CLI: AI and MDD"
description: "c2f ai commands, arguments and options declared in source code."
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

# CLI: AI and MDD

The `ai:*` family has 4 commands registered in Application.php. They serve whoever works with AI agents in the repository: they check the skills of the agent kits, connect the MCP server to the tools and keep the engineering memory (the `memory/` folder, in the MDD flow) within the agreed size.

Run php cli/c2f.php <command> --help at the Core root to check the installed version. The console uses its own contracts; --help is handled before execute(). The syntax below comes from each command.

## `ai:archive-memory`

Archives the oldest documents of the `memory/` folders, leaving only the most recent ones (10 by default) at the root of each folder. Use it when a memory folder has gone past that limit. Source: `cli/src/Commands/AiArchiveMemoryCommand.php`. Aliases: `ai:archive-sdd`, `memory:archive`, `ai:archive`, `sdd:archive`.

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

Old files move to `<folder>/archive/original/`, and `<folder>/archive/compacted/index.md` keeps a summary of them; nothing is deleted. Only the links affected by the move are rewritten. Run it first with `--dry-run` to see the plan without moving anything; `--verbose` lists every file and every changed link.

## `ai:mcp-setup`

Registers the `conn2flow-hub` MCP server in the Claude Desktop, Cursor and VS Code settings. Use it once per machine, so the agents in those tools can see the Conn2Flow tools. Source: `cli/src/Commands/AiMcpSetupCommand.php`.

```text
Usage: c2f ai:mcp-setup

Detects and injects 'conn2flow-hub' MCP server into Claude Desktop, Cursor, and VS Code settings.
```

The command runs the `setup-mcp-connectors` script (`.ps1` on Windows, `.sh` elsewhere) from the `conn2flow-ai-workspace` folder, which must sit next to the Core repository. Without that folder it fails and reports the paths it looked for.

## `ai:prune-memories`

Measures the execution memory file and says whether it needs pruning. Use it when closing a piece of work, before deciding to summarize the memory. It does not change the file. Source: `cli/src/Commands/AiPruneMemoriesCommand.php`.

```text
Usage: c2f ai:prune-memories

Validates memory/MEMORIA-ENGENHARIA-EXECUCAO.md (fallback: sdd/) with a 50KB / 200-line warning, a 75KB / 300-line mandatory pruning ceiling, and a ~25KB post-pruning target.
```

Below 50 KB and 200 lines it reports the file as healthy; from that point on it only warns. The exit code becomes 1 only at the 75 KB or 300-line ceiling, when pruning becomes mandatory. Without the file, it warns and exits with 0.

## `ai:sync`

Despite the name, it copies nothing: it checks that each agent kit (`.claude/`, `.cursor/`, `.gemini/`, `.github/` and `.codex/`) has every required skill and that each skill carries the trigger block. Use it after creating or changing a skill. Source: `cli/src/Commands/AiSyncCommand.php`.

```text
Usage: c2f ai:sync [options]

Verifies the integrity and contracts of the 50 Core and MDD skills in .claude/, .cursor/, .gemini/, .github/ and .codex/.

Options:
  --verbose     Display details of each verified skill contract.
```

The output is a table per kit with the total number of skills, the required ones found and the ones with the trigger block. Kit folders that do not exist are skipped. If a required skill or a block is missing, the command lists what is missing and exits with code 1.
