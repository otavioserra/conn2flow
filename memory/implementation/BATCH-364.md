---
id: "BATCH-364"
title: "REQ-354 — Bloco 1 Core: pendências de segurança, OAuth, RBAC, iframe distribuído com URL no pai e reentrada"
status: "pronto-para-homologacao-humana"
date: "2026-12-14"
author: "executor"
target_repo: "conn2flow"
req: "REQ-354"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
paired_with:
  - "conn2flow-site:REQ-244 / BATCH-232"
summary_short: "C-AUTH-004, C-TLS-001, RBAC do admin-comunicacao, fatal do admin-plugins, BL-059, BL-071 (URL do pai), BL-067 (reentrada), BL-058, BL-063, BL-062 e BL-069; PHPUnit completo 2547 testes sem falhas e Vitest 949/949; homologação só do humano."
summary_medium: "Bloco 1 do Core sobre a branch da REQ-352/353, na worktree conn2flow-req352. Revisão independente Opus aprovou com ajustes (2 altos e médios corrigidos antes do commit final). Validação no clone LF do ssh lab, pipeline nos dois Labs com saída 0 e Chromium 1280/390. Cinco decisões humanas pendentes. Sem push, release ou produção."
---

# BATCH-364 — REQ-354 (Bloco 1 Core)

