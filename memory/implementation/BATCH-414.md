---
id: "BATCH-414"
req: "REQ-404"
title: "Ambiente e autorização de publicação por PAT"
status: "approved-with-notes"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-414 — REQ-404: quem concede publicação pela API

Executor B da Onda 2 (BATCH-412). Modelo: Opus 5.6. Sem commit, deploy, Lab ou PAT real. Homologação humana pendente.

## Antes e depois

| Situação | Antes (fotografia da onda) | Depois |
| --- | --- | --- |
| Quem só tem o módulo Ambiente autoriza o próprio perfil (P1) | gravava, sem senha | 403 `FORBIDDEN`; exige a operação `gerenciar-publicacao-api` |
| Administrador fora da lista autoriza a si mesmo, pelo id ou pelo equivalente em outro idioma | gravava | 403 `AUTOCONCESSAO` |
| Conceder ou retirar sem publicar | gravava | 403 `NAO_PUBLICADOR` |
| Nenhum publicador efetivo | a tela abria o acesso | 403 `SEM_PUBLICADOR`; a tela explica o caminho pelo servidor |
| Retirar o último publicador, sobrando perfil sem conta ativa (P2) | gravava | 409 `ULTIMO_PUBLICADOR` |
| Duas gravações simultâneas ou aba antiga (P3) | a última desfazia a outra | 409 `FORMULARIO_OBSOLETO` |
| Número da lista que não é de administrador (V10) | invisível | "Confira estes perfis", sem correção automática |
| PAT de perfil desativado | aceito | 401 |
| PAT emitido antes da concessão do perfil | passava a publicar | 403; é preciso emitir outro |

Toda recusa deixa o `.env` byte a byte igual, inclusive os outros campos do mesmo Salvar.

## Desenho

- `gestor/bibliotecas/autoridade-administrativa.php`: decisão única (`autoridade_publicacao_decidir`), itens sensíveis, administrador e publicador efetivos, `autoridade_executar` (trava, transação, reconferência), versão do formulário, inventário e auditoria. Contrato para 405 a 408: `C:/Users/otavi/c2f-onda2/contrato-autoridade.md`.
- Trava: `GET_LOCK` por banco e transação aberta depois dela (MariaDB); `BEGIN IMMEDIATE` (SQLite). O `.env` é relido e conferido com o arquivo travado (`ambiente_env_gravar(..., $sobTrava)`).
- Extensão: filtros `publicacao.decidir` e `itens-sensiveis`. Retorno inválido recusa ou volta à lista do Core. Autoconcessão não é liberável por filtro.
- `AUTH_API_PROFILES_PAT_CUTOFF` (`perfil:último id de PAT`) nasce só em uma concessão. Sem a chave, quem já publica não muda. Valor ilegível fecha a publicação. Desde a revisão da REQ-405, aceita também `u<conta>:último id`, gravado quando a conta muda para um perfil que publica; vale o maior dos dois limites.
- Administrador efetivo: se ninguém atende à definição completa, vale a continuidade: entre quem tem Usuários e Perfis, só as contas de conjunto sensível maximal. Módulo sensível da lista do Core só conta se existir na instalação; o acrescentado pelo projeto conta sempre. Ver BATCH-415.
- Auditoria em `log_disco('autoridade-administrativa')`: ação, motivo, operador e ids de perfis.
- Sem migration e sem número fixo de perfil.

## Arquivos

Novos: `gestor/bibliotecas/autoridade-administrativa.php`, `tests/Fixtures/AutoridadeProcesso.php`, `tests/Integration/AutoridadeAdministrativaReq404IntegracaoTest.php`, `tests/Integration/AmbientePublicacaoReq404IntegracaoTest.php`.

Alterados: `gestor/bibliotecas/{ambiente-env,usuario}.php`; `gestor/modulos/admin-environment/` (`.php`, `.js`, `.json` 1.0.19, página pt-br e en); `gestor/modulos/perfil-usuario/perfil-usuario.php` (emissão exige conta e perfil ativos); `gestor/resources/{pt-br,en}/module_operations.json`; `gestor/resources/user_profiles_modules_operations.json`; guia `replace-oauth-with-pat.md` pt-br e en; testes `AmbientePerfisApiReq391*`, `AmbienteSegredosReq378IntegracaoTest`, `Req203LanguageAgnosticResourcesTest`, `admin-environment-perfis-api-req391.test.js` e fixture `CadastroHttpIsolado`.

