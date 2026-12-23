---
id: "BATCH-427"
req: "REQ-417"
title: "Estilos dinâmicos em JavaScript e PHP"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-415-420-temas-onda-5"
base: "d84ff8ba1"
commit: "b0208522e"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Um defeito real: o botão de seleção do gerenciador de arquivos ficava ilegível em hover no Escuro. Guia ganha a regra de autoria."
---

# BATCH-427: REQ-417

Raiz: worktree `conn2flow-req373`. Sem Lab, pipeline, `resources:sync` ou minificação.

## Mudança

- `admin-arquivos.css` (pt-br e en): em hover, `.c2f-select` lê `var(--c2fc-acao-sobre, #fff)`. Página 1.33 -> 1.34.
- Guia `ui-themes.md` (pt-br e en): controle novo criado em JS ou PHP usa classes `c2fc-*` ou tokens `--c2fc-*`; legado sem defeito visual migra quando uma requisição já tocar no trecho.

## Contraste

| `.c2f-select` em hover | Antes | Depois |
| --- | --- | --- |
| Escuro | 1,67 | 9,97 |

Os outros temas ficaram iguais.

## Mantido

| O quê | Por quê |
| --- | --- |
| Miniatura e galerias | Nos temas, >= 4,83. No Original há valores menores, sem mudança (configurar da galeria: 4,10) |
| Módulos com reserva `--c2fc-pg-t-*` | Legítimos, por leitura do código |
| E-mail em `forms-submissions` | Conteúdo de e-mail |
| `manutencao.php` e `gestor.php` | Contingência |
| Canal distribuído e widgets públicos | Fora do contrato administrativo |
| `admin-comunicacao.php:230` | Não medido: está na frente de Sistema |

## Provas

- Medição no navegador antes e depois, nos temas Original, Clássico, Claro, Escuro e fictício: `memory/raw/active/req417/antes.log` e `depois.log`.
- `req419-janelas-iframe.spec.js`: caso do botão de escolher.

## Revisão independente

Revisor Opus 5.6: aprovada com ressalva; correções aplicadas neste lote.

| Achado | Correção |
| --- | --- |
| Correção do hover sem teste de comportamento | `req419-janelas-iframe.spec.js` mede ícone x fundo do `.c2f-select` no Escuro, nas vistas média e pequena, em repouso e no hover (>= 4,5:1) |

## Limites e não provado

- Testes só no Chromium. O WebKit do Playwright mostra links em azul translúcido e o Firefox usa o anel nativo: não vale dizer "idêntico em todos os navegadores". Safari real não testado.
- Homologação humana.

## Reversão

Reverter o commit e sincronizar.

## Modelos

Executor Sonnet 5.6.

## Fechamento

Commits comuns, pipeline e bateria Linux no [BATCH-426](BATCH-426.md#fechamento).
- Pipeline publicado no Lab; `#fff` de reserva de `admin-arquivos.css` entrou na base da sentinela.
- Lab: janela de imagens sem defeito. O contraste em hover foi medido só localmente.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
