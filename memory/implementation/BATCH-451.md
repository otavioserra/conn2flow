---
id: "BATCH-451"
req: "REQ-441"
title: "Absorção do hotfix da REQ-438: auditoria e testes"
status: "implemented-pending-homologation"
date: "2026-12-26"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "triade"
autonomy: "autonomo_monitorado"
summary_short: "Auditoria dos commits 2e9d13daa, 92d58c3e6 e 80d4c243f: código já coberto pela REQ-438/439; entraram quatro reforços de teste e a nota do changelog."
---

# BATCH-451: absorção do hotfix da REQ-438

[REQ-441](../human-requests/req-441.md). Base: `b3bce8172`. Nenhum arquivo de `gestor/` ou `cli/` mudou.

## 1. Auditoria

A = igual; B = coberto de outra forma; C = faltava.

| Commit | Trecho | Situação | Onde está ou o que foi feito |
| --- | --- | --- | --- |
| `2e9d13daa` | `gestor.php` (biblioteca): escape em leitura e gravação, `gestor_variavel_id_valido()` | A | Mesmas funções; a REQ-439 somou a regra de origem |
| `2e9d13daa` | Troca de `[` em `admin-topbar`, `interface`, `gestor/gestor.php`, `dashboard`, `equipe`, `forms-submissions`, `pages-index`, `perfil-usuario`, `usuarios`, `usuarios-perfis` | B | `gestor_texto_html()`; no texto do histórico, `gestor_texto_sem_marcador()` |
| `2e9d13daa` | Dado livre preenchido por último (`equipe`, chaves de API, busca) | A | Mesma ordem |
| `2e9d13daa` | Aviso em `/signin-2fa/` | A | `interface_assets_incluir()` na tela |
| `2e9d13daa` | Aviso em `/oauth-authenticate-2fa/` | B | Não se aplica: a REQ-375 encerrou a rota (`oauth-canais.php`) |
| `2e9d13daa` | Referência da biblioteca, pt-br e en | B | Texto atualizado pela REQ-439, com o mesmo aviso sobre valor cru |
| `2e9d13daa` | Changelogs | B | Já havia as notas; a frase em inglês não citava a gravação e foi completada |
| `2e9d13daa` | Testes e fixture, menos o caso da linha seguinte | B | Presentes, na versão da integração; o E2E da rota OAuth não se aplica, porque a rota foi encerrada |
| `2e9d13daa` | E2E das tentativas esgotadas em `/signin-2fa/` | **C** | A primeira auditoria não viu a falta; a revisão apontou (B1). Incluído nos fluxos comum e de administrador, pt-br e en, 1280 e 393 px |
| `92d58c3e6` | Sete hashes da `demo-wasm.allowlist` | B | Os do hotfix são de outra versão dos arquivos. Conferidos os atuais: 1.532 entradas, nenhuma diferente |
| `80d4c243f` | Query string em `perfil_usuario_area_restrita()` e `perfil_usuario_validar_usuario()` | A | `perfil_usuario_html($queryString)` nas duas, desde a REQ-439 |
| `80d4c243f` | Changelog: query string como texto | B | Nota da REQ-439 |
| `80d4c243f` | Changelog: `gestor_variaveis_alterar()` recebe o valor cru | **C** | Incluído em pt-br e en |
| `80d4c243f` | E2E da query string (visitante e conta comum, pt-br e en) | **C** | Incluído. `TextoPaginaReq439Test` cobria só por função, sem navegador nem rota real |
| `80d4c243f` | E2E do marcador com aspas que se juntam no SQL | **C** | Somado ao caso que já existia, com a conferência no editor |
| `80d4c243f` | Integração: textos com aspas que formam um id existente | **C** | Somados à lista atual; os casos anteriores ficaram |

## 2. Arquivos

- Testes: `tests/E2E/req438-marcador-em-dado.spec.js`, `tests/E2E/req438-aviso-segundo-fator.spec.js`, `tests/Integration/VariaveisEscapeReq438IntegracaoTest.php`.
- Documentos: `CHANGELOG.md`, `CHANGELOG-PT-BR.md` e `memory/`.
- Sem mudança em recurso, JS, CSS ou banco: nenhuma versão a subir.

## 3. Validação

