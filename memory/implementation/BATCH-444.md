---
id: "BATCH-444"
req: "REQ-434"
title: "CLI com destino confirmado, acessos da Equipe e da conta social, e polimentos do dev1"
status: "implemented-pending-homologation"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Onda 7 no Core: CLI, conta social, suspensão na Equipe e três polimentos; publicada só no dev1."
---

# BATCH-444 — REQ-434: Onda 7 de Sistema, Core

**Implementado, revisado e publicado só em `dev1-conn2flow.local`, em 23/12/2026.** Falta a homologação humana. A tela e a suspensão da Equipe não foram provadas no dev1.

Parte Core da REQ-433 (BATCH-443). A parte do Site é o BATCH-273 do `conn2flow-site`.

## Commits

| Commit | Conteúdo |
| --- | --- |
| `4af721b0f` | CLI, inventário e documentação |
| `f9c8d7b64` | Perfil, Equipe e Usuários |
| `d52acccf7` | Três polimentos |
| `502b356cc` | Arquivos gerados |
| `367b54539` | Correção de um teste da REQ-431 |

Sem push e sem merge.

## O que muda

**Linha de comando**

- `project:sync-files`, `project:sync-db` e `project:sync-hooks` recusam destino SSH sem `local: true` booleano. Para seguir, é preciso `--confirmar-remoto`.
- A mesma regra vale na escolha de transporte do Core, no `css:rebuild` e nos comandos `admin:*`.
- `plugin:release` não passa mais pelo `cmd.exe`. O tipo aceita só `private` ou `public`. O script de plugin não tem modo manual: pedir `manual` é recusado.
- `admin:inventory` passa a ler `classe_administrativa` do manifesto do módulo. Isso não estava no texto da REQ-434 e era necessário para o aceite de zero módulos sem classe. A chave não muda permissão.

**Conta social**

- Vincular pede a senha confirmada há no máximo 300 segundos (padrão, ajustável por `USUARIO_AUTORIZACAO_LIFETIME`). A confirmação é conferida no início e no retorno do provedor.
- Conta sem senha própria é levada a `forgot-password/` para criar uma.
- **Falha antiga corrigida**, achada pelo revisor R2: o login social casava a conta pelo e-mail sem exigir que o provedor o tivesse verificado.

**Equipe**

- Suspender um membro encerra, numa transação, as sessões, o acesso do aplicativo, o canal distribuído e as chaves de API. O vínculo administrativo também cai.
- Reativar não devolve nenhum deles.

**Polimentos**

- A prévia de perfil não gera mais o aviso PHP de chave indefinida.
- Os quatro rótulos de ícone de Módulos aparecem em inglês.
- O botão da Biblioteca, em Perfil, não transborda mais.

## Revisão independente

R2 aprovou a parte Core na segunda passada.

## Testes

Regressão no Linux, antes da publicação:

| Suíte | Resultado |
| --- | --- |
| PHPUnit Core | 3799: 3658 passaram, 135 pulados, 6 falhas |
| MariaDB Core | 277 de 277 |
| Vitest Core | 1537 de 1537 |

- **Cinco falhas são antigas, dos testes:** `LoginSocialReq322Test` (1) e `Req173FormsWidgetFragmentosTest` (4) chamam `bibliotecas/modelo.php` sem carregá-la.
- **Uma era nova, por defeito do teste:** em `MemoryIndexerInboxReq423Test`, o `markTestSkipped` dentro do `try` virava falha no Linux. Corrigida em `367b54539`; só esse arquivo foi repetido e passou.
- Nessa repetição, `FormsWidgetFieldTypesTest` rodou isolado e mostrou 6 erros antigos, do mesmo tipo. Na suíte completa ele passa porque outro arquivo carrega a biblioteca antes. Isso não conta como correção.
- Dos 135 pulados, 20 só existem no Windows (`PluginReleaseReq434Test` e `ReleaseManualModeReq423Test`). Rodados no Windows em 23/12: 12 de 12 e 46 de 46.
- Testes novos: `PluginReleaseReq434Test`, `PerfilVinculoSocialReq434Test`, `EquipeSuspensaoReq434IntegracaoTest`, `PreviaPerfilReq434IntegracaoTest` e `ModulosRotulosReq434Test`.

## Publicação no dev1

- Às 18:02 de 23/12, Core e Site. Às 18:36, só o Site (BATCH-273). Caminho: `manager:update-all` e `project:deploy`.
- Backups `/root/req433-dev1/pre-20261223-174245` e `/root/req433-dev1/pre-20261223-183411`, com a restauração ensaiada.
- `admin:inventory`: 53 módulos sem classe antes, 0 depois.
- Modo `observacao` e política de segundo fator desligada, como antes. Nenhum erro PHP novo nos logs.
- `conn2flow.local`, `distribuido-conn2flow.local`, `dev2-conn2flow.local` e `v3.1-conn2flow.local` ficaram iguais entre a foto tirada logo antes e a de depois.
- Dados gerados: nada foi retirado em relação ao que já estava no dev1.
- Botão da Biblioteca medido no dev1 a 1280 e 393 px, em pt-br e en: 0 px além da tela e da caixa.

## Não provado

- Tela Equipe e suspensão de membro no dev1. Exige gravar cota e contas; fica para a homologação. As capturas `equipe-*` da conferência mostram o Dashboard e não valem como prova.
- Vincular conta social com provedor real.
- Se a Meta garante que o e-mail enviado é verificado.

## Fora do escopo, para decidir

- Redefinir a senha ou trocar o e-mail de um membro não encerra o aplicativo nem as chaves de API.
- `.vscode/tasks.json` chama scripts de sincronização que não passam pela confirmação de destino.
- `plugin:commit` monta um caminho com o tipo sem lista fechada.
- Há textos em português nas telas em inglês de Perfis.

## Pendências

- Homologação humana. Roteiro em `conn2flow/memory/PENDENCIAS-HUMANAS-SISTEMA.md`.
- Relatório da onda em `conn2flow/memory/implementation/BATCH-443.md`.
