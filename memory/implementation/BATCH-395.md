---
id: "BATCH-395"
req: "REQ-385"
title: "Link temporário de cadastro para grupos no Ambiente"
status: "in-progress"
date: "2026-12-21"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-395 — REQ-385: convite temporário para grupo

Contrato em `memory/implementation/BATCH-401.md` (raiz de governança). Sem commit, merge, push ou deploy. Labs não tocados por este lote até aqui. A reexecução independente e a revisão do bloco são do coordenador.

## Servidor (dono A)

- Migration `gestor/db/migrations/20261221130000_create_cadastro_convites_table.php` (tabela `cadastro_convites`).
- `gestor/bibliotecas/cadastro-convite.php`: prazos (1h, 24h padrão, 3d, 7d, 30d), geração/troca/revogação atômicas por `geracao`, digest HMAC ligado à origem, contexto de sessão, conclusão sob trava, auditoria sem segredo e script que limpa o fragmento no começo do `<head>`.
- `perfil-usuario.php` e `perfil-usuario.ajax.public.php`: rota `signup-invite/` (opção `cadastro-convite`), ação pública `convite-trocar`, escritor compartilhado com o cadastro nativo, sem plano nem hooks `signup.*`.
- `admin-environment.php`: ações `convite-estado|previa|gerar|revogar` (POST, CSRF, operação `gerenciar-convites-cadastro`, reautenticação por `usuario_reautenticar()`).

## Tela (dono B)

- `admin-environment` (HTML PT-BR/EN, JS, JSON `1.0.15`): cartão "Convite por link" com situação, validade, autor, contagem, perfil, prazo, prévia em diálogo, senha em `<dialog>` próprio, gerar, copiar, trocar e revogar sem o Salvar geral. O link fica só no campo e some ao trocar de aba ou sair da página.
- Página nova `cadastro-convite` (HTML PT-BR/EN): orientação (verificando, não válido, sem JavaScript), célula `convite-conectado` e formulário igual ao nativo, sem plano.
- `perfil-usuario.js` (JSON `1.7.10`): usa `window.c2fConviteFragmento()` e, sem ela, `location.hash` com `replaceState` imediato; troca por `fetch` POST e recarrega sem fragmento.
- REQ-374: 23 variáveis `signup-public-*` com PT-BR e EN destrocados (teste `signup-idiomas-req385`); a chave passa a ter o nome acessível do rótulo visível (`aria-labelledby`); estado, origem e prévia com `aria-live`.
- Derivados: `resources:sync`, `assets:minify`, CSS por recurso e `cli/demo-wasm.allowlist` (inclui as bibliotecas `cadastro-convite.php`, `oauth-canais.php` e `ambiente-segredos.php`, esta da REQ-378).

## Testes (21/12/2026, Windows, PHP 8.5.8)

```bash
export OPENSSL_CONF=$PWD/gestor/demo-wasm/openssl.cnf
npx vitest run                                   # 127 arquivos, 1446 testes
php vendor/bin/phpunit --filter 'Req385|Req374|Req369|TailwindRecursos|Req349|Req203'   # 155 testes, 3842 asserções
php vendor/bin/phpunit tests/Integration/DemoWasmBundleTest.php                          # 10 testes, 4494 asserções
npx playwright test tests/E2E/req385-convite.spec.js                                     # 7 cenários
```

- O navegador roda contra a instalação descartável (`tests/Fixtures/CadastroHttpIsoladoServir.php`), com proxy HTTPS local e todo host externo sem resolução: PT-BR e EN, 1280 e 393 px, link → URL limpa → formulário → conta criada, link reaberto na mesma sessão, link inválido, revogação com formulário aberto, conta conectada e sem JavaScript.

## Limites

- SQLite, e-mail desligado e CAPTCHA `none`. MariaDB, CAPTCHA real, leitor de tela e os Labs não foram exercitados aqui.
- O painel de destino após o cadastro consulta o Gravatar (comportamento do painel, fora deste lote).
- A dica da chave "Permitir cadastro público" ainda pode cobrir parte da descrição no foco: o teste da REQ-369 fixa a marcação do rótulo.

## Reversão

Revogar o convite no painel desativa o link; contas criadas continuam. No código, reverter a branch antes do merge; a tabela nova não altera dados existentes.

## Evidência final (REQ-391 / BATCH-401, 21/12/2026, 20:20–20:32)

Windows, PHP 8.5.8, SQLite, só dados sintéticos. Sem commit, deploy, Lab ou banco real. Conjunto de 6966 arquivos (rastreados e novos não ignorados) com o mesmo SHA-256 antes e depois da rodada: `0ddbbc2347241c5ab05d8384bf40c2c3c7d2e44fded130dc464eee8b4bb56060`. Depois dela só estas seções de evidência foram escritas.

| Rodada (todas com saída 0) | Testes | Falhas | Pulados |
| --- | --- | --- | --- |
| PHPUnit Unit | 2996 (35486 asserções) | 0 | 13 |
| PHPUnit Integration | 134 (13105 asserções) | 0 | 5 |
| `--filter Cli` (Unit) | 105 | 0 | 0 |
| DemoWasmBundle | 10 (4500 asserções) | 0 | 0 |
| Vitest | 1464 em 128 arquivos | 0 | 0 |
| Playwright REQ-385 | 7 | 0 | 0 |
| Playwright REQ-378 | 7 | 0 | 0 |
| Grupo `Api\|Oauth\|ModuloDistribuido\|Usuario\|Mcp\|ProjectUpdateDist`, 3 vezes | 705 cada | 0 | 3 cada |

Pulados: ferramentas ou serviços ausentes nesta máquina (bash com jq e rsync do Lab, extensão `posix`, GD sem PNG, MariaDB descartável e `CONN2FLOW_RUN_DB_TESTS=1`).

Deste lote: 48 testes PHP `Req385` (522 asserções), 31 Vitest `req385` e os 7 cenários Playwright, sem falhas. Os specs 378 e 385 aceitam o certificado do proxy pela chave (sem `ignoreHTTPSErrors`), e o `php -S` do cadastro isolado roda sem opcache.

Não provado: MariaDB, Linux, CAPTCHA real, envio real de e-mail, leitor de tela, Labs e homologação humana.
