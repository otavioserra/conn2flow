## 🔒 Regras Mandatórias de Concorrência & Reserva Atômica de Requisições (`req-XXX.md`)

1. **Proibição Absoluta de `git add -A` e `git commit -a`**:
   - O agente DEVE executar `git add <caminho-1> <caminho-2>` listando estritamente os arquivos tocados no seu lote aprovado, prevenindo que commits arrastem código concorrente ou arquivos de outros agentes.
2. **Protocolo de Reserva Atômica para Criação de `req-XXX.md`**:
   - Qualquer agente (Arquiteto ou Executor) está autorizado a criar novos arquivos `req-XXX.md` quando instruído pelo usuário no chat ou ao levantar uma demanda técnica essencial, seguindo estritamente:
     1. Executar `git pull origin <branch>` para obter o estado mais recente.
     2. Reler atomicamente o diretório `memory/human-requests/` para identificar o próximo número sequencial vago.
     3. Criar o arquivo `req-XXX.md`, atualizar `memory/human-requests/CURRENT.md` e commitar/pushar imediatamente:
        ```bash
        git add memory/human-requests/req-XXX.md memory/human-requests/CURRENT.md
        git commit -m "docs(mdd): reserve REQ-XXX for <titulo>"
        git push origin <branch>
        ```
3. **Identificação Obrigatória de Repositório nos Handoffs**:
   - Todo handoff humano-agente ou inter-agentes deve explicitar no topo da mensagem o identificador e o caminho absoluto da raiz do repositório alvo:
     * **Projeto**: `<nome-do-projeto>`
     * **Caminho Raiz**: `<caminho-absoluto-da-raiz>`
     * **Requisição**: `REQ-XXX` | **Batch**: `BATCH-YYY`
   - Previne que agentes executores ou revisores operem no repositório incorreto em ambientes com múltiplos workspaces abertos.
