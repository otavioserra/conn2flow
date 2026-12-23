---
id: "BATCH-381"
req: "REQ-371"
title: "Core pré-produção gestor-v3.3.1: choques UTF-8, carga dupla no distribuído, 404 do Gravatar, versão de página e aria-describedby nos switches"
status: "homologated"
date: "2026-12-17"
author: "execution-architect"
target_repo: "conn2flow"
branch: "feat/req-371-core-pre-producao-3-3-1"
base: "aad126d3 (intake) sobre main 8304c48c (gestor-v3.3.0)"
commit: "aad126d3, 595bcdef, 9cea292f, 83c96c81, 735c9530, 3fe07aa4"
pair: "conn2flow:REQ-367 / BATCH-377; conn2flow-site:REQ-269 / BATCH-257"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
summary_short: "Choques, carga única do iframe (com a detecção ligada), versão de página, Gravatar e switches provados nos Labs. Suíte do Core: PHPUnit 3029/0 falhas, Vitest 1551/1551."
summary_medium: "A causa dos choques é a conexão utf8 de 3 bytes do banco.php instalado, não a ordem da migration. O ALTER não foi provado no Lab. O deploy não exercitou a correção dos choques (nenhum choque novo)."
---

# BATCH-381 — REQ-371 (Core pré-produção, gestor-v3.3.1)

- **REQ:** [req-371.md](../human-requests/req-371.md). **Raiz original:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. **Worktree:** `C:\Users\otavi\c2f-wt\req-371`, por duas frentes simultâneas no Core (REQ-367 e REQ-371); `vendor` e `node_modules` são junctions. Remoção da worktree só depois da homologação, com auditoria de trabalho único e junctions.
- **Topologia:** um Arquiteto de Execução, até 4 subagentes (Opus: implementação e revisão; Sonnet: mecânico; effort medium). Preflight FEAT-028: código 0. Só Labs locais.
- **Commits:** `aad126d3` (intake), `595bcdef`, `9cea292f`, `83c96c81`, `735c9530`, `3fe07aa4` (derivados, comum à REQ-367).

## Validação do Core unido

- **PHPUnit:** 3029 testes, 34397 asserções, 0 falhas, 8 pulados por ambiente. **Vitest:** 1551/1551.
- **Deploy nos Labs:** Central 21,7 s; distribuído 10,8 s. Protegidas iguais; nenhuma retirada. **Nenhum choque novo**, logo o deploy não exercitou a correção dos choques.

## Resultado por critério de aceite

| CA | Estado | Base |
| --- | --- | --- |
| CA-1 — choques com acento e emoji gravam sem erro | **Atendido por prova direta no banco; não por atualização real** | Nos dois Labs: erro 1366 reproduzido na conexão antiga; gravação com bytes idênticos pelas funções novas; `ROLLBACK`, contagem igual. Os logs reais de 24/11, 25/11 e 03/12 confirmam a causa (🧩 em `PromptsIaData.json`). **O `ALTER` não foi provado no Lab**: a tabela já estava em utf8mb4; está coberto em MariaDB e MySQL descartáveis. |
| CA-2 — 1 única carga na primeira abertura do distribuído | **Atendido nos 2 Labs** | Com `LANGUAGE_AUTO_DETECT=true` no Central (`ca2_exercitado: true`, 0 falhas, saída 0): iframe com `frame`/`embed`/`run` = 1 e detecção desligada dentro do iframe; `POST /` = 1 POST, 200, sem recarga. `.env` restaurado com hash idêntico e `LANGUAGE_AUTO_DETECT=false`. Evidência: `ev/f2.out`. |
| CA-3 — 0 erros 404 do Gravatar | **Atendido** | Sem 404 e sem chamada do navegador ao Gravatar. **Perfil do usuário 38 não provado**: redireciona para si mesmo, já antes deste pacote. |
| CA-4 — conteúdo igual nunca rebaixa a versão | **Atendido** | Igual mantém; diferente segue o pacote; 1904 e 374 páginas reais intactas. O código da 3.3.0 falha em 8 de 14 casos. |
| CA-5 — switches com rótulo visível ganham descrição | **Atendido** | 0 falha em `aria-describedby`, 0 id duplicado, teclado OK. A 390 px a árvore de acessibilidade cobriu só parte; o resto foi conferido no DOM. Observação: selo "Padrão" em `languages[]`. |
| CA-6 — derivados, suítes, revisão, Labs | Derivados em `3fe07aa4`; suítes acima | Revisão: 1ª rodada reprovada (observador dos switches quebrava 2 testes da REQ-360), 2ª aprovou as 5 frentes com ressalvas. Revisão de `global.js` e do filtro de choques: aprovados com ressalvas; a recarga após POST, apontada por ela, foi corrigida. |

