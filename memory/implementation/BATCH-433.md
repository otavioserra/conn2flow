---
id: "BATCH-433"
req: "REQ-423"
title: "Rolagem lateral no perfil em 393 px"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/integracao-core-pre-release"
commit: "3f090e44c"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Corrigir os 37 px de rolagem lateral e o botão cortado em /perfil-usuario/ a 393 px sem reestruturar as abas."
---

# BATCH-433: REQ-423

Raiz: worktree `conn2flow-req373`. Origem: BL-119. [REQ-423](../human-requests/temas/onda-6/req-423.md). Publicação só no Lab v3.1, no pipeline único comum aos BATCH-433 a 435.

## Preflight

`mdd req preflight <item> --path <raiz da worktree>`, sem `--warn-only`, em 2026-12-23: REQ-423 código 0 (7 referências encontradas, 0 erros, 1 aviso `outside-roots` do caminho do repositório principal); BL-119 código 0 (1 encontrada, 0 erros, 0 avisos).

## Reprodução

Gestor real sobre SQLite (`tests/E2E/apoio/gestor-sqlite.js`), Chromium; flag desligada, Original, Clássico, Claro e Escuro, pt-br e en, 320/360/393/768/1280, abas dados, seguranca, sessoes e personalizacoes (200 medidas, antes da edição). O Lab não foi usado. Excesso `scrollWidth - clientWidth` da aba Dados, igual nos cinco estados de aparência:

| Idioma | 393 | 360 | 320 | 768 / 1280 |
|---|---|---|---|---|
| pt-br | 37 | 70 | 110 | 0 |
| en | 0 | 7 | 47 | 0 |

O botão cortado a 393 px é `[data-perfil-avatar-galeria]` (276 px de largura, borda direita em x=430). Em telas menores ou em en também saíam do cartão `[data-perfil-excluir-abrir]` e `[data-perfil-avatar-enviar]`.

## Causa

`gestor/assets/interface/controles.css` (REQ-242) define `.c2fc-botao { white-space: nowrap; }`, e a coluna do cartão do avatar (`min-w-0 flex-1`) fica espremida ao lado do avatar de 80 px em vez de descer.

## Mudança

Quatro linhas em `gestor/assets/interface/controles.css`, comentadas com REQ-423, depois de `.c2fc-botao-compacto svg`. Limitadas a `[data-perfil-avatar]` e `[data-perfil-excluir]`; a regra da REQ-242 não mudou. Sem HTML, JSON, CSS precompilado nem abas, por isso sem conflito com a frente do Sistema. Teste novo: `tests/E2E/req423-perfil-largura.spec.js`.

Em telas estreitas o avatar passa a ficar acima do texto e dos botões, e o rótulo de excluir conta ocupa duas linhas a 393 px em pt-br.

## Provas

- E2E novo, 240 medidas (flag desligada e todos os temas, pt-br e en, cinco larguras, com "Remover foto" revelado): sem a correção (folha do HEAD) 126 falhas; com ela 0 falhas, 1 teste aprovado.
- Cartões do avatar (com e sem "Remover foto") e de exclusão a 768 e 1280, seis aparências e dois idiomas: 72 capturas antes/depois idênticas byte a byte.
- A 393 px, aba api-tokens (vazia, formulário, chave criada, lista) e diálogos de revogar chave, excluir conta, galeria, remover foto e encerrar sessões, em pt-br e en: excesso 0 e nada fora do cartão ou do diálogo.
- Vitest (arquivos que citam `controles.css` ou o perfil): 44 arquivos, 723 aprovados, 2 ignorados.
- PHPUnit (Unit e Integration que citam os mesmos): 581 testes, 5493 asserções, OK, com `OPENSSL_CONF` mínimo (sem ele, 6 falhas de geração de chave do PHP no Windows).
- E2E relacionados: 10 arquivos, 186 aprovados e 3 pulados (8,9 min)

Evidências em `memory/raw/active/req423/`.

## Bateria Linux do 2aeae34d6: `personalizacoes 768 pt-br: página +50`

- **Causa:** corrida do teste. O elemento é o sublinhado das abas (`span.c2fc-indicador-deslizante`, absoluto, `opacity: 0`), ainda em `--c2fc-ind-x: 600px` / `w: 177px`, posição de quando a janela estava a 1280. Ao passar de menos de 640 para 768 ele só é reposicionado pelo `ResizeObserver` + `requestAnimationFrame` de `controles.js`; o teste media antes. No Linux a fonte é mais larga e 600 + 177 passa de 768 (818).
- **Não é regressão:** com a folha anterior à REQ-423 o mesmo +50 aparece (6 vezes), com o teste sem espera.
- **Para quem usa:** no estado assentado (3 quadros), Linux e Windows, pt-br e en, texto a 100%, 125% e 150%, 320 a 1280 (inclusive 640, 700, 800, 900, 960, 1023 e 1024): `personalizacoes` a 768 sempre 0. Só ao alargar a janela pode haver um quadro com 50 px a mais, de elemento invisível. Nada mudou em `controles.css`.
- **Correção:** o spec espera três quadros depois de cada mudança de largura; a asserção é a mesma.
- **Linux:** spec do commit, folha nova, 6 falhas em todas as execuções; spec corrigido, 5 de 5 aprovadas (240 medidas, 0 falhas); spec corrigido com a folha antiga, 144 falhas, todas na aba Dados.
- **Windows:** spec corrigido, 0 falhas; com a folha antiga, 126.
- **Achado fora do perfil:** com texto a 150% e janela de 320, o botão do usuário na barra superior do painel passa 16 px (até 33 px numa medida do Linux). Existe também sem a REQ-423; não corrigido.

