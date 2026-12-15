---
id: "BL-078"
title: "Higiene do CLI: jargão interno no --help, comandos com efeito amplo e referências de bibliotecas pendentes"
status: "DRAFT"
date: "2026-12-12"
author: "architect"
target_repo: "conn2flow"
---

# BL-078 — Higiene do CLI e fecho das referências da documentação

- **Origem:** achados dos executores da REQ-227 do `conn2flow-site` (reforma da documentação) em 2026-12-12, commits `7dce22e9`, `309fbd89`, `2a2ee6cf` e `a809ab3b` na `main` do Core.
- **Estado:** rascunho. Não é executável até promoção humana para requisição.

## 1. Jargão de governança no `--help` (repositório público)

O texto de ajuda destes comandos cita identificadores internos, que acabam publicados na documentação porque as páginas de referência reproduzem o `--help`:

| Comando | O que aparece |
|---|---|
| `ai:archive-memory` | REQ-341, DEC-136 |
| `manager:update-all` | req-269 |
| `project:update-all` | req-197, req-213, req-269 |
| `project:sync-core` | req-269 |
| `project:sync-resources` | req-269 |
| `ai:prune-memories` | `MEMORIA-ENGENHARIA-EXECUCAO.md`, nome interno |

O script `synchronize-project.sh` também traz esse jargão. Corrigir na fonte (strings de ajuda), depois regenerar as referências. `cli/ai.md` hoje carrega REQ-341 e DEC-136 por ter sido alinhada ao `--help` real.

## 2. Comandos com efeito mais amplo do que o nome sugere

- `manager:commit` e os scripts de commit/release do modelo de plugin fazem `git add .` e push. Contraria a regra de caminhos explícitos da própria governança.
- `installer:new` apaga a pasta de destino antes de instalar.
- A pasta padrão de `tailwind:fix-spacing` aponta para um repositório vizinho específico.

Avaliar: confirmação explícita, modo de simulação ou restrição de escopo.

## 3. Documentação de referência ainda por fechar

- Bibliotecas `gestor` (35 funções sem explicação) e `autenticacao`, com 65 e 100 commits de diferença desde a última conferência.
- `banco`, `interface` e `comunicacao`: texto melhorado, mas a conferência completa das fontes (`verified_at`) não foi refeita.
- `docs:extract` não foi rodado; blocos extraídos dessas bibliotecas estão defasados. O `docs:audit` fecha com 0 erros e 301 avisos.
- `cli/index.md`, `api/index.md` e `api/auth.md` com aviso de fontes alteradas.
- Comandos `memory:*` e `demo:*` sem página de referência.
