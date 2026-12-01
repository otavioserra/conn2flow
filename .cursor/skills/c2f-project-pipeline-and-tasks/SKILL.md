---
name: c2f-project-pipeline-and-tasks
description: "LEIA ANTES de sincronizar, compilar, testar ou fazer deploy de projetos e sites locais ou remotos. Se não ler: sincronização por cópia manual (cp) em vez do pipeline, banco desincronizado, *Data.json não recompilados, estado híbrido pós-deploy por ausência de css:rebuild e paralelismo concorrente travando o PHP."
user-invocable: false
---
# Pipeline de Projetos, Autoridade Declarativa e Tasks do Conn2Flow

# ⚡ Gatilho Obrigatório
- **TRIGGER**: Sincronizar alterações do Core para projetos, compilar recursos, testar em ambiente local, ou fazer deploy de projetos/sites.
- **SKIP APENAS SE**: Edição isolada de arquivos do Core sem necessidade de propagação para projetos.
- **CONSEQUÊNCIA DE IGNORAR**: Arquivos divergentes entre Core e projetos, `*Data.json` não recompilados, migrações Phinx não aplicadas, estado híbrido pós-deploy por falta de `css:rebuild`, banco desincronizado e supressão de warnings PHP por paralelismo indevido.

---

## ⛔ Regra #1: Pipeline ≠ Cópia de Arquivo

### Regra de Proporcionalidade de Build — REQ-075 / Core REQ-269

- **Categoria A — backend sem HTML/classes/CSS/fontes de compilação alterados:** use `./c2f project:deploy <id>` ou `./c2f manager:update-all --skip-css` quando houver sincronização local necessária. Para Core isolado, use o pipeline do sistema. Build completo de Tailwind é proibido nesta categoria.
- **Categoria B — documentação, skills, testes unitários e memória MDD:** apenas checks/testes locais; proibido executar pipeline de deploy no Lab.
- **Categoria C — telas, templates HTML, componentes, classes Tailwind, CSS ou configuração/fontes de compilação:** pipeline completo sem `--skip-css`; CSS derivado precisa corresponder ao HTML publicado. Mudanças mistas com impacto de CSS pertencem a C.

`--skip-css` já existe no Core: o pipeline de projeto repassa a flag nas etapas 2/8 e 4/8 e pula CSS derivado em 7/8; o sistema pula Tailwind em 2/6 e CSS derivado em 5/6. Dados/metadados, arquivos, banco, JS e publicação continuam nas demais etapas. A via cirúrgica não substitui compilação/sincronização de recursos de autoria do projeto. Não faça `resources:sync` completo separado para contornar a economia de A. A flag não muda permissões, ambiente alvo, locks ou verificação de conteúdo. A meta de <45 segundos é dependente do ambiente e exige medição; neste lote de governança não se faz deploy para demonstrá-la.

> [!CAUTION]
> É **estritamente proibido** sincronizar alterações entre o Core e projetos usando cópia manual de arquivos (`cp`, `copy`, `Copy-Item`, `xcopy`). Isso resulta em:
> - `*Data.json` não recompilados (recursos desatualizados no banco)
> - Migrações Phinx não aplicadas (schema divergente)
> - Banco SQL desincronizado com os arquivos em disco
> - Arquivos de espelho (`dev-environment/data/sites/...`) inconsistentes
> - **Estado híbrido pós-deploy** (HTML novo servido com CSS desatualizado em cache)

### Pipeline Completo para o Sistema (Categoria C / 6 etapas):
```bash
./c2f manager:update-all
```
**Sequência conferida em ManagerUpdateAllCommand.php**:
1. Minificação de JavaScript de autoria.
2. Resources: compilação de recursos e metadados (`c2f resources:sync`).
3. Files: sincronização de arquivos com o ambiente de teste.
4. Database: upsert e migrations.
5. CSS Rebuild: reconstrução do CSS derivado (dispensada em A com `--skip-css`).
6. Publicação de assets em `dist/`.

### Pipeline padrão para projetos (95% dos casos):
```bash
./c2f project:deploy <projectID>
```
O deploy publica o projeto via `deploy-project-v2.sh`. Não atribua a ele as oito etapas de `project:update-all` nem a flag `--skip-css`, que o wrapper de deploy não repassa. A Regra #8 cobre os lotes com alterações do Core que precisam de validação no Lab de um projeto.

### Regra de `dist/`, `css:rebuild` e `assets:publish` por Modo de Deploy (Lab/SSH vs HTTP-Only)

