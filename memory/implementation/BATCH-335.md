---
id: "BATCH-335"
title: "IP real e método do login nos cartões de Sessões & Dispositivos"
status: "implemented-pending-review"
date: "2026-12-03"
author: "executor"
target_repo: "conn2flow"
summary_short: "ip_get sem 'IP desconhecido' e com headers só de proxy confiável; usuarios_tokens.metodo_login com rótulo e selo 2FA."
summary_medium: "ip_get passa a ler CF-Connecting-IP e X-Forwarded-For apenas atrás de proxy confiável e cai no REMOTE_ADDR em vez de null.\nA migration metodo_login grava senha, código, Google, Meta, 2FA, cadastro e distribuído; o /perfil-usuario/ mostra o método."
---

# BATCH-335 — REQ-326

[Requisição](../human-requests/req-326.md)

Topologia `dupla`, autonomia `autonomo_monitorado`. A req classifica como Categoria A, mas o selo novo acrescenta classes (`bg-sky-50`, `text-sky-700`): pipeline completo, sem `--skip-css`.

| Repositório | Raiz | Branch | Base | Commit |
| --- | --- | --- | --- | --- |
| `conn2flow` | `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow` | `feat/req-326-sessoes-ip-e-metodo-login` | `1856b07b` (ponta da REQ-325) | `3f3aa09a` |

## Implementação

### Item 1 — `ip_get()` / `ip_check()` (`gestor/bibliotecas/ip.php` 1.1.0)

- `ip_loopback()` cobre `127.0.0.0/8`, `::1` e `::ffff:127.x`. A regex antiga `/^127\.$/` não casava nada. `ip_check()` recusa loopback sempre, mesmo com `$allow_private`.
- Proxies confiáveis (`ip_proxies_confiaveis()`): loopback + `$_CONFIG['oauth-trusted-proxy-ips']` + o novo `$_CONFIG['trusted-proxy-ips']` (`.env` `TRUSTED_PROXY_IPS`, IP ou CIDR, via `ip_corresponde()`). O exemplo `autenticacoes.exemplo/dominio/.env` ganhou a chave.
- `ip_get($allow_private = false, $server = null, $proxies = null)`:
  - `REMOTE_ADDR` inválido → `null`;
  - `REMOTE_ADDR` fora da lista → ele mesmo, e os headers são ignorados (anti-spoofing; vale também para LAN);
  - atrás de proxy confiável → `HTTP_CF_CONNECTING_IP` válido e público; depois `X-Forwarded-For` de trás para frente, pulando proxies confiáveis. O primeiro salto não confiável é o cliente, e nada à esquerda dele é lido. Um salto com lixo encerra a leitura;
  - sem IP público → o salto privado informado pelo proxy (ou o CF privado). Sem nada disso, o próprio `REMOTE_ADDR`. Nunca `null` com `REMOTE_ADDR` válido.
- Sai o atalho `SERVER_NAME === 'localhost'`: o caso geral cobre.
- Os parâmetros `$server`/`$proxies` existem para teste. Os chamadores atuais (`autenticacao`, `formulario`, `oauth2`, `usuario`, `perfil-usuario`) continuam com `ip_get()` ou `ip_get(true)`.

### Item 2 — `usuarios_tokens.metodo_login`

- Migration `20261203140000_add_metodo_login_to_usuarios_tokens` (`VARCHAR(64) NULL DEFAULT NULL`, depois de `user_agent`, idempotente). `db:check-migrations`: 114 arquivos no core sem duplicata; no deploy do Distribuído, 170 arquivos de core + projeto sem duplicata. O `conn2flow-site` e o `lumix` não têm versão `20261203*`.
- `usuario_gerar_token_autorizacao()` aceita `metodo_login`. O valor só passa por `usuario_metodo_login_normalizar()` (`^[a-z][a-z0-9_]{0,47}(\+2fa)?$`) e só é gravado se a coluna existir (`usuario_tokens_tem_metodo_login()`, cache por requisição). Assim, arquivos novos antes da migration não derrubam o login.
- Métodos gravados:

| Fluxo | Método |
| --- | --- |
| Senha (lembrado e sessão) | `password` |
| Senha → 2FA | `password+2fa` |
| Código por e-mail (fator único, via `signin-2fa/`) | `email_code` |
| Google / Meta, com ou sem 2FA | `oauth_google`, `oauth_meta`, sufixo `+2fa` |
| Social no iframe distribuído (popup da REQ-325) | igual ao direto: passa por `perfil_usuario_finalizar_login` |
| Cadastro | `signup` |
| Entrada do módulo (`_distributed/embed`) e portal | `distributed` |
| Renovação do JWT (`gestor.php`) e troca de senha | herdam o método do token corrente (`usuario_token_metodo_login`) |