Homologação humana: **[ ] em aberto**.

## 1. Choques da atualização (1.1)

**Causa (lida no código e confirmada nos logs reais):** o atualizador abre a conexão com o `banco.php` instalado, que até a 3.2 pedia `utf8` (3 bytes). O servidor recusa emoji nessa conexão mesmo com a coluna em utf8mb4 (erro 1366). Acento sempre gravou; só caracteres de 4 bytes falharam: 12 choques no beta e 14 no dev, na 3.2 → 3.3. **As notas da release 3.3.0 que culpam a ordem da migration estão erradas.** O log bruto do beta/dev não foi obtido.
**Correção:** `instalacao_choques_preparar_banco()` (em `instalacao-manifesto.php`, que vem no pacote novo) força `utf8mb4` na conexão e converte a tabela se preciso; sem utf8mb4, o choque com emoji fica retido em `installation/choques/`, com erro no log. Consequência da frente (achado 2 da 2ª revisão): o filtro de pendentes também casa o choque já resolvido da mesma entrega.
**Limite:** sem reparo retroativo dos choques perdidos no beta e no dev.

## 2. Carga dupla no distribuído (1.2)

**Causa (lida; hipótese, mas a correção foi exercitada com a detecção ligada):** `LANGUAGE_AUTO_DETECT` agindo dentro do iframe, cujo idioma vem do site em volta; o `location.reload()` não trocava nada e carregava o módulo duas vezes. **A configuração do beta não foi consultada.**
**Correção:** `modulo_distribuido_idioma_cliente()` desliga widget e detecção no iframe. **Única ampliação de escopo**, autorizada pelo Engenheiro Chefe em 2026-12-17: recarga infinita da detecção em `global.js`, defeito desde a 3.1.0 (no máximo 1 recarga automática por aba; escolha manual vence a detecção).
Prova com a detecção ligada: ver CA-2.

## 3. Gravatar (1.3)

O servidor confirma antes se a conta tem foto (timeout de 1 s de conexão e 2 s no total, destino fixo, depois da resposta) e guarda o resultado em `usuarios_preferencias`, chave interna `avatar_gravatar_verificacao`, por 24 h (15 min se a rede falhar). Só então a página recebe a URL; senão vale o fallback. Consequências da frente: a chave reservada (menor 10 da revisão) impede que `dashboard_preferencias_salvar` a grave; `d=mp` evita 404 se a foto for apagada durante o cache. Sem tabela nova.

## 4. Versão de página (1.4)

`db_data_preservar_versao()` remove `versao` do diff quando seria menor e o conteúdo gravado não muda; conteúdo diferente segue a versão do pacote. **Sem reparo retroativo da versão 9** da página raiz do dev.

## 5. Switches (1.5)

Com rótulo visível e dica diferente, o nome acessível é o texto visível e a dica vira descrição (`aria-describedby` para um `<span hidden>` irmão); `data-c2f-dica` preservado. Fontes: `controles.php`, `controles.js`.

## Para homologação

Homologação humana: **[ ] em aberto**. Release `gestor-v3.3.1`, push na `main`, tag e publicação em beta, dev ou produção: fora do escopo, só com autorização do Engenheiro Chefe (DEC-136).

**Fechamento (2026-12-23):** os commits do lote estão na branch de integração `feat/integracao-core-pre-release` (merge `3da456e28`), na `main` desde 2026-12-23 (`c8ba63c49`), sem release; a reserva da chave do Gravatar foi recomposta em `d716aa988`; homologação pendente. Ver a [nota de consolidação](../reports/consolidacao-pre-release-core-2026-12-23.md).

**Homologação:** a raiz de governança registra `homologated` em 2026-12-17; a caixa de assinatura acima não foi marcada. Conferências de tela desta frente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
