# Validação — lotes concluídos (BATCH-280, 304, 345 e 348)

Seções movidas de [VALIDATION-CHECKLIST.md](../VALIDATION-CHECKLIST.md) em 2026-12-22.

## BATCH-348 — REQ-339

- [x] CA-1. Seleção de imagem real no Catálogo 3D a partir de `/3d-catalog/`. `admin-arquivos` do cliente lista os itens, a seleção preenche o campo e Cancelar e Escape fecham o diálogo. Um backdrop enquanto aberto e nenhum ao concluir.
- [x] CA-2. Recarregamento sem cache no Chromium com o widget ativo no Central. Widget presente na página direta e ausente no painel distribuído, sem recusas `X-Frame-Options`. A configuração foi restaurada.
- [x] CA-3. Chromium nos três alvos do Lab, pilares da REQ-338, Vitest completo 791/791 e PHPUnit focado e de integração no Linux. Scanner, fail-closed e tetos com gzip cobertos na suíte distribuída.
- [x] CA-4. `main`, `3.1` e a tag anotada `gestor-v3.1.3` atualizadas em `origin`, sem Modo Demo na tag. Documentação sincronizada e Release Gestor verde com ZIP e SHA-256 válidos e Latest confirmada. [Workflow](https://github.com/otavioserra/conn2flow/actions/runs/48047621718)
- [x] CA-5. Produção, beta e Dev preservados. Recibo e `CURRENT.md` atualizados.

[Relatório](../../implementation/BATCH-348.md) · [Roteiro Chromium](req339-lab.cjs) · [Resultado](req339-lab.json)

## BATCH-345 — REQ-336

- [x] CA-1 admin ➔ logout ➔ operador ➔ logout ➔ admin sem login do Central (Distribuído e SnapPhoton, Chromium).
- [x] CA-2 Desconectar apaga o bundle e pausa todos até a reconexão (PHPUnit).
- [x] CA-3 AES-256-GCM no banco, sem token em claro, lock por `app_id`.
- [x] CA-4 PHPUnit Linux 2.261/0 falhas, Vitest 777/777.
- [x] CA-5 Publicado nos 3 Labs.

[Relatório](../../implementation/BATCH-345.md) · [Chromium](req336-lab.json)

## BATCH-304 — REQ-296

- [x] Fixture de upload substituída por PHP inofensivo, preservando as sete rejeições por extensão.
- [x] PHPUnit no Windows: **OK (8 tests, 46 assertions)**, saída 0.
- [x] `gestor/bibliotecas/arquivo.php` sem alterações; `git diff --check` sem erros.
- [x] Defender: log operacional acessível e habilitado; zero eventos 1116 desde o início do teste (2026-10-28 12:17:05 -03:00) na consulta após a execução.
- [x] Auto-revisão solo e commit pontual da fixture `8b077602`.
- [x] Homologação humana (merged to main).

Relatório: [BATCH-304](../../implementation/BATCH-304.md).

---

## BATCH-280 — REQ-271

- [x] `pagamentos_com_trava()` em `gestor/bibliotecas/stripe.php`; `gestor/bibliotecas/pagamentos.php` removido com `git rm`.
- [x] Fixture REQ-265 carrega `gestor_incluir_biblioteca('stripe')`; `PaymentsReq265Test` OK.
- [x] PHPUnit completo no `lab`: 1.788 testes, 1 falha anterior e alheia (`MemoryDualReq266Test`, 41/45 skills).
- [x] Lab: `project:update-all conn2flow-site-local --skip-css` saída 0; `stripe.php` publicado define a função; sem novo fatal no `php-error.log`.
- [x] Sobra remota `bibliotecas/pagamentos.php` removida e `public_html/dist` em `755 admin:www-data` (via `ssh lab`).
- [x] Homologação assinada em 14/10/2026 pelo agente, por instrução expressa do Humano.

---