- **Lab (`local: true`) ou remoto com SSH (`deploy_mode="ssh"` + `ssh_public_path`):** `c2f css:rebuild --project=<id>` e `c2f assets:publish --project=<id>` aplicam-se normalmente quando necessários (ou via `project:update-all` quando houver mudança do Core).
- **Remoto HTTP-only (`local: false`, sem SSH — `project:deploy <id>` via `/_api/project/update`):**
  - **Proibido** exigir ou rodar `c2f css:rebuild --project=<id>` ou `c2f assets:publish --project=<id>` contra o servidor remoto (exigem `.env` local ou `ssh_public_path` e falham em HTTP-only).
  - Derivados (`*.precompiled.css`, `*.min.js`) são compilados/minificados localmente antes (Categoria C ou JS) e empacotados no ZIP do `project:deploy`.
  - No destino, `public_html/dist/` é ressincronizado dentro do próprio `/_api/project/update` (sem CLI online nem SSH), com resumo em `installation.dist` (`criado`, `verificados`, `publicados`, `atualizados`, `inalterados`, `falhas`), conforme a `REQ-306` do Core (biblioteca PHP base que cria e atualiza `dist/`).
- **`dist/.manifest.json`:**
  - **`HTTP 404`** (servidor anterior à `REQ-306`, `dist/` não inicializado): **NUNCA classificar como bloqueio ou risco de JS antigo.** O runtime faz fallback para o controlador `arquivo-estatico`, servindo os arquivos novos de `gestor/` entregues pelo `project:deploy`.
  - **`HTTP 200`** (Labs, SSH ou servidor com `REQ-306`): entrega via `dist/` ativa; valide que o hash (`sha1`)/versão do asset alterado foi atualizado e confira `installation.dist`.

> [!IMPORTANT]
> **Prevenção do Estado Híbrido Pós-Deploy**:
> Na Categoria C, `css:rebuild` recalcula o CSS derivado (`css_precompiled` e `css_compiled`) a partir do HTML real no banco. Na Categoria A, sem alteração das fontes de CSS, `--skip-css` dispensa esta etapa; não force um rebuild separado. Isso preserva a correspondência entre HTML e CSS sem build desnecessário.

---

## 🏷️ Regra #2: Autoridade Declarativa de `devProjects.<id>.local`

Antes de interagir com QUALQUER projeto, o agente DEVE inspecionar o campo `local` do projeto em `dev-environment/data/environment.json`:

```json
{
  "devProjects": {
    "transformamp": {
      "local": false
    },
    "transformamp-local": {
      "local": true
    }
  }
}
```

| Valor de `local` | Significado | Permissões do Agente |
|---|---|---|
| `true` | **Ambiente de teste local** | ✅ Liberdade total: alterar, testar, quebrar, fazer deploy, manipular banco |
| `false` | **Ambiente de produção real** | 🔒 Exige autorização explícita e confirmação do operador humano |

> [!WARNING]
> Projetos existem em pares (ex: `transformamp` / `transformamp-local`, `snapphoton` / `snapphoton-local`). Os comandos de leitura parecem idênticos, mas o **destino do deploy** e o **banco de dados** são diferentes. Sempre verifique `local` antes de qualquer operação destrutiva.

---

## 📊 Regra #3: Fonte da Verdade em Runtime

O runtime do Conn2Flow serve HTML e CSS exclusivamente do **BANCO DE DADOS** (`gestor.php:2782`). O diretório `resources/` é lido diretamente apenas sob `DEVELOPMENT_ENV=true`.

**Ao investigar o comportamento de uma página publicada:**
1. **Primeiro**: Inspecione o banco de dados (tabelas `paginas`, `layouts`, `componentes`).
2. **Depois**: Compare com os arquivos em `resources/` para identificar divergências.
3. **Nunca**: Assuma que o conteúdo em disco é o que está sendo servido ao visitante.

---

## 🔄 Regra #4: Tabela de Equivalência VS Code Tasks ↔ CLI `c2f`

As tarefas definidas em `.vscode/tasks.json` são atalhos visuais para os comandos nativos do Core CLI:

