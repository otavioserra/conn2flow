---
id: "BATCH-323"
title: "REQ-314 — Pipeline do Core com transporte automático, sem dependência de Docker"
status: "implemented-pending-homologation"
date: "2026-12-01"
author: "executor"
target_repo: "conn2flow"
request: "REQ-314"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "manager:update-all escolhe SSH, Docker ativo ou API, com --target e --build-only."
summary_medium: "PHPUnit 2.147 verde em LF. Pipeline completo no conn2flow-site-distribuido-lab por SSH, segunda rodada idempotente.\nAPI validada em dry-run. Revisão do Macro-Arquiteto e homologação humana pendentes."
---

# BATCH-323 — REQ-314

- **Repositório e raiz** `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`.
- **Branch** `feat/req-314-pipeline-core-transporte-sem-docker`, criada de `main` (`1ba23895`), sem push.
- **Worktree** `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req314`. Concorrência comprovada: a raiz original estava em `fix/req-313-editbar-offset-e-topbar-tailwind` com 272 caminhos não commitados da REQ-313. Trocar de branch ali carregaria o trabalho alheio, e o pipeline o publicaria no Lab. A worktree é removida ao fim do lote (recibo no handoff).
- **Briefing** [REQ-314](../human-requests/req-314.md).

## Live Todo List

- [x] Ler requisição e skills, criar branch e worktree.
- [x] Resolvedor de transporte, `--target`, `--transport` e `--build-only`.
- [x] Scripts: caminhos do Windows, Docker condicional, recursos sem recompilação duplicada.
- [x] PHPUnit e validação real de build, SSH e API (dry-run).
- [x] Ajuda dos comandos, referência bilíngue do CLI e registros MDD.
- [x] Publicação em `conn2flow-site-local` e nova execução no Lab com a main integrada.
- [x] Revisão do Macro-Arquiteto aprovada.
- [ ] Homologação humana.

## Rodada 1 — alterações

