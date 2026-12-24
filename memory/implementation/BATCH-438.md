---
id: "BATCH-438"
req: "REQ-428"
title: "Fontes instaladas no servidor e aparência no acesso público (BL-098)"
status: "homologated-pending-human-check"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Fontes woff2 locais no motor de aparência e seletor no acesso público; publicado no Lab v3.1, falta a conferência humana."
summary_medium: "Revisão aprovada na reconferência, suítes completas sem falha, derivados, commits locais sem push e publicação no Lab v3.1.
Homologação é do humano."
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
| Reconferência | aprovada | Sem achado aberto. Um P3 visual foi para o [BL-153](../backlog/temas/BL-153-logo-projeto-nome-padrao-escuro.md). |

## 4. Aceite

- [x] `@font-face` local aceito; endereço externo e caminho com `..` recusados (PHPUnit).
- [x] Seletor no acesso público, desligado por padrão (PHPUnit e Playwright `req428`).
- [x] Conta e visitante não trocam preferência ao entrar, sair e trocar de conta (Playwright `req428`).
- [x] Revisão independente aprovada na reconferência.
- [x] Suítes completas, derivados e provas no Lab (limites abaixo).
- [ ] Homologação humana ([roteiro](../PENDENCIAS-HUMANAS-TEMAS.md)).

## 5. Evidências

| Item | Valor |
| --- | --- |
| PHPUnit dos arquivos ligados | 274 testes, OK |
| Playwright `req428` | 10 de 10 |
| Suítes completas | PHPUnit Linux 3336 testes, 43322 asserções, 0 falhas, 12 pulados; Vitest 1877 passam, 2 pulados; Playwright 47 passam, 2 pulados e 1 falha do próprio teste da onda, corrigida, com as suítes afetadas repetidas e verdes |
| Derivados e `cli/demo-wasm.allowlist` | gerados. Desvio: o gerador rodou 3 vezes, e não uma (conferência e correção de versões que subiram duas vezes) |
| Commits | `231ccd889` (código), `ea2572460` (documentos), `c87aea16d` (derivados); locais, sem push |
| Deploy no Lab `https://v3.1-conn2flow.local/` | 24/12/2026, 07:26:52 a 07:27:41, uma execução de `project:update-all`, código 0; só no Lab |
| Provas no Lab | ver a seção abaixo |

### Provas no Lab

- `.woff2` de `/dist/fonts/themes/` com 200, `font/woff2` e ETag.
- Acesso público: sem piscar o tema errado, cookie `Secure` e `SameSite=Lax`, a escolha da conta não passa para o visitante.
- Nenhum erro de console ou HTTP e nenhuma variável crua. O único pedido externo do painel é a logomarca `conn2flow.com/project/logomarca.webp`, que já existia.
- `ACCESS_APPEARANCE_ENABLED=true` só no `.env` do Lab, com cópia do arquivo ao lado. O padrão do Core continua `false`.
- Antes e depois da publicação: 976 choques pendentes com o mesmo hash (`92602c46…`), temas iguais e 276 migrations.
- Cópia de segurança em `/home/u11/backup-onda-8` (contém segredos, não sai do Lab); a cópia anterior ficou intacta. A restauração nunca foi ensaiada.
- Resíduo de ensaio: linhas 254, 255 e 262 de `usuarios_preferencias`.

### Falha sem causa conhecida

Dois testes falharam uma vez cada durante a onda e depois passaram 5 de 5, sem causa conhecida: `req399-servidor` "flag ligada no Original" e `req429` "perfil: grava pela tela".

**Não verificado:** login com senha válida e segundo fator no Lab (o segundo fator foi provado no ambiente local com sessão real), OAuth até o provedor, captcha real, espanhol (o Lab não tem o idioma), Firefox, Safari, leitor de tela e instalação em subpasta.

## 6. Cuidados no commit

`tests/E2E/playwright-report/index.html` e `tests/E2E/test-results/.last-run.json` aparecem modificados pela execução dos testes; não entram no commit. O mesmo vale para `tests/Unit/Python/__pycache__/`.