| VS Code Task | Comando CLI Equivalente | Descrição |
|---|---|---|
| 🗃️ Projects - Sync Core → ID | `c2f project:sync-core <id>` | Sincroniza o Core para o espelho do projeto |
| 🗃️ Projects - Update All → ID (alterações do Core no Lab de projeto) | `c2f project:update-all <id>` | 8 etapas: JS → Core → DB → Resources → Files → DB → CSS Rebuild → dist. Na Categoria A, use `--skip-css`. |
| 🚀 Projects - Deploy Project → ID | `c2f project:deploy <id>` | Deploy do projeto para o servidor de destino |
| 📦 Manager - Update All | `c2f manager:update-all` | 6 etapas: JS → Resources → Files → DB → CSS Rebuild → dist; Categoria A usa --skip-css |
| 🎨 Tailwind - Sync Resources | `c2f resources:sync` | Compila recursos e gera `*Data.json` |
| 🧪 Manager - Run Tests | `c2f test:run` | Executa suite de testes automatizados |
| 🗄️ DB - Run Migrations | `c2f db:migrate` | Aplica migrações Phinx pendentes |
| 🗄️ DB - Create Migration | `c2f db:create-migration <name>` | Cria nova migração Phinx |

> [!TIP]
> Ao documentar procedimentos ou instruções para agentes, sempre referencie o **comando CLI** (`c2f ...`) em vez do nome da task do VS Code. O CLI é universal e funciona em qualquer terminal, IDE ou pipeline CI/CD.

---

## ⚡ Regra #5: Execução Sequencial Exclusiva & Proibição de Paralelismo em Lote

> [!CAUTION]
> **Proibição Estrita de Comandos de Compilação em Paralelo**:
> Comandos pesados de compilação, banco de dados ou sincronização em lote (`css:rebuild`, `resources:sync`, `project:update-all`, `manager:update-all`, `db:migrate`) DEVEM ser executados **estritamente de forma sequencial (um por vez)** no mesmo ambiente/container.

**Por que o paralelismo é destrutivo:**
1. **Travamento de Processos PHP**: Múltiplos processos simultâneos disputando banco e I/O travam o container Docker ou deixam conexões pendentes.
2. **Supressão Silenciosa de Warnings/Notices**: Rodar comandos pesados em background ou com redirecionamentos que suprimam `stderr` oculta erros de runtime vitais.
   - *Caso Real Documentado*: O erro `$fontesExtras` sem parâmetro na assinatura do método permaneceu invisível por horas no Core porque o comando rodava em background com buffer suprimido — as `tailwind_sources` nunca eram aplicadas e nada no terminal acusava o warning.

**Diretrizes Mandatórias:**
* **Foreground Obrigatório**: Sempre execute comandos de compilação em foreground direto.
* **Saída Desbufferizada**: Nunca redirecione saídas para descartar `stderr` (`2>&1 > /dev/null`). Permita que notices, warnings e stack traces do PHP sejam visíveis no terminal imediatamente para correções a quente.
* **Ordem Estrita**: Espere um comando terminar com código de saída 0 antes de iniciar o próximo.

---

## 🗑️ Regra #6 — Ciclo dos dados de projeto

**Regra 1..N.** Modele dados estruturados do banco no Sistema de Recursos. Use `project_tables_config.json` com `sync_resources` para tabelas existentes ou registre um novo tipo de recurso. O registro dinâmico aceita de uma a N tabelas e já oferece curadoria, análise de mudanças, rollback e geração de SQL.

- **Sincronizar.** Declare `sync_resources: true` e as sementes em `resources/project_tables_config.json`. A compilação produz `*Data.json` e o pipeline do projeto aplica upsert. Consulte `c2f-resources-system` §5 para os caminhos e o exemplo de portal.
- **Retirar.** Omissão na semente não autoriza exclusão. Só inclua `deletar` após confirmação humana (DEC-136). A diretiva executa exclusão física. Use a `natural_key` completa, com valores de todas as colunas, ou o valor de `pk`.
- **Forçar atualização.** Em `forcar_atualizacao`, indique o registro e mantenha sua versão desejada na semente. Essa ação sobrescreve as proteções `project` e `user_modified` e zera `user_modified` quando a coluna existe. Confira a chave e revise os dados preservados antes de aplicar.

```json
{
  "tabelas": {
    "publisher_pages": {
      "nome": "publisher_pages",
      "deletar": [
        {
          "natural_key": {
            "language": "pt-br",
            "page_id": "artigo-retirado"
          }
        }
      ],
      "forcar_atualizacao": [
        {
          "natural_key": {
            "language": "pt-br",
            "page_id": "artigo-corrigido"
          }
        }
      ]
    }
  }
}
```

**Exceção de último recurso.** Use seeder PHP ou SQL avulso somente se houver evidência de que o dado ou a operação não cabe no Sistema de Recursos, mesmo com um novo tipo de recurso. Na saída e no `batch-YYY.md`, avise explicitamente que o Sistema de Recursos não foi usado, justifique a inviabilidade com a evidência e detalhe o mecanismo usado, incluindo os arquivos ou operações executados.