| Ponto | Arquivo | Comportamento |
| --- | --- | --- |
| Resolução | `cli/src/Support/CoreTransportResolver.php` | `auto` = SSH, Docker ativo, API. Alvo: `--target`/`--project`, `devEnvironment.projectTarget` e o próprio `devEnvironment` (id reservado `__core__`). |
| Flags e API | `cli/src/Support/UsesCoreTransport.php` | Comum a `manager:update-all`, `manager:sync-files` e `db:update`. A API reutiliza `update:core --wait`. |
| Trava e manutenção | `cli/src/Support/GuardsDeployTarget.php` | Código do `project:update-all` movido para um trait. O pipeline do Core por SSH usa a mesma trava por destino e a mesma tela de manutenção. |
| `dist/` | `assets:publish --instalado` | Publica dentro da VM a partir da árvore instalada. Não leva ao site a árvore de autoria do projeto. |
| Arquivos | `sync-core-to-project.sh --core-only` | Compara por conteúdo e preserva os arquivos que o projeto sobrepõe. `db/data` continua sendo o do Core, lido pela etapa de banco com dono `core`. |
| Caminhos | `lib/project-transport.sh` | `C:/` e `C:\` viram `/c/`; o cwRsync também é detectado no rsync local. |
| Banco | `updates-manager-database.sh` | `EXECUTION_MODE` sem valor presumido. Docker só com o contêiner ativo; `devEnvironment.deploy_mode` aceita `ssh` e `local`. |

### Decisões de segurança para revisão

1. **Remoto nunca é implícito.** O `environment.json` atual tem `projectTarget: snapphoton-dev` (`local: false`, com token). Seguir o fallback ao pé da letra faria `manager:update-all` sem argumentos atualizar um servidor remoto. Alvo que não é `local: true` exige `--confirmar-remoto`; sem ele, o implícito é ignorado com o motivo no log e o explícito é recusado antes do build.
2. **Sem transporte.** Build concluído e saída 0. Com `--target` ou `--transport` explícito, saída 1, para quem pediu não concluir que publicou.
3. **SSH configurado e inacessível falha.** Não troca de canal: a API instalaria uma release, e não esta árvore.
4. **API não recebe arquivos.** O endpoint não aceita envio de pacote. `--local-artifact` usa o pacote já presente no servidor. Enviar o build local exigiria mudança no endpoint, fora do escopo.

## Rodada 1 — evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit completo, export LF com `OPENSSL_CONF` | 2.147 testes, 23.009 asserções, zero falhas, 11 ignorados. Entre as execuções da versão final, uma teve falha intermitente em `AtualizacoesManifestoIntegracaoTest` (código não tocado); três repetições isoladas e a execução completa seguinte passaram. |
| `CoreTransportReq314Test.php` | Matriz de 16 casos, recusas, `--build-only`, `--dry-run`, API, sete caminhos e execução real do shell. Pegou um defeito do próprio lote (motivos perdidos por captura por valor), corrigido. |
| `tests/Unit/Shell/core-resource-owner.sh` | Aprovado. |
| `./c2f manager:update-all --build-only` | Saída 0 em 63 s, sem Docker. |
| `./c2f manager:update-all --target=conn2flow-site-distribuido-lab` | Saída 0 em 33 s por SSH. Arquivos, banco (`+2 ~1 =5007`, zero órfãos), CSS e `dist/` (478 verificados, 57 atualizados, 0 falhas). |
| Segunda execução com `--skip-css` | Saída 0 em 12 s. Banco `+0 ~0`, `dist/` com 478 inalterados. |
| Antes e depois no alvo | Usuários, senhas, perfis, permissões (47), módulos (112), variáveis (5.502) e hooks (22) iguais. Quatro arquivos sobrepostos pelo projeto idênticos ao backup. Dono correto em todos os arquivos, manutenção desligada. `/` 200, `/signin/` e `/dashboard/` 302. |
| `./c2f manager:sync-files --target=snapphoton-local --transport=api --tag=gestor-v3.0.21 --dry-run` | Saída 0, run `run-20261201-161202-eb80f9`. |
| Recusas reais | `--target=snapphoton-dev` e `--target=conn2flow-site-temp`: saída 1 antes do build. `manager:sync-files` e `db:update` sem alvo: diagnóstico completo e saída 1, sem erro de `conn2flow-app`. |

Os derivados gerados pelo build na worktree (hashes e CSS, por fim de linha) foram descartados: não fazem parte do lote.

## Achados fora do escopo

- A etapa de banco inseriu a página `instalacao-sucesso` (pt-br e en) no alvo. É semente do Core que a instalação retira após o uso; qualquer atualização com esse `PaginasData.json` a repõe. Nada foi apagado (DEC-136).
- O dry-run da API regravou `controladores/atualizacoes/atualizacoes-sistema.php` no destino. O bootstrap copia o atualizador antes de simular. O conteúdo (SHA-1 `d4a7c3e0…`) é o mesmo da 3.0.19 e da 3.0.21.
- `resources:sync` sem `PUBLIC_PATH` imprime ERROR e WARNING de `dist/` mesmo com `--opcional`: passa a opção como nome do script e o `Input` a descarta. Não altera a saída 0.
- `c2f-teste.local` (`project-test`) não existe mais no Lab, mas segue no `environment.json`.

## Relatório para o AI Workspace

1. **Contexto**: `conn2flow`, REQ-314 / BATCH-323, CLI e scripts de pipeline.
2. **Dificuldades**: árvore compartilhada ocupada; `projectTarget` remoto; alvos do Lab com projeto sobre o Core.
3. **Lacunas**: `c2f-project-pipeline-and-tasks` não descreve o que acontece com os arquivos do projeto quando só o Core é publicado.
4. **Solução medida**: `--core-only`, `--instalado` e a tabela de evidências acima.
5. **Sugestões**: documentar `--target`, `--transport`, `--build-only` e `--confirmar-remoto`; avisar que `projectTarget` pode ser remoto; avisar que o dry-run da API regrava o atualizador.

## Handoff ao Macro-Arquiteto

- **Projeto e raiz** `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`.
- **REQ, lote e branch** REQ-314, BATCH-323, `feat/req-314-pipeline-core-transporte-sem-docker`.
- **Topologia e autonomia** `dupla` / `autonomo_monitorado`.
- **Continuidade** Revisar o diff e as quatro decisões de segurança. Na integração, unir `CURRENT.md`, `BATCH-INDEX.md`, `VALIDATION-CHECKLIST.md` e os índices com os registros da REQ-313, que estão sem commit na raiz original, e rodar `memory:index`. Depois, com o ambiente livre, executar `./c2f manager:update-all --target=conn2flow-site-local`.
- **Retorno no Lab** Backup de arquivos e banco anterior à publicação em `/home/otavio/req314/distribuido-conn2flow.local/` (acesso restrito ao usuário do Lab).
- **Pendente** Homologação humana.

## Rodada 2 — consolidação e atualização dos alvos

A REQ-314 foi integrada à `main` local em `c4836ac5`. As seis etapas dos dois pipelines SSH passaram a partir desse commit. Durações, resultados, ressalvas e roteiros de homologação constam no [recibo conjunto do BATCH-322](BATCH-322.md#rodada-2--recibo-de-consolidação-e-atualização).
