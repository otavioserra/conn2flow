---
id: "BATCH-439"
req: "REQ-429"
title: "Escala de texto, contraste elevado e acabamentos do tema escuro (BL-107)"
status: "homologated-pending-human-check"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Preferências de tamanho de texto e contraste independentes do tema; publicado no Lab v3.1, falta a conferência humana."
summary_medium: "Duas preferências por usuário, válidas em qualquer tema, e rádios das listas com a cor de ação.
Revisão aprovada, suítes completas sem falha, commits locais sem push e publicação no Lab v3.1."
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
- [x] Revisão independente aprovada na reconferência: 2 P2 (selo de versão ilegível com contraste no Clássico e no Claro, corrigido; botão que não nasce no Core, corrigido na origem) e 5 P3, tratados.
- [x] Suítes completas, derivados e provas no Lab.
- [ ] Homologação humana ([roteiro](../PENDENCIAS-HUMANAS-TEMAS.md)).

## 4. Evidências

| Item | Valor |
| --- | --- |
| PHPUnit dos arquivos ligados | 472 testes, 1 pulado |
| Playwright `req429` | 4 de 4 |
| Suítes completas | PHPUnit Linux 3336 testes, 43322 asserções, 0 falhas, 12 pulados; Vitest 1877 passam, 2 pulados; Playwright 47 passam, 2 pulados e 1 falha do próprio teste da onda, corrigida, com as suítes afetadas repetidas e verdes |
| `Req388SentinelaCorTest` na bateria final | passa, dentro do PHPUnit completo |
| Derivados e `cli/demo-wasm.allowlist` | gerados. Desvio: o gerador rodou 3 vezes, e não uma (conferência e correção de versões que subiram duas vezes) |
| Commits | `231ccd889`, `ea2572460`, `c87aea16d`; locais, sem push |
| Deploy no Lab e provas | 24/12/2026, publicação única ([BATCH-438](BATCH-438.md)). Quatro temas, 4 telas, 2 larguras; selo de versão entre 6,07 e 9,83:1; rádios com a cor de ação; sem erro de console ou HTTP |

## 5. Limites conhecidos

- Partes da tela montadas por JavaScript no tema Original não ganham o contraste.
- Algumas letras com tamanho em px não crescem com a escala.

## 6. Pendências e observações

- `req429` "perfil: grava pela tela" e `req399-servidor` "flag ligada no Original" falharam uma vez cada durante a onda e depois passaram 5 de 5, sem causa conhecida.
- Não verificado: Firefox, Safari, leitor de tela e espanhol (o Lab não tem o idioma).
- Item aberto fora da onda: [BL-154](../backlog/BL-154-versao-alvos-ia-sobe-a-cada-geracao.md).
