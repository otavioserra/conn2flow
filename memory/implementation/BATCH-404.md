---
id: "BATCH-404"
req: "REQ-394"
title: "Avisos de sessão e manutenção"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-392-395-temas-onda-3"
base: "fbed986f6"
commit: "4f9006e9b"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "O aviso de manutenção do painel segue o Clássico e temas de projeto. Expiração de sessão não desenha aviso e a tela de manutenção do servidor fica como está, porque ali o tema não é conhecido sem consulta."
---

# BATCH-404: REQ-394 (avisos de sessão e manutenção)

Categoria C. Raiz: worktree `conn2flow-req373`. Provas só em fixture; nenhuma manutenção real, Lab ou servidor remoto. O pipeline completo fica com o Arquiteto de Execução.

## Mapa dos avisos

| Aviso | Onde aparece | `controles.css`/`.js` | Tema | Resultado |
| --- | --- | --- | --- | --- |
| Manutenção por cima da página (`global.js`, `manutencaoAvisar`) | Resposta AJAX 503 com `X-C2F-Maintenance`, no painel e no site público | Painel: sim. Público: em geral não | Conhecido pelo atributo do `<html>` | **Adaptado** |
| O mesmo aviso, dentro de um iframe do painel | Na janela que recebeu o 503, e não na de fora | Só se o layout do iframe carregar | Com `layout-iframe-tailwindcss`, sem `data-c2f-appearance`: só `layout-administrativo-tailwind` tem `data-c2f-aparencias` | Cores do Original (limite prévio) |
| Manutenção em tela cheia (`manutencao_html`) | Navegação durante o deploy, em qualquer rota menos `_api/` | Não: a página não usa arquivo do sistema | Desconhecido: responde antes de configuração, sessão e banco | Sem mudança |
| Sessão expirada em AJAX (`global.js`, 401 e renovação do CSRF) | Painel e público | Indiferente | Não se aplica | Só leva ao login; não há aviso a desenhar |
| Sessão expirada em POST normal (`gestor_csrf_resposta_invalida`, `gestor.php`) | Página 403 avulsa | Não | Descobrir exigiria consultar a preferência | Sem mudança |
| Sessão sem token ao salvar no editor (`html-editor-interface.js`) | Painel | Sim | Usa o diálogo de `controles.js` | Já segue o tema |
| Reautenticação (`interface-formulario-autorizacao-provisoria-tailwind` e `Area-restrita`) | Painel | Sim | Adesão feita na REQ-389 | Já segue o tema |
| Login | Tela sem sessão | Não se aplica | Fora do recurso (exige usuário) | Sem mudança |

`api.php` só liga e desliga a manutenção; não desenha nada.

## Mudança

`manutencaoAvisar`: véu, fundo, texto, botão e raios passaram a ler `--c2fc-pg-t-*`, com o valor de antes de reserva. Esses tokens só existem com tema ativo, em página com `controles.css`. Nada mais mudou: temporizador, consulta, 401, login, foco, marcação e textos são os mesmos.

| Elemento | Antes, e ainda no Original | Clássico |
| --- | --- | --- |
| Véu | `rgba(15,23,42,.6)` | `#152740` a 60% |
| Caixa: fundo, raio | `#fff`, 10px | `#ffffff`, 8px |
| Título | `#1b1c1d` | `#2c3e50` (10,98:1) |
| Texto | `#5b5f66` | `#5f6b6c` (5,52:1) |
| Botão: fundo, raio | `#2185d0`, 6px | `#1565a8` (6,07:1), 4px |

O véu usa `--c2fc-pg-t-sobreposicao`, criado na REQ-393. A sombra ficou fixa: não há token `--c2fc-pg-t-*` para ela.

## Provas

- **Navegador** (`tests/E2E/req394-avisos.spec.js`): 21 aprovados com `global.js`; com `global.min.js`, 20 aprovados e 1 pulado (só grava medidas). Cobre recurso desligado, Original, projeto com tokens próprios, página pública, página com atributo e sem `controles.css`, Clássico e tema de projeto fictício; pt-br e en; 1440, 393 e 200%; teclado; `$.ajax` e `fetch`.
- **Contra o `global.js` da base:** os 14 casos de Original, público, sessão e teclado passam iguais; os 6 de Clássico e tema de projeto falham.
- **Requisições:** iguais com o recurso desligado e no Clássico. Nenhum `<style>`, `<link>` ou `<script>` acrescentado; dois 503 abrem um aviso só. Nenhuma linha de PHP mudou, então não há consulta nova.
- **Proteção retirada:** 6 mutações (reserva errada, token público, aviso duplicado, 503 sem a marca, consulta extra, sem login); o teste unitário reprova as 6.
- **Vitest:** 129 arquivos, 1.526 testes. **PHPUnit** (manutenção, CSRF, sentinela): 38 testes, 0 falhas. **Sentinela:** ok, sem renovar a base; nenhuma cor saiu nem entrou.