## Complemento: cantos do cartão "Dados cadastrais"

- **Visto:** com zoom (tema Escuro, 1440, 768 e 393), as células retas do `<dl>` cobriam o arco da borda nos dois cantos de baixo, e a borda aparecia interrompida. Não havia falta de respiro (rótulos e título a 17 px da borda), fundo sobrando na lateral nem problema nos cantos de cima. Acontece em todas as aparências.
- **Mudança:** `overflow-hidden` no cartão, em `perfil-usuario.html` pt-br e en. A classe já estava no precompilado. O cartão só tem título e texto, sem foco, dica nem menu.
- **Provas:** o E2E ganhou a verificação dos dois cantos por `elementFromPoint`: antes, 120 falhas; depois, 240 medidas e 0 falhas. 30 capturas antes/depois (cinco aparências, pt-br e en, 393/768/1440) diferem apenas nos cantos de baixo; excesso lateral 0. PHPUnit que cita o perfil: OK.
- **Outros cartões:** nenhum outro bloco arredondado do perfil, nas quatro abas medidas, tem filho pintado chegando ao canto sem recorte.
- **Pendente:** derivados e publicação com a coordenação. Capturas em `memory/raw/active/req423/dl/`.

## Resíduos

- Publicação no Lab v3.1, allowlist do Demo WASM (hash LF novo de `controles.css`: `ade44bdbb7c413a41c2fb974c3a98711754750eea7eb03822fdca1f2f0338054`), versões de assets, índices, checklist, pendências humanas e commit ficam com a coordenação. Não existe `controles.min.css`.
- O envio de foto falha no harness SQLite ("Não foi possível salvar a foto de perfil"); causa não investigada. Os botões com foto foram medidos revelando "Remover foto".
- Não medidos: o conteúdo novo do Sistema (`feat/req-374-sistema`, inclusive o diálogo de reautenticação) e o 2FA além do estado inicial.
- Falta revisão independente (Opus 5.6) e homologação humana.

## Fechamento

Commit do lote: `3f090e44c` e o ajuste do teste em `8ada540ac`. Versões de assets e 10 entradas da allowlist do Demo em `2aeae34d6`; ajustes de teste em `8ada540ac`. Commits locais.

- **Bateria Linux LF:** a 1ª rodada (`2aeae34d6`) teve 2 falhas, ambas de teste: corrida no `req423` (sublinhado das abas a 768 px) e prazo de 5 s no `req373-ponte-utilities` (agora 30 s). A 2ª, completa, em `8ada540ac`: PHPUnit 3253, 0 falhas, 12 pulados; Playwright 378, 0 falhas, 5 pulados; Vitest 1823, 0 falhas, 2 pulados; 400 s, código 0. Inclui `DemoWasmBundleTest` e `demo-wasm.spec.js` ([resumo](../raw/active/integracao-pre-release/bateria/resultados/8ada540ac/resumo.txt)). CI não executada.
- **Pipeline único no v3.1** (`8ada540ac`): código 0, 22,9 s, banco +0 ~0, 0 órfãos, `css:rebuild` 0 erros; o `ERROR DocumentRoot não informado` do build local é benigno ([log](../raw/active/onda-6/pipeline-v31.log)). `conn2flow.local` e o distribuído não foram tocados.
- **Bateria final** (`26f9f0a0b`): PHPUnit 3253, 0 falhas, 12 pulados; Playwright 397, 0 falhas, 14 pulados (9 são os de Firefox, que não existe no Lab Linux; no Windows passaram); Vitest 1824, 0 falhas, 2 pulados; 364 s ([resumo](../raw/active/integracao-pre-release/bateria/resultados/26f9f0a0b/resumo.txt)). CI não executada.
- **2ª publicação no v3.1** (`26f9f0a0b`, porque a 1ª conferência reprovou a repetição de CSRF em XHR/jQuery): código 0, 14,4 s, banco +0 ~0, foto igual ([log](../raw/active/onda-6/pipeline-v31-2.log)).
- **Conferência no Lab** (`8ada540ac`): REQ-423 conferida, 190 medições, 0 rolagem lateral e 0 botão cortado.

Homologado provisoriamente em 2026-12-23 por instrução do humano; a conferência é dele, no fim: [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
