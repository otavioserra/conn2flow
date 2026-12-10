---
name: c2f-infra-health-check
description: "Verifique o estado persistente da infraestrutura IA ao iniciar fluxos MDD; diagnostique e repare CLI, MCP, personas e feedback quando faltar configuração."
---

# ⚡ Gatilho Obrigatório
- **TRIGGER**: Iniciar qualquer sessão, retomada de lote ou ativação de persona `c2f-persona-*` em fluxo MDD; ler primeiro `.gemini/c2f-infra-state.json`.
- **APLICA-SE A**: Verificação de `mdd` no PATH, MCP `conn2flow-hub`, `memory/learnings/`, personas v2 e canal de feedback (`--github`). Estado `ok` encerra a skill sem custo adicional.
- **CONSEQUÊNCIA DE IGNORAR**: Sessões em infraestrutura degradada sem aviso, feedbacks perdidos, arquivamento sem rastro e personas desatualizadas.

# Infraestrutura IA — checklist persistente (REQ-103)

## Entrada leve

Leia apenas `.gemini/c2f-infra-state.json`. Se `schema_version: 1`, `infra_version: 1` e `status: "ok"`, encerre esta skill e execute a tarefa. Não carregue outras instruções de diagnóstico nem repita probes nesse caminho feliz zero-custo além da leitura do estado. Nova exigência incrementa `infra_version` no provisionador e aqui.

Estado ausente, inválido, antigo ou `status: "needs_setup"` exige diagnóstico determinístico, sem varrer a codebase:

```sh
mdd doctor --refresh --path <satellite> --matrix <matrix> --core <core>
```

Sem `mdd` no PATH, use o Python do ambiente que instalou `tools/mdd-client`: `<python> -m mdd_client.cli doctor ...`. Não instale dependências nem altere configuração global fora da autorização vigente.

## Contrato do estado

O JSON contém `schema_version`, `infra_version`, `checked_at` UTC, `status` (`ok` | `needs_setup`), mapa booleano `checks`, `pending`, `feedback_channel` e `repair_command`.

| Check | Prova exigida |
| --- | --- |
| `mdd_cli_in_path` | CLI resolve no PATH e `mdd --help` retorna zero |
| `mcp_conn2flow_hub` | entrada ativa em `.gemini/mcp_config.json`, comando e artefato locais presentes |
| `memory_learnings_dir` | `memory/learnings/index.md` presente |
| `memory_raw_active_dir` | `memory/raw/active/` presente |
| `personas_v2_synced` | cinco `c2f-persona-*` em cada kit existente, sem aliases legados |
| `archive_memory_v2` | Core informado contém implementação recursiva dual REQ-341 |
| `cloud_feedback_channel` | matriz local acessível ou `gh auth status` válido para `--github` |

Configuração MCP válida não comprova conexão nesta sessão: use `submit_skill_feedback` somente se a tool estiver disponível; caso contrário, use o CLI. Nunca marque probe que falhou como sucesso.

## Caminho degradado e reparo

Mostre pendências exatas e o comando de reparo; ofereça: **"Quer que eu resolva isso agora?"**. Se o reparo já estiver autorizado na tarefa, execute-o sem pedir novamente. Enquanto faltar configuração, mantenha aviso curto nas respostas até resolver ou o humano silenciar explicitamente; silêncio não altera o estado para `ok`.

```sh
mdd doctor --fix --refresh --path <satellite> --matrix <matrix> --core <core>
```

O reparo expõe a instalação existente do CLI no PATH do usuário Windows, acrescenta somente o servidor MCP ausente, cria diretórios e índices ausentes e revalida tudo antes de gravar `ok`. Em outros sistemas, confirme que a pasta Scripts/bin já está no PATH persistente da shell. Não substitui servidor existente, skills privadas ou traduções. Configuração inválida é preservada e gera erro.

Personas antigas: aplicar sincronizador oficial seletivo, revisar aliases e árvore suja antes de qualquer alteração. Arquivador ausente: integrar Core REQ-341 pelo fluxo autorizado; não inventar suporte v2. Use caminhos absolutos e preserve DEC-136, locks e autorização de cada destino. Nenhum diagnóstico autoriza deploy, push ou homologação.

## Encerramento

Na conclusão de lote, consulte `c2f-persona-executor`: retenção de itens homologados, síntese compartilhável em `memory/raw/archive/compacted/`, original preservado e feedback universal por MCP/CLI. Sem disco da matriz, use `mdd feedback submit --github`. Não registre transcrição de raciocínio privado nem segredos.