- O primeiro fator vai do login até o 2FA em `pending_2fa_origin`, gravado por `perfil_usuario_2fa_interceptar($id, $keep, $metodo)` e pelo login por código. `perfil_usuario_2fa_metodo_login()` aplica o sufixo (exceto em `email_code`) e devolve `null` se o desafio foi aberto antes da atualização. `perfil_usuario_2fa_limpar_sessao()` também apaga a chave.
- Exibição: `usuario_sessao_formatar()` devolve `metodo_login`, `metodo_base` e `metodo_2fa`. `usuario_sessoes_listar()` só pede a coluna quando ela existe. No componente `perfil-usuario-sessoes` (PT-BR e EN), o bloco `metodo` mostra "Login com: Senha" e o selo `2FA` (`metodo-2fa`, com `title`). Os nove textos ficam em `perfil-usuario.json` (`sessions-method-*`). `NULL` ou método sem rótulo omite a linha.
- `resources:sync` recompilou os `.precompiled.css` do componente e da página `perfil-usuario` (PT-BR e EN) com `bg-sky-50`/`text-sky-700`. Ruído desfeito antes do commit: Alvos IA, Layouts, Módulos, Grupos, `schema-metadata` e `usuarios-perfis.json`.

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit REQ-326 | `SessoesIpMetodoLoginReq326Test`: 26 testes. Cobrem loopback, CIDR, lista de proxies, `ip_get` direto / LAN / forjado / CF / XFF com salto forjado / lixo / CIDR, normalização e partes do método, `usuario_sessoes_listar` em subprocesso com e sem a coluna (cache de uma checagem), o método em cada fluxo, a migration, as variáveis bilíngues, o template e o CSS compilado. Com `PerfilUsuarioSessoesTest` e `SigninPopupReq325Test`: 56 testes, 308 asserções. |
| PHPUnit completo | Export LF de `3f3aa09a`: 2.212 testes, 0 falhas, 11 skips, excluindo o `TailwindRecursosTest`. As 4 deprecations são antigas (`setAccessible` nos testes do instalador, PHP 8.5). |
| Tailwind | `TailwindRecursosTest` em processo separado: 28/28, 2.311 asserções. |
| Vitest | 771/771 em 72 arquivos (sem JS novo). |
| Publicação | `manager:update-all --target=conn2flow-site-local --transport=ssh` e `--target=conn2flow-site-distribuido-lab --transport=ssh`, exit 0. Migration aplicada (`AddMetodoLoginToUsuariosTokens: migrated`). `information_schema` confirma `metodo_login varchar(64) NULL` em `admin_conn2flow` e `distribuido_db`. |
| Chromium — `/perfil-usuario/#sessoes` | Com sessão de teste do `auth:cookie` (token criado pela CLI, sem requisição HTTP e com `metodo_login` NULL), o cartão aparece como "Este dispositivo", sem a linha de método e sem quebrar o layout: é a compatibilidade com sessões antigas. |
| Diagnóstico do Lab | Os 33 tokens do Central estavam sem IP (o bug). O nginx do Hestia chama o PHP-FPM direto, e todas as requisições chegam de `172.18.0.3`, o Caddy na rede Docker. Com a correção, o Lab passa a gravar `172.18.0.3`. Para gravar o IP do navegador, o `.env` do Lab precisa de `TRUSTED_PROXY_IPS=172.18.0.0/16`. |

## Pendências

- **Login real com IP e método no cartão** — fica com o operador: o agente não tem credencial de login HTTP (senha, código ou provedor). Roteiro: entrar no Central por senha, depois por código por e-mail e, se possível, por Google/Meta, com e sem 2FA. Em `/perfil-usuario/#sessoes`, cada cartão novo deve mostrar "Login com: Senha", "Código por e-mail", "Google" ou "Facebook", com o selo 2FA quando houve desafio.
- **Configuração de proxy por ambiente** (decisão do operador):
  - Lab: `TRUSTED_PROXY_IPS=172.18.0.0/16` no `.env` do Central e do Distribuído, para o IP vir do `X-Forwarded-For` do Caddy;
  - produção atrás da Cloudflare sem `real_ip` no nginx: as faixas IPv4/IPv6 publicadas pela Cloudflare em `TRUSTED_PROXY_IPS`, senão o IP gravado é o do edge;
  - túnel `cloudflared` local: já funciona sem configuração, porque chega por loopback e o `CF-Connecting-IP` é lido.
- **Achado fora do escopo (pré-existente)**: `usuario_gerar_token_autorizacao()` grava `user_agent` no INSERT sem escape (`banco_insert_name` não escapa). Um User-Agent com aspas quebra o login e abre injeção SQL. Correção sugerida em req própria: `banco_escape_field($_SERVER['HTTP_USER_AGENT'] ?? '')`.
- Revisão do Macro-Arquiteto.

