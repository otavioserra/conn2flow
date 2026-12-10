---
id: "BL-068"
title: "Bloqueio de indexação SEO (global e por domínio) no admin-environment com Disallow no robots.txt e proteção de sitemap.xml"
status: "OPEN"
priority: "P2"
date: "2026-12-10"
author: "architect"
origin: "Incidente Google Search Console (~590 URLs indexadas no domínio de túnel Cloudflare local conn2flow-dev.conn2flow.com)"
target_repo: "conn2flow"
---

# BL-068 — Bloqueio de indexação SEO (global e por domínio) no `admin-environment`

## Contexto (2026-12-10)

O Google Search Console reportou ~590 URLs com erro de indexação no domínio de túnel Cloudflare usado em testes locais (ex.: `https://conn2flow-dev.conn2flow.com/docs/mdd/implementation/archive/BATCH-128/`).

Hoje no Core (`conn2flow`):
- `SITE_RESTRICTED_ACCESS` já emite `<meta name="robots" content="noindex, nofollow">` e `X-Robots-Tag: noindex, nofollow` em `gestor/gestor.php`, mas obriga login em todas as páginas — o que inviabiliza testes locais abertos (webhooks, OAuth, previews públicos).
- `/robots.txt` e `/sitemap.xml` são gerados em disco em `assets/` (`gestor/bibliotecas/sitemap.php`) e entregues pelo controlador PHP `gestor/controladores/arquivo-estatico/arquivo-estatico.php` (chamado a partir de `gestor/gestor.php` após carregar `config.php` e `$_ENV`). Atualmente não há interceptação por domínio/ambiente, então mesmo sem divulgar o domínio do túnel, o Googlebot lê `/robots.txt`, descobre `Sitemap: .../sitemap.xml` e rastreia todo o site.

## Decisões já tomadas pelo operador humano

1. **Controles no `admin-environment` (aba Site):**
   - **Switch global** (`SITE_NOINDEX=true|false`): bloqueia indexação do ambiente inteiro (independente de `SITE_RESTRICTED_ACCESS`).
   - **Seleção/lista de domínios bloqueados** (`SITE_NOINDEX_DOMAINS`): permite marcar domínios da instalação / estacionados (seção `#site-domains`) ou informar hosts adicionais (ex.: `conn2flow-dev.conn2flow.com`, `*.trycloudflare.com`) que não devem ser rastreados/indexados.
2. **Diretiva no `robots.txt`:** quando bloqueado, servir `User-agent: *\nDisallow: /` (sem diretiva `Sitemap:`).

## Ponto arquitetural em aberto para resolver na futura REQ (Estático vs. Dinâmico)

Antes de implementar, definir explicitamente a arquitetura de entrega e geração de `robots.txt` e `sitemap.xml`:
- **Opção A — Híbrida (manter arquivos físicos em `assets/` + interceptar em `arquivo-estatico.php`):**
  - Para domínios normais (produção), continua servindo `assets/robots.txt` e `assets/sitemap.xml` com ETag/304/Cache-Control do controlador estático.
  - Quando `gestor_site_noindex_ativo($hostAtual)` for `true`:
    - `arquivo-estatico.php` intercepta `/robots.txt` (retorna `200 text/plain` com `User-agent: *\nDisallow: /` + `X-Robots-Tag: noindex, nofollow` + `Cache-Control: no-store`) e `/sitemap.xml` (retorna `404` com `X-Robots-Tag: noindex, nofollow`).
    - Todas as demais respostas (HTML em `gestor.php` e arquivos estáticos em `arquivo-estatico.php`) emitem `X-Robots-Tag: noindex, nofollow`; páginas HTML também recebem `<meta name="robots" content="noindex, nofollow">` e suprimem `<link rel="canonical">`.
  - **Cuidado na geração (`sitemap.php`):** se o deploy/salvamento ocorrer via domínio bloqueado (ou com `SITE_NOINDEX=true`), evitar sobrescrever `assets/sitemap.xml` / `assets/robots.txt` com URLs do domínio de teste (ou só gerar usando `gestor_dominio_primario()` se não bloqueado).
  - **Atenção a servidor web:** confirmar que Apache/Nginx não servem `robots.txt`/`sitemap.xml` direto da raiz física antes de chegar no `gestor.php` (hoje vivem em `assets/`, portanto já passam pelo PHP).
- **Opção B — 100% dinâmico para `robots.txt` (e opcionalmente `sitemap.xml`):**
  - `robots.txt` deixa de ser gravado em disco e passa a ser sempre montado em memória por rota/controlador conforme o host atual e `SITE_NOINDEX*`; `sitemap.xml` pode permanecer em cache em `assets/` (por performance em sites grandes) mas sempre filtrado pelo controlador quando o host estiver bloqueado.

## Observação operacional sobre desindexação no Google

Como `Disallow: /` impede o Googlebot de ler o `X-Robots-Tag: noindex`, para URLs **já indexadas** em domínios de teste (como as 590 de `conn2flow-dev.conn2flow.com`), usar a ferramenta **Remoções** do Google Search Console (remoção por prefixo `https://conn2flow-dev.conn2flow.com/`) ou regra temporária de header na Cloudflare.