### 6.1 Páginas Semente (`without_permission`)

Para páginas de template que geram instâncias filhas dinâmicas (ex: semente de produto `store/<id>/`), **remova** a propriedade `without_permission` da semente para que:
- A semente em si não conste no sitemap (não é uma página pública real).
- Apenas as páginas filhas públicas geradas a partir da semente constem no sitemap.

---

## 🧠 Regra #7: Diagnóstico de Estouro de Memória no Deploy via API

O endpoint `/_api/project/update` executa a sincronização de banco com `SELECT *` e `fetchAll`. Em projetos com centenas de páginas, pode ocorrer estouro do `memory_limit` padrão de 128 MB, gerando HTTP 500 sem corpo descritivo.

### Diagnóstico Obrigatório

Diante de HTTP 500 no deploy via API:

1. Inspecionar log da sessão e depois access log do Nginx (código HTTP, bytes e horário).
2. Correlacionar `conn2flow-gestor/logs/php-error.log` no mesmo horário; buscar `Allowed memory size of ... bytes exhausted` somente como hipótese a confirmar.
3. Conferir banco SQL após os logs. O endpoint do Core foi ajustado para invocar `api_memoria_minima('1024M')`; não concluir falta de memória só pelo HTTP 500.

```bash
# Via SSH — verificar últimas linhas do log de erro
ssh usuario@host "tail -50 /path/to/conn2flow-gestor/logs/php-error.log"
```

> [!TIP]
> Se o estouro persistir, considere aumentar o `memory_limit` no `.htaccess` ou `php.ini` do servidor, ou otimizar as queries de sincronização para usar cursores em vez de `fetchAll`.

---

## 🧭 Regra #8: Alterações do Core no Lab de um projeto — `project:update-all <id>` (8 etapas)

Use o comando quando o lote alterar o Core e precisar de sincronização ou validação no Lab de um projeto (`local: true`), com ou sem mudanças no projeto. Na Categoria A, execute `./c2f project:update-all <id> --skip-css`. Alterações exclusivamente de projeto exigem `./c2f project:deploy <id>`.

A sequência de `ProjectUpdateAllCommand.php` tem **oito** etapas. Use esta lista ao ler o log:

1. Minificando JavaScript de autoria
2. Sincronizando Core
3. Atualizando Banco de Dados (dados do core)
4. Sincronizando Recursos (compilação do projeto: Tailwind por recurso e `*Data.json`)
5. Sincronizando Arquivos
6. Validação Final do Banco (dados do projeto)
7. Regenerando CSS derivado
8. Publicando assets estáticos em `dist/`

Para rodar só a compilação do projeto: `c2f project:sync-resources <id>`.

---

## 🔎 Regra #9: Saída 0 não prova que o conteúdo chegou

Caso real (2026-10-01): pipeline com saída 0, `publisher_pages` com 76 atualizações e `paginas` com zero. A gravação do `PaginasData.json` tinha falhado em silêncio (arquivo bloqueado numa pasta sincronizada). O core passou a interromper a compilação nesse caso, mas a conferência continua obrigatória.

Depois de publicar uma mudança de conteúdo, confira **três pontos**, nesta ordem:

1. **O dado compilado**: `grep` do texto novo em `gestor/db/data/PaginasData.json` do projeto. O arquivo de recurso (`resources/.../pagina.html`) estar certo não basta.
2. **O log do banco**: a linha `SYNC_FIM tabela=<tabela> +i ~u =s` da etapa 5. `~0` numa tabela que você alterou é sinal de problema.
3. **A página no ar**: o texto novo na resposta HTTP. Teste que compara só o título não percebe um corpo antigo.

`SKIP_NO_CHECKSUM_CHANGE tabela=<t>` significa que a tabela nem foi comparada. Para exercitar uma regra de sincronização que mudou:

```bash
bash ai-workspace/en/scripts/dev-environment/updates-manager-database.sh --project <id> --tables <tabela> --force-all
```

---

## 🚦 Regra #10: Um deploy por vez no mesmo ambiente

O pipeline por SSH não tem trava. Dois agentes publicando no mesmo ambiente geram respostas 500/503 passageiras e validações falsas.