## Rodada 2 — Consolidação na `main` e release `gestor-v3.1.0`

- `main` avançada por `--ff-only` de `3f6a4e68` para a ponta da REQ-326 (só REQ-325 + REQ-326; `feat/req-306-listagem-idiomas-e-ai-assistant` fora).
- `47117b35` `release(core): prepara gestor-v3.1.0`: `config.php` 3.1.0, README EN/PT-BR (selo, versão atual e linha 3.1), CHANGELOG EN/PT-BR `[3.1.0] - 2026-12-03` (REQ-313 a REQ-326) e destaques da 3.1 no corpo da release do `release-gestor.yml`. O check `Verify synchronized release documentation` foi simulado localmente.
- Na `main`, export LF: PHPUnit 2.212 + Tailwind 28/28 + Vitest 771/771. Push de `main` e de `3.1` (fast-forward de `f8db1f50`), tag anotada e push.
- **Execução 1 do CI (47116432208) falhou**: fatal `Cannot redeclare dataFileNameFromTable()`. O teste da REQ-313 em `TailwindRecursosTest` carrega o compilador de recursos no processo da suíte. Correção em `98b4231c`: `RunInSeparateProcess` + `PreserveGlobalState(false)`, como o teste de cache vizinho. Suíte inteira num processo só: 2.240 testes, sem fatal.
- **Execução 2 (47117171550) falhou**: `ExclusaoDadosReq323Test::testHooksDeProjetoValidamEExecutam` (`array_slice` com null). No CI, `CONN2FLOW_TEST_BOOTSTRAP_CONFIG=1` faz o `config.php` carregar o `hooks.php` real, e o dublê não é instalado. Localmente o teste é pulado (Windows sem `pdo_sqlite`). Correção em `593f5e6c`: com o `HookManager` carregado, os callbacks entram por Reflection, padrão das REQ-316/317. No `ssh lab`, com bootstrap que carrega o `hooks.php`, a versão anterior dá 3 erros e a corrigida 7/7.
- Sem release publicada nas falhas: tag apagada e recriada no commit corrigido nas duas vezes.
- **Execução 3 (47118007358) verde**: PHPUnit, Vitest, Playwright, zip e release. `gestor-v3.1.0` publicada às 2026-12-03T13:41:44Z como Latest, com `gestor.zip` (19.300.971 bytes) e `gestor.zip.sha256`. `main`, `3.1` e a tag apontam para `593f5e6c`.

## Relatório para o AI Workspace (REQ-081)

1. **Contexto**: Core `conn2flow`, REQ-326 / BATCH-335, biblioteca `ip`, migration, `usuario` e `perfil-usuario`.
2. **Atritos**:
   - a req supunha proxy confiável em loopback. No Lab, o PHP recebe `REMOTE_ADDR` do container do Caddy (`172.18.0.3`); por isso a lista com CIDR configurável;
   - sessões só nascem de login HTTP com credencial, então o `auth:cookie` (token via CLI) não prova IP nem método;
   - os índices MDD (`BATCH-INDEX`, `CURRENT`, `VALIDATION-CHECKLIST`) estão muito acima do teto de 10 itens.
3. **Lacunas nas skills**: nenhuma skill descreve a cadeia de rede do Lab (Caddy em Docker → nginx do Hestia → PHP-FPM) nem diz qual `REMOTE_ADDR` o PHP vê. `c2f-agent-visual-inspection` não avisa que a sessão do `auth:cookie` não tem IP nem origem HTTP.
4. **Solução validada**:
   - `ip_get` com `$server`/`$proxies` injetáveis permitiu cobrir spoofing e cadeia em teste puro;
   - checar a coluna antes de gravar ou ler evita quebrar o login entre a cópia dos arquivos e a migration;
   - medição: 33/33 tokens sem IP antes; `172.18.0.3` como única origem no access log.
5. **Sugestões**: registrar em `c2f-docker-environment` ou `c2f-environment-configuration` a topologia do Lab e o `TRUSTED_PROXY_IPS`. Rodar `mdd-memory-gardening` nos três índices.
6. **Release (rodada 2)**: o CI roda `composer test` num processo só, com `CONN2FLOW_TEST_BOOTSTRAP_CONFIG=1` e banco. A validação local (Tailwind separado, SQLite pulado no Windows) não reproduz nenhum dos dois modos, e duas falhas chegaram ao CI. Sugestão para `project-validation`: antes de taguear, rodar a suíte inteira num processo só e os testes SQLite no `ssh lab` com um bootstrap que carregue o `hooks.php`.
