---
id: "BATCH-365"
title: "REQ-355 — Bloco 4 Core: pipeline/TLS (4A), admin-environment (4B), e-mail, cron e configuração (4C)"
status: "pronto-para-homologacao-humana"
date: "2026-12-14"
author: "executor"
target_repo: "conn2flow"
req: "REQ-355"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
depends_on:
  - "REQ-354"
  - "REQ-351"
summary_short: "BL-066/081 (4A), BL-068/046/060 (4B) e BL-020/021/022 (4C); três revisões reprovaram na 1ª rodada e aprovaram após correção; Vitest 961/961, PHPUnit LF 2668 testes sem falhas."
summary_medium: "Bloco 4 do Core na worktree conn2flow-req352, após REQ-354 e REQ-351. Cada partição foi reprovada na primeira revisão independente, corrigida e reverificada. Pipeline nos dois Labs com saída 0. Várias pendências humanas (EMAIL_SECURE sem STARTTLS, retirada do --insecure, documentação do ai-workspace). Sem push, release ou produção."
---

# BATCH-365 — REQ-355 (Bloco 4 Core)

Projeto `conn2flow`, raiz original `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Worktree temporária
`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352`, branch `feat/req-352-ui3-conformidade-e-navegacao`, a mesma
dos lotes [BATCH-362](BATCH-362.md) a [BATCH-364](BATCH-364.md) e [BATCH-361](BATCH-361.md) (junctions de `vendor` e
`node_modules` a remover só após homologação). Requisição: `memory/human-requests/req-355.md` (na raiz original).
Topologia: orquestrador com subagentes (3 partições disjuntas). Autonomia: autônomo monitorado. Destinos: somente
Labs locais. Status: **pronto para homologação humana**.

## Live Todo

- [x] 4A: BL-066 (banco em subprocesso) e BL-081 (TLS estrito no deploy).
- [x] 4B: BL-068 (indexação por domínio), BL-046 (logo), BL-060 (APP_ENV e redirecionamento de e-mail).
- [x] 4C: BL-020 (EMAIL_SECURE), BL-021 (cron), BL-022 (POST truncado).
- [x] Revisões independentes das três partições, correção e reverificação.
- [x] Vitest, PHPUnit LF, `assets:minify` e pipeline nos dois Labs.
- [x] Chromium 1280/390: 10 medições HTTP 200, overflowX 0, console 0 (exceto 1 ERR_FAILED de host externo bloqueado pelo próprio script na home); capturas em `memory/raw/active/req355/`.
- [ ] Decisões e testes humanos; revisão do Macro-Arquiteto e homologação humana.

## Entregas

- **4A (BL-066, BL-081):** etapa de banco do atualizador CLI em subprocesso isolado; leitura de stdout/stderr dos
  subprocessos sem travar (`ProcessStreams`); TLS estrito em `ProjectApiClient`, `deploy-project-v2.sh`,
  `update-system.sh`, `renew-token.sh` (novo `lib/api-tls.sh`) e `instalacao-manifesto.php`; `curl` com limite de tempo.
- **4B (BL-068, BL-046, BL-060):** bloqueio de indexação por domínio e global (`site-noindex.php`: `robots.txt`,
  `X-Robots-Tag`, `sitemap`), logo do painel configurável (`site-logo.php`) e controles de `APP_ENV` e
  `MAIL_REDIRECT_TO` no `admin-environment`.
- **4C (BL-020, BL-021, BL-022):** `comunicacao.php` respeita `EMAIL_SECURE` (tls/587, ssl/465, none); `cron` com
  agenda (expressão/hora), trava anti-sobreposição e relógio único; `configuracao` recusa POST truncado por
  `max_input_vars` com variável-sentinela.

## Commits (base `342f9a70`, sem push)

| Hash | Conteúdo |
| --- | --- |
| `47197b11` | REQ-351 + 4A: tempo por etapa, banco em subprocesso, TLS estrito e leitura de processos |
| `0eee6889` | 4B: indexação por domínio, logo do painel, APP_ENV e redirecionamento de e-mail |
| `013c8a15` | 4C: EMAIL_SECURE respeitado, cron com agenda e trava, configuração recusa POST truncado |
| `80b4ff59` | Hashes do allowlist do demo e memória de execução |

## Revisões independentes

**4C — 1ª revisão REPROVADA:** A1 (cron: tarefa com hora diferente do tick nunca rodava); M1 (`tls` na porta 465); M2
(`none` em produção); M3 (relógio do banco x PHP); B1, B2, B4, B5. Corrigido. **Reverificação aprovada com ressalvas:**
N1 (gravação fora da trava) e N2 (primeira execução fora do horário), corrigidos, mais B3 (`ultimo_disparo` no futuro).

**4B — REPROVADA:** ALTO `EMAIL_SECURE` ausente travava todo Salvar; ALTO `SERVER_NAME` desindexava alias; MÉDIO
`X-Forwarded-Host` sem proxy confiável; MÉDIO nomes reais de arquivo no logo. Corrigido, mais BAIXOS 1, 2, 3, 4, 7 e 8.
**Reverificação aprovada com ressalva operacional:** túnel `conn2flow-dev` com `Host` reescrito precisa de
`SITE_NOINDEX` global ou `127.0.0.1` em `oauth-trusted-proxy-ips`.

**4A — REPROVADA:** ALTO `ProcessStreams` travava o `c2f` no Windows com saída maior que 8 KB; MÉDIO
`update-system.sh` ainda com `--insecure` e Bearer; MÉDIO etapa de banco sem validação real e saída 0 sem `.env`.
Corrigido. **Reverificação aprovada** (casos que travavam agora levam menos de 0,25 s no Windows).

**REQ-351:** aprovada; medições concluídas ([BATCH-361](BATCH-361.md)).

## Validação

| Verificação | Resultado |
| --- | --- |
| Vitest completo | 961/961 |
| PHPUnit completo, clone LF no Lab (`80b4ff59`) | 2668 testes, 0 falhas |
| `assets:minify` | 1 arquivo gerado |
| `manager:update-all --target=conn2flow-site-local` | saída 0 |
| `manager:update-all --target=conn2flow-site-distribuido-lab` | saída 0 |
| Chromium | `/admin-environment/` (6 abas: APP_ENV, logo com prévia, indexação global e por domínio, redirecionamento, EMAIL_SECURE com "Valor atual mantido: true"), `/admin-cron/`, `/subscriptions-config/`, home do Central e do distribuído em 1280/390: HTTP 200, 0 erros, overflowX 0. Seletores abrem só a lista UI 3.0 (nativo 1x1 com pointer-events none). `/robots.txt` e `/sitemap.xml` 200 sem `X-Robots-Tag` e sem `Disallow: /` (bloqueio desligado por padrão). Logo da topbar carrega (839x358). Observação estética: em 390 o logo encosta no ícone de busca. |

## Pendências humanas

Decisões:
- `EMAIL_SECURE=false` (automático) sem STARTTLS em produção pode mandar a senha aberta: decidir a política.
- Registrar a decisão de retirar `--insecure`/`insecure_ssl` da REQ-051.
- `configuracao_hosts_salvar` exige variáveis-sentinela.
- Recomendação: `"api_ca_file": "~/.conn2flow-lab-ca.crt"` nos projetos dos Labs no `environment.json`.
- Novos limites `DEPLOY_UPLOAD_MAX_TIME` e `UPDATE_API_MAX_TIME` (1800 s).

Documentação e repositórios:
- Documentação desatualizada no `conn2flow-ai-workspace` (`comunicacao.md`, `installation.md`, `cron.md`,
  `deploy-a-project.md`): corrigir lá e propagar `lib/api-tls.sh` e os scripts alterados.

Dívidas e limitações conhecidas:
- Pasta vazia `gestor/autenticacoes/` criada na worktree (DEC-136: não removida).
- Layouts legados com logo fixo.
- `stderr` atrasado no Windows; duplicação `ProcessStreams` x `atualizacoes_subprocesso_executar`.
- "Disparar agora" manual grava `ultimo_disparo`; B3 (Disparar agora desacoplado não conhece a trava) e B6 (limpar
  anexos no `catch`) da 4C.

Testes humanos (acumular no roteiro final):
- Tarefa de cron diária com hora 03:30; tarefa mensal recém-ativada; "Disparar agora" duplo.
- E-mail `tls`/587 e `ssl`/465; `none` em produção deve recusar.
- `max_input_vars` baixo no formulário de configuração.
- Bloqueio de indexação via túnel: `curl -I https://conn2flow-dev.conn2flow.com/robots.txt`.
- `APP_ENV` com confirmação; logo do painel.
- Atualização via CLI conferindo o `[BANCO] subprocesso` no log.

## Encerramento

Sem push, tag, release, beta ou produção. Revisão do Macro-Arquiteto e **homologação somente do humano**.