| Tamanho (LF), bruto / gzip | Antes | Depois |
| --- | ---: | ---: |
| `global.js` | 52.852 / 15.672 | 53.175 / 15.782 |
| `global.min.js` (Rodada 1; será gerado de novo) | 22.426 / 7.190 | 22.600 / 7.239 |

Evidências em `memory/raw/active/req394/`: `capturas/` (12 imagens e `foco-e-leitura.json`), `foco-antes/` e `antes/`.

## Dívidas prévias (medidas na base, iguais depois)

1. O foco não entra no aviso ao abrir, o Tab sai dele apesar de `aria-modal="true"`, e Esc não faz nada.
2. Ao fechar pelo botão, o foco cai no `body` e não volta à origem.
3. O `alertdialog` não tem nome acessível (`aria-labelledby`); título, texto e botão são lidos ao navegar. Sem foco, o anúncio automático não é garantido.
4. Com um `<dialog>` nativo aberto, o aviso fica atrás dele.
5. No Original e no site público, o botão tem 3,94:1 de contraste (branco sobre `#2185d0`); o texto do estado na tela do servidor, 4,03:1.

> **2026-12-22:** os itens 1 a 4 foram resolvidos tecnicamente pela REQ-396 / [BATCH-406](BATCH-406.md), após revisão independente. O item 5 (contraste de 3,94:1) continua. O texto acima fica como registro da época.

## Critério não atendido

> **2026-12-22:** atendido tecnicamente pela REQ-396 / [BATCH-406](BATCH-406.md), após revisão independente. Homologação humana pendente. O texto abaixo fica como registro da época.

O critério "provar foco e retorno" foi medido e **não é atendido pelo código**, já na base e igual depois deste lote: o foco não entra no aviso, não volta à origem e o `alertdialog` não tem nome acessível (itens 1 a 3 acima). Corrigir muda comportamento e está fora desta REQ. Será proposto ao Master como item próprio.

## Rodada 2: achados da revisão independente

- **Véu:** passou a seguir o tema. Testes ajustados; o Original, a página pública e o recurso desligado continuam em `rgba(15,23,42,.6)`.
- **Iframe do painel** e **foco:** registrados acima, sem mudança de código.
- **Verificações contra as fontes:** `req394-avisos.spec.js`, 20 aprovados e 1 pulado (21 com as capturas ligadas); contra o `global.js` da base, 14 passam e os 6 de tema falham. Vitest completo, 1.541. PHPUnit (editor, minificação, tema, manutenção e CSRF), 315 testes: 1 erro e 2 falhas do openssl no Windows (`Req373*`) e 1 falha pelos `.min.js` a gerar. Sentinela ok, base não renovada.

## Limites

- Leitor de tela conferido pela árvore de acessibilidade do Chromium, não com NVDA ou similar.
- Zoom de 200% simulado por área de 720 x 450 com densidade 2.
- Em navegador sem `color-mix`, com tema ativo, o véu do aviso (`--c2fc-pg-t-sobreposicao`) fica transparente (a reserva não vale, porque a declaração só falha no cálculo); a caixa e o texto seguem legíveis e o Original não muda. Simulado, não testado em navegador antigo.
- No Lab, por resposta 503 interceptada no navegador, sem manutenção real: 18 casos, 0 falha.

## Fechamento da onda (`3cc0f37b6`)

- **E2E com os `.min` finais:** 20 aprovados e 1 pulado de propósito (só grava medidas).
- **Pipeline:** `./c2f manager:update-all --target=conn2flow-v31-local`, 14,0 s, código 0. No banco, só os 2 componentes `html-editor-tailwind` (pt-br e en) foram atualizados.
- **Vitest:** 131 arquivos, 1.541 testes. **PHPUnit** em clone limpo no Linux: 3.060 testes, 0 falhas, 10 pulados, todos por ambiente (3 a mais que na onda 2, por falta de `node_modules` no clone; esses 3 passaram no Windows). **Sentinela:** ok, base não renovada.
- **Tamanho final** (bruto / gzip, bytes): `global.min.js` 22.630 / 7.248. Substitui a medida da Rodada 1.
- **Coleta no Lab:** em andamento, com resultado no [BATCH-402](BATCH-402.md). Homologação humana pendente.

## Reversão

Reverter o commit do lote e rodar `./c2f assets:minify`.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
