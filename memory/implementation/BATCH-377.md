---
id: "BATCH-377"
req: "REQ-367"
title: "Forms: campos cpf, cnpj, cpf_cnpj, cep, dni_nie e ein + Lousa do Dashboard a 60 FPS"
status: "homologated"
date: "2026-12-17"
author: "execution-architect"
target_repo: "conn2flow"
branch: "feat/req-367-forms-tipos-documentos-pt-en-es"
base: "main 8304c48c (gestor-v3.3.0)"
commit: "c49a0eaf (Lousa), a7c3f8c9 (Forms), c0604145 (união com a REQ-371), 3fe07aa4 (derivados)"
pair: "conn2flow:REQ-371 / BATCH-381; conn2flow-site:REQ-269 / BATCH-257"
topology: "triade"
autonomy: "autonomo_monitorado"
summary_short: "Forms: os 6 tipos passaram nos dois Labs (188/188 cada). Lousa: o ganho grande (10,9 → 165 FPS) foi medido só na bancada com a Editbar; no Lab, sem Editbar na página, não houve ganho."
summary_medium: "Espanhol não provado no Lab (o editor de Forms não existe em /es/). Arraste por toque e Lousa no Lab com a Editbar não provados; o CA-4 depende de o Otávio testar no painel com a própria conta."
---

# BATCH-377 — REQ-367 (Forms: documentos e CEP; Lousa a 60 FPS)

- **REQ:** [req-367.md](../human-requests/req-367.md). Pacote final com REQ-371 e REQ-269.
- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`, sem worktree. **Topologia:** um Arquiteto de Execução, até 4 subagentes (Opus: implementação e revisão; Sonnet: mecânico; effort medium). Preflight FEAT-028: código 0. Só Labs locais.
- **Commits:** `c49a0eaf` (Lousa), `a7c3f8c9` (Forms), unidos à REQ-371 por `c0604145`; derivados em `3fe07aa4`.

## Resultado por critério de aceite

| CA | Estado | Base |
| --- | --- | --- |
| CA-1 — 6 tipos no seletor, salvam e recarregam | **Atendido em PT-BR e EN** | Medido nos Labs: Central 188/188 e distribuído 188/188 verificações, a 1280 e 390 px; gravação conferida no banco. **Espanhol não provado**: o editor de Forms não existe em `/es/`. |
| CA-2 — máscara (digitar, colar, Backspace) e alternância em `cpf_cnpj` | **Atendido nos Labs (PT-BR e EN)** | Mesmas 188 verificações por Lab. Correção do IME aprovada pelo revisor, com prova no Chromium por composição emulada; **Android real não provado**. |
| CA-3 — validação real em JS e PHP, mensagens traduzidas | **Atendido** | Medido: 503.646 comparações PHP × JS sem divergência. Nos Labs: erro traduzido exibido e POST inválido sem JavaScript recusado. |
| CA-4 — Lousa fluida sem quebrar snap, rotação e gravação | **Parcial** | Persistência de arrastar, redimensionar e girar OK nos dois Labs. Ganho de FPS: ver §2. **Arraste por toque não provado.** Falta o Otávio arrastar e redimensionar no painel com a própria conta. |
| CA-5 — derivados e suítes | Derivados em `3fe07aa4` | Suítes do Core unido no BATCH-381 (PHPUnit 3029, Vitest 1551). |
| CA-6 — revisão independente e Labs | Revisão: 1ª rodada reprovada, 2ª **aprovada com ressalvas**. Labs: ver acima | |

Homologação humana: **[ ] em aberto**.

## 1. Forms

`cpf`, `cnpj` (inclui o alfanumérico), `cpf_cnpj` (alterna a máscara), `cep`, `dni_nie` (módulo 23) e `ein` (prefixos IRS inválidos recusados). Vazio não obrigatório passa; preenchido, sempre valida. O PHP normaliza e revalida no POST.
**Fontes:** `gestor/bibliotecas/formulario.php`, `gestor/assets/interface/formulario.js`, `gestor/modulos/forms/{forms.widget.php,forms.js,forms.json 1.1.9}`, páginas `forms-adicionar|editar|clonar` (PT-BR e EN), documentação em `ai-workspace/`. **Testes:** `FormsDocumentosReq367Test.php`, `forms.documentos-req367.test.js`, fixtures `req367-*`.
**Revisão (Opus):** 1ª rodada reprovada (`cpf_cnpj` aceitava `52998224725x`; a máscara corrompia o texto em composição/IME). 2ª rodada aprovada com ressalvas.

## 2. Lousa — o ganho depende da Editbar

**Causa dominante (medida):** o observador da Editbar em `dashboard.toolbar.js` refazia a varredura da página a cada mudança de estilo da Lousa (~2.250 `getComputedStyle` por quadro). Fora da lista da REQ. A correção ignora `#dashboard-widgets-grid`. O resto: gesto por quadro (`requestAnimationFrame`), snap calculado no início do gesto, `translate3d`, `will-change` (`dashboard.js:1131`/`:1164`) e iframes sem eventos (`.is-interacting`, `dashboard.js:1132`/`:1161`; regra CSS já existente na `main`).

