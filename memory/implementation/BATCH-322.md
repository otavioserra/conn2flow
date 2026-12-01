---
id: "BATCH-322"
title: "REQ-313 — Compensação da Editbar e bundles Tailwind administrativos"
status: "implemented-pending-review"
date: "2026-12-01"
author: "executor"
target_repo: "conn2flow"
request: "REQ-313"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Corrige o deslocamento da Editbar e inclui as dependências dos layouts no CSS das páginas."
summary_medium: "Vitest, PHPUnit, minificação e Chrome isolado passaram. O pipeline compilou os recursos do Core e parou na sincronização do ambiente Docker local."
---

# BATCH-322 — REQ-313

- **Repositório e raiz** `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`.
- **Branch** `fix/req-313-editbar-offset-e-topbar-tailwind`, criada de `1ba23895` com `main` e `origin/main` alinhadas.
- **Briefing** [REQ-313](../human-requests/req-313.md).

## Live Todo List

- [x] Conferir a REQ-313 e criar a branch de trabalho.
- [x] Corrigir a medição de estilos da Editbar e cobrir a regressão no Vitest.
- [x] Propagar os metadados dos layouts e cobrir a regressão no PHPUnit.
- [x] Minificar, compilar e confirmar a consistência de CSS, manifesto e seeds.
- [x] Validar a geometria e os estilos computados no Chrome com os artefatos compilados.
- [ ] Concluir a atualização do ambiente de testes e inspecionar as duas rotas autenticadas.
- [x] Registrar as evidências, atualizar os índices e preparar o handoff ao Macro-Arquiteto.

## Rodada 1 — implementação e validação

| Verificação | Resultado |
| --- | --- |
| `npm test` | 746 testes em 67 arquivos, saída 0. O Happy DOM emitiu diagnósticos de carregamento de iframes e conexões de teste. |
| PHPUnit focado | 59 testes, 2.707 asserções, saída 0, quatro depreciações do PHPUnit. Filtro `TailwindRecursosTest\|LayoutAdministrativoTailwindTest\|Req204LayoutMultiPerfilTest\|AssetsDistReq028Test`. |
| `php cli/c2f.php assets:minify` e `assets:minify --verificar` | Derivado da Editbar atualizado, 75 fontes verificadas e zero derivados desatualizados. Cache da barra passa a usar o token do módulo `b3f172d067246391`, inclusive em página pública sem o módulo pré-carregado. Dashboard em `1.0.32` e fallback da biblioteca em `1.5.18`. |
| Compilação da etapa 2 de `./c2f manager:update-all` | 527 recursos descobertos, 243 recompilados e 284 em cache. 242 CSS versionados mudaram. A verificação PHPUnit encontrou as seis utilities, fontes da topbar e hashes consistentes com `PaginasData.json` em 214 bundles administrativos (107 por idioma). Quatro registros de listagem sem HTML de autoria e com CSS vazio ficaram fora da contagem. |
| Chrome isolado | [Script](../validation/req-313-browser.cjs) e [resultados](../validation/req-313-browser.json). Os 16 cenários cruzam pt-br/en, larguras de 1280/390 px, scroll de 0/100 px e Editbar fechada/aberta/fechada. Topbar sticky de 64 px, y=30/74/30, subnav em y=94/138/94, fundo com alfa 0,95 e gaps/paddings de 12/16 e 8/12 px. |
| Sincronização local do pipeline | `./c2f manager:update-all` em foreground no Git Bash encerrou com saída 1 na etapa 4. A etapa 3 também reportou falha. O rsync sob Git Bash interpretou `C:` como host remoto em uma sonda de leitura. O Git Bash não resolveu `docker` e, na distro Ubuntu, o inventário Docker não continha `conn2flow-app`. O JS minificado do espelho manteve o hash anterior. As etapas 5 e 6 ficaram pendentes. |

O diff preserva o manifesto da minificação, o manifesto Tailwind e os seeds de páginas. Os efeitos do gerador sobre tokens de outros módulos, versões de Alvos IA e timestamp do schema foram revertidos na árvore de trabalho por estarem fora da REQ.

## Handoff ao Macro-Arquiteto

- **Projeto e raiz** `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`.
- **REQ, lote e branch** REQ-313, BATCH-322, `fix/req-313-editbar-offset-e-topbar-tailwind`.
- **Topologia e autonomia** `dupla` / `autonomo_monitorado`.
- **Estado técnico** As duas correções estão no diff local. A medição da Editbar suspende os seletores legados e descarta as mutações da troca temporária. O compilador resolve os metadados herdados com guarda por escopo, módulo, idioma, tipo e ID. Os testes e a compilação de autoria passaram.
- **Evidências** [Checklist](../validation/VALIDATION-CHECKLIST.md), [medições do Chrome](../validation/req-313-browser.json) e resultados dos comandos nesta rodada.
- **Continuidade** Revisar o diff da REQ-313 e a abrangência dos bundles. Após disponibilizar o destino do pipeline local, executar `./c2f manager:update-all` e medir a Editbar em `https://conn2flow.local/` e a topbar em `https://distribuido-conn2flow.local/dashboard/` com sessão autenticada. Homologação humana pendente.
- **Recibo** Handoff registrado neste lote. O MCP Hub de despacho não estava disponível. Branch local sem commit ou push.
