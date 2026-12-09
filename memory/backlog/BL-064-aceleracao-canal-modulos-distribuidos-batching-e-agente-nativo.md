---
id: "BL-064"
title: "Aceleração do canal de módulos distribuídos: perfilamento HMAC/latência, batching site_local_select_multi e avaliação de transporte nativo Linux"
status: "IN-DISCUSSION"
date: "2026-12-09"
author: "architect"
target_repo: "conn2flow"
---

# BL-064 — Aceleração do Canal de Módulos Distribuídos (Meta < 150 ms)

- **Repositórios:** `conn2flow` (Core: `modulo-distribuido.php`, `banco.php`) + `conn2flow-site` (`site-local.php`)
- **Origem:** Reunião de testes do SnapPhoton em 2026-12-09 (latência de ~5 s ao abrir/salvar `subscriptions-plans` no iframe distribuído) e pedido do Engenheiro Chefe Humano para investigar redução abaixo de 400 ms.
- **Prioridade:** Alta (Onda 2 — pós-lançamento de tráfego do SnapPhoton).

---

## 1. Diagnóstico do Gargalo Atual

Ao abrir ou salvar um módulo distribuído (ex.: `subscriptions-plans/editar/`), o Central executa uma sequência de **8 a 11 chamadas HTTP HMAC síncronas em série** até a VPS do cliente (`banco_select` remoto + `site_local_select` de `forms`, `usuarios_perfis`, `templates`, `subscriptions_plans_payments`, `stripe_products`, `gateways_pagamentos`).

Cada chamada individual hoje paga:
1. Novo handshake TCP + TLS (sem reaproveitamento de conexão entre chamadas cURL ou entre requests PHP-FPM);
2. Boot completo do PHP-FPM + `gestor.php` + conexão MySQL no cliente;
3. Serialização/desserialização JSON + assinatura/verificação HMAC-SHA256 (a criptografia HMAC em si custa `< 1 ms` em PHP/OpenSSL — **o gargalo não é o HMAC**, mas sim o número de roundtrips HTTP + boot de PHP por query!).

---

## 2. Alternativas Arquiteturais & Orientação Técnica

### Camada 1 — Ganhos Imediatos em PHP puro (90% do ganho, baixo risco)
1. **Instrumentação de latência (telemetria por etapa)**: medir no canal distribuído quanto tempo vai em DNS/TLS, TTFB (boot PHP do cliente), execução SQL e payload JSON.
2. **Conexão cURL persistente (`curl_share_init` / handle reutilizado por request) + HTTP/2**: eliminar handshakes TCP+TLS repetidos dentro da mesma requisição PHP.
3. **Batching no protocolo (`site_local_select_multi` e pipeline SQL)**: agrupar todas as leituras de abertura de tela em **1 único roundtrip HTTP** (de ~10 roundtrips para 1–2).
4. **Endpoint minimalista de canal (`/_api/distribuido-fast.php`)**: pular carregamentos pesados do `gestor.php` (sessão de navegador, layouts, idiomas completos) no lado do cliente para chamadas assinadas HMAC puras de banco.
5. **Cache de leitura curta por requisição + metadados de schema (`banco_campo_existe`) em memória/APCu**: hoje cada `banco_campo_existe()` gera query remota desnecessária no canal distribuído!

### Camada 2 — Daemon / Agente Nativo Linux (Python, Go ou Rust) — Avaliação de Custo × Benefício
O operador levantou a ideia de trazer uma aplicação nativa no Linux (ex.: daemon em Python/FastAPI ou Go rodando no servidor do cliente/central) para acelerar a transmissão.
- **Quando vale a pena**:
  - Se o tráfego de módulos distribuídos crescer muito ou quando quisermos **conexão persistente multiplexada** (HTTP/2 ou gRPC/WebSocket sobre TLS ou túnel WireGuard/mTLS) com **pool de conexões MySQL permanente** (zerando o boot do PHP-FPM a cada chamada — TTFB cai de ~80–150 ms para **< 10 ms**!).
  - Para rodar em VPS Linux própria (HestiaCP/Ubuntu), um binário único em **Go** (ou daemon **Python/uvicorn** sob `systemd`) consome ~15–30 MB de RAM e responde em poucos milissegundos.
- **Trade-off**:
  - Exige instalação/manutenção de serviço `systemd` em cada VPS cliente (não funciona em hospedagem compartilhada sem root) e duplica regras de autenticação/whitelist SQL fora do PHP.
- **Recomendação do Arquiteto**:
  1. Executar primeiro a **Camada 1** (instrumentar + `banco_campo_existe` em cache + handle cURL persistente + endpoint slim + batching). Isso já derruba ~5.000 ms para ~120–250 ms mantendo 100% compatibilidade com qualquer hospedagem PHP.
  2. Com os números reais da telemetria em mãos, se o boot do PHP-FPM ainda representar > 100 ms por chamada, promover um **spike da Camada 2** (sidecar nativo Linux em Go ou Python com pool MySQL + HTTP/2 persistente, com fallback automático para o endpoint PHP).

---

## 3. Critérios de Aceite Sugeridos (na promoção)
- Log/header de diagnóstico mostrando contagem de roundtrips e tempo total do canal distribuído por página.
- Eliminação de chamadas remotas redundantes de `banco_campo_existe()` / `banco_tabelas_lista()` via cache de schema por sessão/TTL.
- Reutilização de conexão HTTP/TLS por requisição e suporte a lote de consultas no protocolo distribuído.
- Redução medida de `subscriptions-plans/editar/` de ~5 s para `< 300 ms` no ambiente Beta/Dev.