- Antes de publicar e antes de validar, confira se o ambiente está ocioso: data de modificação do log `logs/atualizacoes-bd-<data>.log` e da pasta `resources/` no destino. Menos de dois minutos: espere.
- Falha 500/503 intermitente numa rota que respondia 200 é, antes de tudo, sinal de deploy concorrente. Repita com o ambiente ocioso antes de investigar o código.
- Árvore compartilhada com lote de outro agente em andamento não é origem de pipeline: o trabalho inacabado dele vai junto. Preserve a origem e coordene os agentes; uma worktree só é admitida com concorrência comprovada, registro e consulta humana em caso de dúvida.

---

### Branch local de integração com conferência de hash

1. Para consolidar ou validar entregas sem misturar alterações da árvore de trabalho, crie ou atualize uma branch local de integração a partir da base remota verificada (`git fetch origin`).
2. Registre e confira os hashes (`git rev-parse HEAD`, `git rev-parse origin/main` e o hash do commit aprovado) antes e depois da integração.
3. Só avance para `git push` ou deploy depois de confirmar que o `HEAD` da integração é exatamente o hash esperado, sem commits estranhos nem alterações sujas fora do escopo.

## 🧱 Regra #11: Regras de dados do sincronizador

- `insert_only` vale para as estratégias `pk` e `natural_key`. Ao mudar a estratégia de uma tabela no contrato, confira que as proteções existem no ramo novo de `sincronizarTabela()`.
- **Retirada por dono (DEC-136)**: o que o dono deixa de entregar vira choque `retirado`, mantido até confirmação humana. Com retirada confirmada, tabelas sem `status` sofrem DELETE físico e exigem dump para recuperação. Fonte incompleta gera retiradas indevidas para análise; nunca a publique nem confirme essas retiradas automaticamente.
- **Semente ausente no projeto.** `DYNAMIC_SKIP_PROJETO_SEM_SEMENTE` indica semente ausente no projeto para uma tabela do `tables_config.json` global do Core. Esse ramo preserva o `*Data.json` existente. Para dados que o projeto precisa fornecer, semeie a tabela no próprio projeto via `project_tables_config.json` e `sync_resources` (Regra #6).
- O pipeline de projeto roda **sem backup** das tabelas. Antes de validar regra de dados num ambiente, fotografe as tabelas envolvidas (uma consulta de leitura salva em arquivo) e compare depois.

Nota de autoria: na via cirúrgica Core/banco, --core-resources preserva o dono das sementes do Core. Dados e recursos próprios do projeto exigem sua sincronização específica; não use essa flag para transferir autoria.

## REQ-077 — Pipeline, worktrees e preservação (DEC-136)

- Na rotina de alterações exclusivamente de projeto, use `./c2f project:deploy <id>`. Nessa rotina, `project:update-all` é proibido. Para sincronizar e validar alterações do Core no Lab de um projeto (`local: true`), use `./c2f project:update-all <id>` tanto em lote misto quanto em lote só de Core. Para atualizar o sistema/manager isolado, use `./c2f manager:update-all`. Na Categoria A, acrescente `--skip-css` aos comandos update-all.
- Antes de deploy, confira `git branch --show-current` e `git status --short` na origem; não publique trabalho alheio/inacabado. Confira o destino e sua autorização. Categoria B (skills/documentação/testes/memória): somente checks locais, sem deploy. Execução sequencial, foreground, logs e locks continuam obrigatórios.
- Worktrees por conveniência são proibidas. Só criar com concorrência multi-agente comprovada no mesmo repositório; em dúvida, consultar o humano antes. Registre raiz original, caminho temporário e concorrência na requisição e lote. Ao concluir/homologar, audite trabalho único, integração na main e junctions, então `git worktree remove <caminho>` e `git worktree prune`. Nunca use força para destruir trabalho não integrado; preserve e reporte impedimentos.
- DEC-136: manter por padrão; nada é removido (arquivo, `status='D'`, `DELETE`) sem confirmação explícita do operador humano. Retirada vira choque pendente; `--confirmar-retirada` só quando pedido pelo operador. Fonte incompleta não autoriza retirada.

## REP-002 — manifesto e diagnóstico

`project:sync-core` e `sync-files` no Lab gravam fora do manifesto e podem produzir choques falsos. Prefira deploy/release; reconciliação em massa requer simulação e autorização humana. Não use essa via como atalho de rotina.
“Falha <etapa>” é falha HTTP: log da sessão → access log do Nginx (código e bytes) → `php-error.log` no horário → banco SQL. Hipóteses de timeout/memória/sessão exigem evidência.

Nota REQ-077: `--skip-css` refere-se aos comandos que a implementam (`manager:update-all` e à exceção `project:update-all`). O wrapper `ProjectDeployCommand.php` repassa somente projeto e `--contents`; não prescreva essa flag a `project:deploy`.