| Teste | Resultado |
| --- | --- |
| E2E `req438-*` no Windows, Chromium headless, depois da revisão | 28 de 28 (eram 20; entraram 8 de tentativas esgotadas) |
| E2E com as proteções retiradas de propósito | Os 3 casos rodados falham (query string, duas contas; marcador no SQL) |
| PHPUnit da REQ-438 e da REQ-439 (Linux) | 105 testes: 91 passam, 14 pulados por pedir MariaDB |
| Os mesmos em MariaDB descartável | 23 de 23 |
| PHPUnit e MariaDB com as proteções retiradas | 6 e 9 falhas, como esperado |
| Regressão: PHPUnit do Core | 4.615 testes: 4.451 passam, 164 pulados, nenhuma falha |
| Regressão: MariaDB do Core | 325 de 325 |
| Regressão: Vitest do Core | 2.122 testes: 2.120 passam, 2 pulados, nenhuma falha |

São dois pulados a mais que no BATCH-450 (162): `AssetsDistReq028Test` e `PainelTailwindDriftReq225Test` têm um caso cada que pede o Site ao lado do Core, e esta rodada foi só do Core. Dos 164, 24 não rodaram em nenhuma suíte: esses 2 e 22 de `PluginReleaseReq434Test` e `ReleaseManualModeReq423Test`.

A regressão rodou no Linux (PHP 8.5.14) sobre uma cópia da base com os cinco arquivos deste lote. "Proteções retiradas" é uma alteração temporária: escape do id e validação do id em `gestor_variaveis_globais()` e escape da query string. O código voltou ao original e foi conferido.

A lista do Demo foi conferida por script com a mesma regra de `DemoWasmBundle::readPublicFile()` e pelo `DemoWasmBundleTest`, dentro da regressão.

## 4. Revisão independente

Aprovado com ressalvas, sem achado crítico, alto ou médio: [REV-004](../human-reviews/rev-004.md). Correções feitas depois do parecer, só em testes e documentos:

- **B1**: caso das tentativas esgotadas reposto. Da primeira à quarta recusa a tela continua em `/signin-2fa/`; na quinta o login recomeça em `/signin/` com o motivo à vista, o desafio deixa de valer e a pessoa entra depois com o código certo. No código, `interface_alerta()` vem antes do redirecionamento nos dois fluxos. Com o aviso movido para depois do teste de esgotamento, os 8 casos novos falham e os outros 11 do arquivo passam.
- **B2**: ficha criada e indexada.
- **B3**: o caso "variável de módulo" da query string usava uma variável que a regra de origem já recusa. Agora usa uma do próprio `perfil-usuario`, que a página pode ler. Sem o escape, ele falha nas duas rotas e nos dois idiomas.
- **B4**: sem ação neste lote; ver pendências.

As mutações rodaram numa cópia temporária fora do repositório, já apagada. PHPUnit, MariaDB e Vitest não foram repetidos: depois deles só mudaram os dois arquivos do Playwright e documentos.

## 5. Pendências

- Homologação humana.
- Conferência humana no dev1, depois da publicação: abrir `/restrict-area/` e `/validate-user/` com uma query string e confirmar que o destino após a senha é o mesmo do pedido.
- Os três commits continuam fora da `main` e não são ancestrais desta branch. Se o hotfix entrar na `main` antes da integração, a união terá conflito nos mesmos arquivos: vale a versão desta branch, e a `demo-wasm.allowlist` deve ser conferida de novo.
- A sobra de escopo achada na revisão (B1) foi fechada neste lote, e não há outra conhecida; o BL-181 não foi usado.
- Poda da `memory/04-memory-engineering-execution.md`, com 292 linhas e teto de 300: planejar em outro lote (B4).
- Cópias de teste no Lab, a apagar só com confirmação: `~/c2f-req441/` e `~/c2f-onda-final/resultados/req441*`.

## 6. Publicação no dev1

Publicação posterior: o lote foi publicado no dev1 em 26/12/2026 pelo deploy único da Onda de Venda 1 (`./c2f manager:update-all`, saída 0, backup `/root/req441-dev1/pre-20261226-103435`). No Lab foi provado `/validate-user/` em pt-br e en, com 5 query strings saindo como texto. `/restrict-area/` não foi provado (exige sessão; sem credencial documentada). Os specs `req438-*` não rodam contra o Lab (sobem um Gestor SQLite próprio).