Projeto `conn2flow`, raiz original `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Worktree temporária
`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req352`, branch `feat/req-352-ui3-conformidade-e-navegacao`, a mesma
dos lotes [BATCH-362](BATCH-362.md) e [BATCH-363](BATCH-363.md) (concorrência multi-agente já registrada nesses lotes;
junctions de `vendor` e `node_modules` apontam para a raiz original, a remover só após homologação). Requisição:
`memory/human-requests/req-354.md` (na raiz original). Par atômico: `conn2flow-site` REQ-244 / BATCH-232.
Topologia: orquestrador com subagentes. Autonomia: autônomo monitorado. Status: **pronto para homologação humana**.

## Live Todo

- [x] Segurança pendente: C-AUTH-004, C-TLS-001, RBAC do `admin-comunicacao`, fatal do `admin-plugins`.
- [x] BL-059 (domínio primário do OAuth) e vazamento da suíte PHPUnit.
- [x] Iframe distribuído: BL-071 (URL no pai), BL-067 (reentrada), BL-058, BL-063, BL-062, BL-069.
- [x] Revisão independente Opus e correção dos achados antes do commit final.
- [x] Vitest, PHPUnit completo no clone LF, pipeline nos Labs e Chromium.
- [ ] Decisões humanas (a a e abaixo).
- [ ] Revisão do Macro-Arquiteto e homologação humana.

## Entregas

- **C-AUTH-004:** `perfil_usuario_oauth_redirect_permitido()` valida o `url_redirect` do OAuth; com
  `OAUTH_REDIRECT_ALLOWLIST` no `.env` só passam os destinos listados.
- **C-TLS-001:** `atualizacoes_curl_tls()` aplica verificação TLS ao atualizador; `ATUALIZACOES_CA_BUNDLE` aponta o
  CA bundle. Não existe opção de desligar a verificação.
- **RBAC do `admin-comunicacao`:** detalhe da mensagem, salvar `MAIL_REDIRECT_TO` e reenviar ficam restritos a
  administradores.
- **`admin-plugins`:** a rota `acao`, que chamava função inexistente (fatal), passa a redirecionar para o fluxo legado.
- **BL-059:** `oauth_dominio_primario` com fallback somente para host público; `oauth_autoridade_efetiva` compara
  host + porta sem esquema, o que evita laço de redirect atrás de proxy TLS não confiável. O `admin-environment`
  mostra o domínio detectado.
- **Vazamento da suíte:** `AtualizacoesManifestoIntegracaoTest` usava o `$BASE_PATH` global e gravava em `gestor/`.
- **BL-069:** `galleries-carousel` com `figure` `relative overflow-hidden`.
- **BL-071 (lado Core):** `distributed-frame.js` emite `c2f:distributed:navigate` e o pai aplica
  `replaceState`/`pushState`/`popstate`; `cleanRoute` com allowlist de caracteres e denylist de chaves sensíveis.
- **BL-067:** reentrada só com o marcador `X-Gestor-Distributed-Expired` / `DISTRIBUTED_CONTEXT_EXPIRED` e ack do pai
  `c2f:distributed:reentry-ack` com timeout de 1,5 s e cota de 2 por 2 min. Sem sessão: 401 marcado para AJAX e
  página mínima `c2f:distributed:lost` para documento.
- **BL-058:** loading coordenado (tela cheia 1,5 s, depois furo, máximo 8 s).
- **BL-063:** dica de borda (desvio).
- **BL-062:** listar implícito na raiz do módulo delegado; avisos de `usuario-id`.
- **Memória e demo:** poda de `BATCH-INDEX` e da memória de execução (arquivadas, sem apagar); allowlist do demo
  renovada.

## Commits (base `342f9a70`, sem push)

| Hash | Conteúdo |
| --- | --- |
| `32e9163b` | C-AUTH-004, C-TLS-001, RBAC `admin-comunicacao`, fatal `admin-plugins` e BL-059 |
| `203b559c` | Iframe distribuído: URL no pai, reentrada, loading coordenado, dica de borda e BL-062 |
| `41e651e4` | BL-069, vazamento da suíte PHPUnit em `gestor/` e allowlist do demo |
| `4a2acc67` | Poda de `BATCH-INDEX` e da memória de execução com arquivamento |
| `907d1951` | Derivados do pipeline (asset-versions, `db/data`, `precompiled.css`) |
| `c136b843` | BL-067: reentrada com sessão perdida (401 marcado e página mínima ao pai) |
| `58049c5d` | Derivados do pipeline após BL-067 |

## Revisão independente

Revisor Opus independente: **aprovou com ajustes**. Dois achados ALTOS (laço de redirect do OAuth atrás de proxy e
reentrada em qualquer 401) e os médios foram corrigidos antes do commit final.

## Validação

| Verificação | Resultado |
| --- | --- |
| Vitest completo | 949/949 |
| PHPUnit completo, clone LF no ssh lab (`~/c2f-lf-baseline/conn2flow`), base `342f9a70` | 2507 testes, 0 falhas |
| PHPUnit completo, mesmo clone, `HEAD` `907d1951` | 2547 testes, 0 falhas, 6 skipped, zero resíduo em `gestor/` |
| Correção posterior do BL-067 (`c136b843`) | PHPUnit direcionado 190/190 e Vitest 949/949; a suíte completa não foi repetida depois dela |
| `manager:update-all --target=conn2flow-site-local --transport=ssh` | saída 0 (duas rodadas) |
| `manager:update-all --target=conn2flow-site-distribuido-lab` | saída 0 (duas rodadas) |

Chromium 1280/390 (Playwright headless com `auth:cookie`): BL-071 OK (editar muda a URL do pai para
`/distribuido/products/edit/?id=...`; F5 e nova aba reabrem; Voltar/Avançar com 1 clique); BL-058 OK; BL-063 OK;
`admin-environment` 200; `.c2fc-titulo-pagina` com 22px em `/admin-ia/listar/`; `social-login` sem laço (1 redirect).
**BL-067 falhou na primeira rodada (tela em branco)**, foi corrigido em `c136b843` e revalidado: o iframe reabre
`/_distributed/frame/products/` e volta à lista.

**Não exercitado:** BL-069 no navegador (nenhuma página pública com carousel nos Labs).

## Decisões humanas pendentes

- (a) Com `OAUTH_REDIRECT_ALLOWLIST` definida, o loopback padrão deixa de valer.
- (b) O atualizador não tem opção de desligar o TLS: no Lab sem CA bundle, apontar `ATUALIZACOES_CA_BUNDLE`.
- (c) `admin-comunicacao`: perfis não administradores perdem o preview de todas as mensagens e não reenviam nenhuma.
- (d) A página mínima de contexto perdido usa `frame-ancestors *` (não carrega dados).
- (e) A paginação AJAX do DataTables não atualiza a URL do pai (só navegação de documento).

## Encerramento

Sem push, tag, release, beta ou produção. Revisão do Macro-Arquiteto e **homologação somente do humano**.
