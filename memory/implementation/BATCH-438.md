---
id: "BATCH-438"
req: "REQ-428"
title: "Fontes instaladas no servidor e aparência no acesso público (BL-098)"
status: "in-progress"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Fontes woff2 locais no motor de aparência e seletor no acesso público; publicação e provas no Lab pendentes."
summary_medium: "Código e testes na branch feat/req-428-429-temas-onda-8; revisão reprovou na primeira passada e os achados foram corrigidos.
Reconferência, suítes completas, derivados, commits e Lab a preencher."
---

# BATCH-438 — REQ-428 (fontes locais e acesso público)

[REQ-428](../human-requests/temas/req-428.md). Base `origin/main` `57d2ede75`, branch `feat/req-428-429-temas-onda-8`, worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req373` (árvore original: `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`). Divide a branch com o [BATCH-439](BATCH-439.md).

## 1. O que entrou

- **Fonte instalada no servidor:** `@font-face` aceita endereço só no `src`, no formato `/dist/fonts/themes/<slug>/<arquivo>.woff2`. A raiz da instalação entra na hora de montar a página. Endereço externo continua recusado.
- **Entrega do arquivo:** o controlador de estáticos responde `.woff2` com tipo fixo e usa `contents/` quando o arquivo não está no `dist`.
- **Acesso público:** novo `ACCESS_APPEARANCE_ENABLED`, desligado por padrão e dependente do motor de aparência ligado. Seletor Claro, Escuro e Original no layout `layout-pagina-sem-permissao-tailwind`.
- **Escolha do visitante:** cookie próprio com valores enumerados e `Vary: Cookie`. Cobre login, recuperação, cadastro, saída e segundo fator.
- **Desligado:** HTML idêntico ao anterior e sem consulta nova.

## 2. Arquivos

`gestor/bibliotecas/aparencias.php`, `gestor/gestor.php`, `gestor/config.php`, `gestor/controladores/arquivo-estatico/arquivo-estatico.php`, `gestor/assets/global/acesso-aparencia.css` e `.js`, `.env` de exemplo, layout sem permissão e variáveis (pt-br e en), componente `perfil-usuario-2fa-campos`, guia `ui-themes` (pt-br e en), `tests/Unit/PHP/Req428AparenciaAcessoTest.php`, `tests/E2E/req428-acesso.spec.js` e `tests/Fixtures/req428/`.

## 3. Revisão independente

| Passada | Parecer | Achados |
| --- | --- | --- |
| 1ª | reprovada | P1: QR do segundo fator ilegível no Escuro. P2: teste sem sessão real. P3: aspa escapada. |
| Correção | feita | Os três achados corrigidos. |
| Reconferência | a preencher | a preencher |

## 4. Aceite

- [x] `@font-face` local aceito; endereço externo e caminho com `..` recusados (PHPUnit).
- [x] Seletor no acesso público, desligado por padrão (PHPUnit e Playwright `req428`).
- [x] Conta e visitante não trocam preferência ao entrar, sair e trocar de conta (Playwright `req428`).
- [ ] Revisão independente aprovada: reconferência a preencher.
- [ ] Suítes completas, derivados e Lab: a preencher.
- [ ] Homologação humana ([roteiro](../PENDENCIAS-HUMANAS-TEMAS.md)).

## 5. Evidências

| Item | Valor |
| --- | --- |
| PHPUnit dos arquivos ligados | 274 testes, OK |
| Playwright `req428` | 10 de 10 |
| Suítes completas (PHPUnit, Vitest, Playwright) | a preencher |
| Derivados e `cli/demo-wasm.allowlist` | a preencher |
| Commits | a preencher |
| Deploy no Lab `https://v3.1-conn2flow.local/` | a preencher |
| Provas no Lab | a preencher |

**Não verificado:** captcha real, OAuth até o provedor, HTTPS (atributo `Secure` do cookie), instalação em subpasta no navegador, Firefox, Safari e leitor de tela.

## 6. Cuidados no commit

`tests/E2E/playwright-report/index.html` e `tests/E2E/test-results/.last-run.json` aparecem modificados pela execução dos testes; não entram no commit. O mesmo vale para `tests/Unit/Python/__pycache__/`.