`api.php` não precisou mudar: a rota já usa `usuario_api_rota_privilegiada_autorizada()`.

Testes da REQ-391 ajustados porque o contrato mudou: o pedido leva versão e senha, o operador precisa publicar, e a chave anterior à concessão não publica.

## Provas

| Prova | Resultado |
| --- | --- |
| Os 8 testes HTTP novos contra a fotografia anterior | 8 reprovam: em 6 a gravação indevida responde 200 `success`; PAT e emissão com perfil desativado eram aceitos |
| Os mesmos 8 no código atual (roteador real, SQLite) | 8 passam, 108 asserções |
| Biblioteca com banco e `.env` reais, dois processos simultâneos, SQLite no Windows | 9 passam |
| A mesma classe no MariaDB 11.8.8 (Linux, PHP 8.5.12, banco descartável já removido) | 17 passam (8 em MariaDB, 9 em SQLite), 268 asserções |
| 11 mutações da biblioteca (sem trava, sem recontagem, sem versão, sem corte etc.) em cópia | 11 reprovadas |
| Vizinhos PHP: Ambiente, cadastro, convite, autoridade | 234 testes, 0 falhas, 9 pulados |
| Vizinhos PHP: perfil, usuário, API, OAuth, escopos, distribuído, docs, recursos | 1244 testes, 5 pulados, 2 falhas: `Req203` (contagem de concessões, 7 para 8, corrigida e repetida com sucesso) e `DemoWasmBundleTest` (abaixo) |
| Vitest do Ambiente | 8 arquivos, 55 testes, 0 falhas |

`DemoWasmBundleTest::testCliBuildPublishesOnlyApprovedBytesAndGeneratedPublicResources` para em `bibliotecas/2fa.php`, alterado pelo lote 406. A allowlist é derivado: também vai pedir os arquivos deste lote.

Comandos: `php vendor/bin/phpunit -c phpunit.xml --filter '<classe>'`; MariaDB com `C2F_TEST_MARIADB='host;usuario;senha;banco'` (nome iniciado por `c2f_onda2_`); `npx vitest run tests/Unit/JS/admin-environment*`.

## Limites

- Sem navegador real, Lab ou suíte completa. Os testes HTTP rodam em SQLite.
- Os testes semeiam a operação e os textos novos a partir de `resources/` até a compilação de `db/data`.
- `AUTH_API_ALLOWED_PROFILES` definido como variável do processo, fora do `.env`, venceria o arquivo; a tela só conhece o arquivo.
- Contas e perfis passaram a usar a trava na REQ-405 (BATCH-415).
- PAT com escopos de leitura e escrita continua sem exigir a lista, para não interromper integrações.

## Pendências

- [x] Revisão independente (R4): PAT aprovado; ressalvas da biblioteca corrigidas no BATCH-415.
- [x] Tela da publicação no Ambiente: aprovada pela revisão independente (R5), junto da REQ-407. O texto para "ninguém em uso tem a operação" está no BATCH-417.
- [x] Conferência das correções da biblioteca pelo revisor (N1, N2 e B4): registrada no BATCH-415.
- [x] Parecer final: 404 e V9 aprovadas. As ressalvas R1 a R4 são da 405 e estão no BATCH-415.
- [x] Derivados gerados e gravados no fechamento (BATCH-413, 22/12): 13 arquivos, conferidos contra os testados. `schema-metadata` e `ModulosData` não mudam.
- [x] As três arbitragens propostas foram aceitas pelo coordenador da onda. O efeito da segunda vai ao operador, na linha abaixo.
- [ ] Decisão do operador: instalação em português com a lista padrão `1` deixa o administrador (`#3`) fora; o ajuste inicial é no `.env`.
- [ ] Homologação humana.
