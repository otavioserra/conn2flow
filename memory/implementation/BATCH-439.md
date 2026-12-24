---
id: "BATCH-439"
req: "REQ-429"
title: "Escala de texto, contraste elevado e acabamentos do tema escuro (BL-107)"
status: "in-progress"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Preferências de tamanho de texto e contraste independentes do tema; revisão e provas no Lab pendentes."
summary_medium: "Duas preferências por usuário, válidas em qualquer tema, e rádios das listas com a cor de ação.
Revisão independente, suítes completas, derivados, commits e Lab a preencher."
---

# BATCH-439 — REQ-429 (acessibilidade independente)

[REQ-429](../human-requests/temas/req-429.md). Mesma branch e worktree do [BATCH-438](BATCH-438.md).

## 1. O que entrou

- Preferências `ui_escala_texto` (100, 112 ou 125) e `ui_contraste_elevado`, na aba Personalizações do perfil.
- Os atributos vão no `<html>` só quando a escolha difere do padrão.
- Valem com os temas desligados e não alcançam página pública.
- Rádios das listas com a cor de ação do tema, corrigidos em `controles.css`, só com tema ativo.

**Desvio da requisição:** o botão `.ai-fields-botao` não nasce no Core; foi corrigido na origem.

## 2. Arquivos

`gestor/bibliotecas/usuario-preferencias.php`, `gestor/bibliotecas/controles.php`, `gestor/assets/interface/controles.css`, módulo `perfil-usuario` (PHP, JS, JSON e páginas pt-br e en), layout administrativo (menus do topo em `rem`, pt-br e en), guia `ui-themes`, `tests/Unit/PHP/Req429PreferenciasAcessibilidadeTest.php`, `tests/Unit/JS/req429-*.test.js`, `tests/E2E/req429-acessibilidade.spec.js`, `tests/Fixtures/req429/` e ajustes em testes antigos (`req364`, `req389`).

## 3. Aceite

- [x] Duas preferências por usuário, com controles no perfil e atributos no `<html>` antes da pintura.
- [x] Amostra em 1440 e 393 px com 125% e contraste (Playwright `req429`).
- [x] Rádios das listas com a cor de ação.
- [x] `.ai-fields-botao`: fora do Core, ver o desvio acima.
- [ ] Revisão independente: a preencher.
- [ ] Suítes completas, derivados e Lab: a preencher.
- [ ] Homologação humana ([roteiro](../PENDENCIAS-HUMANAS-TEMAS.md)).

## 4. Evidências

| Item | Valor |
| --- | --- |
| PHPUnit dos arquivos ligados | 472 testes, 1 pulado |
| Playwright `req429` | 4 de 4 |
| Suítes completas (PHPUnit, Vitest, Playwright) | a preencher |
| `Req388SentinelaCorTest` na bateria final | a preencher |
| Derivados e `cli/demo-wasm.allowlist` | a preencher |
| Commits | a preencher |
| Deploy no Lab e provas | a preencher |

## 5. Limites conhecidos

- Partes da tela montadas por JavaScript no tema Original não ganham o contraste.
- Algumas letras com tamanho em px não crescem com a escala.