**Bancada headless, com a Editbar (medido):**

| Caso | CPU 4x: antes → depois | CPU 1x: antes → depois |
| --- | --- | --- |
| Arrastar | 10,9 → 165 FPS | 60,6 → 165 |
| Redimensionar | 11,8 → 164 FPS | 50,3 → 164,6 |

Só a correção da Editbar já leva a ~165 FPS com GPU; o restante aparece no raster e no pior caso sem GPU (redimensionar 4,4 → 52,5 FPS: informado pelo implementador, 1 rodada, sem arquivo de resultado).

**Lab, usuário 1, SEM Editbar na página (GTX 1080 Ti, 5 rodadas, mediana/pior FPS):**

| Caso | Antes | Depois |
| --- | --- | --- |
| Central 4x, arrastar | 122,6 / 117,5 | 121,7 / 82,3 |
| Central 4x, redimensionar | 89,2 / 70 | 76,9 / 59,8 |
| Distribuído 4x, arrastar | 155,8 / 130,7 | 153,4 / 151,3 |
| Distribuído 4x, redimensionar | 130,6 / 118,8 | 135,4 / 132,6 |
| CPU 1x, depois | 160 a 165 | |

**Neste cenário não houve ganho**, e no Central o redimensionar ficou um pouco abaixo do antigo (mediana 76,9 contra 89,2; pior 59,8 contra 70). O código antigo já ficava acima de 60 FPS sem a Editbar. O ganho grande vale para a página com a Editbar; no Lab, isso ainda não foi medido.
**Lousa no Lab com a Editbar: não provada.** A preferência do usuário 1 está ligada, mas `#c2f-site-toolbar` não apareceu em nenhuma rota testada; o motivo não foi identificado. O ganho com a Editbar só está provado na bancada.

## 3. Registros de teste e efeitos nos Labs

- Registros de teste, **inativos**: Central `req367-teste-2612171003-dyg` (13 submissões); distribuído `req367-teste-2612171008-iei` (8 submissões). Nada foi apagado (DEC-136).
- Efeitos: preferência solta `widgets_layout` no usuário 1 do distribuído; `aba_ativa` do usuário 1 pode ter mudado.

## 4. Pendências fora do escopo

Campo `domain` transforma `https://exemplo.com` em `https:exemplo.com` ao digitar; telefone e `domain` embaralham em composição; Lousa não arrasta por toque (falta `touch-action: none` na alça); alça coberta em objeto muito girado; cards da aba Módulos não medidos; "Possui cupom?" de carrinho, loja e outros modelos; resumo lateral do modelo escuro sob o cabeçalho.

## Para homologação

Homologação humana: **[ ] em aberto**. Sem push na `main`, tag, release ou publicação em beta, dev ou produção (DEC-136).

**Fechamento (2026-12-23):** os commits do lote estão na branch de integração `feat/integracao-core-pre-release` (merge `3da456e28`), na `main` desde 2026-12-23 (`c8ba63c49`), sem release; CA-4 segue parcial e a homologação, pendente. Ver a [nota de consolidação](../reports/consolidacao-pre-release-core-2026-12-23.md).

**Homologação:** a raiz de governança registra `homologated` em 2026-12-17; a caixa de assinatura acima não foi marcada. Conferências de tela desta frente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
