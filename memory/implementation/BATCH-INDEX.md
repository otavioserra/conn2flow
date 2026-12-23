# Batch Index

Este arquivo controla o estado dos batches do `conn2flow` no modelo SDD.

## Status usados aqui

- `complete`: batch fechado e validado
- `ready-for-intake`: próximo slice reservado, aguardando intake humano classificado
- `in-progress`: implementação em andamento
- `blocked`: depende de decisão, requisito ou validação adicional

## Batches

| Batch | Status | Escopo | Alvo de validação | Observações |
| --- | --- | --- | --- | --- |
| BATCH-430 | implemented-pending-homologation | REQ-420 · papéis públicos opcionais `--c2fc-acao-sobre` e `--c2fc-lateral-foco`; foco do Claro acima de 3:1 | Borda em foco 3,22; tema antigo sem os papéis igual | [BATCH-430.md](BATCH-430.md); commit `776c00256` |
| BATCH-429 | implemented-pending-homologation | REQ-419 · janela `?paginaIframe=sim` segue o tema quando o layout original aderiu | `req419` 11 de 11; Lab sem defeito na janela de imagens | [BATCH-429.md](BATCH-429.md); commit `e694139cc` |
| BATCH-428 | implemented-pending-homologation | REQ-418 · cartão com imagem sem cor visível no Escuro | Original, Claro e Clássico idênticos | [BATCH-428.md](BATCH-428.md); commit `67e13f268` |
| BATCH-427 | implemented-pending-homologation | REQ-417 · botão de selecionar arquivo legível em hover no Escuro | Contraste 1,67 para 9,97 | [BATCH-427.md](BATCH-427.md); commit `b0208522e` |
| BATCH-426 | implemented-pending-homologation | REQ-416 · menus e painéis da Editbar no Escuro por `--c2f-tb-*` | Pior texto 7,77; 20 comparações idênticas; pipeline e bateria Linux | [BATCH-426.md](BATCH-426.md); commit `95f2b53de` |
| BATCH-425 | implemented-pending-homologation | REQ-415 · cinco migrations que faltavam na allowlist do Demo WASM | Linux 8 de 8 e Windows 5 de 5; CI não executada | [BATCH-425.md](BATCH-425.md); commit `4efe8b7a1` |
| BATCH-396 | merged-pending-release | REQ-386 · cron resiliente: `wait_timeout` da sessão, contratação distribuída sem rede na trava, prazos `confirmar` < `abrir`, `cron_log` por acréscimo e trava ocupada × falha de banco | PHPUnit LF 2967/0 falhas; dois Labs, tick rastreado por `strace` | [BATCH-396.md](BATCH-396.md); `c4d90fbd` na `main` local, sem push |
| BATCH-382 | in-progress | REQ-372 · flag `site-toolbar-desabilitada` retira a Editbar só do pagamento embutido (iframe não editável); widgets do `/dashboard/` em 393 px: encolhimento vem da emulação do Chrome 159, dashboard sem alteração | PHPUnit `Req372` 7/7, Vitest 1551/1551, suíte completa com 1 falha pré-existente (`MemoryDualReq266Test`, 49 x 50 skills, REQ-116); Labs `conn2flow.local` e `distribuido-conn2flow.local`; pendentes: Editbar no quadro após deploy da REQ-270, iPhone físico e homologação humana | [BATCH-382.md](BATCH-382.md); commit `d153c723` (local); par Site BATCH-258 |
| BATCH-381 | implemented-pending-homologation | REQ-371 · Core pré-produção (gestor-v3.3.1): choques de atualização com emoji (causa: conexão `utf8` de 3 bytes do `banco.php` antigo, não a ordem da migration), carga única do iframe distribuído e fim da recarga infinita da detecção de idioma, Gravatar sem 404, versão de página nunca rebaixada com conteúdo igual e `aria-describedby` nos switches | PHPUnit 3029 (0 falhas), Vitest 1551/1551, revisão Opus aprovada com ressalvas, 2 Labs com Chromium | [BATCH-381.md](BATCH-381.md); commits `aad126d3`…`3fe07aa4`; par Site BATCH-257 |
| BATCH-377 | implemented-pending-homologation | REQ-367 · Forms com `cpf`, `cnpj`, `cpf_cnpj`, `cep`, `dni_nie` e `ein` (máscara e validação JS+PHP) e Lousa do Dashboard (observador da Editbar, gesto por quadro, `translate3d`) | Forms 188/188 em cada Lab (PT-BR e EN; ES não provado); Lousa: 10,9 → 165 FPS só na bancada com Editbar, sem ganho no Lab sem Editbar; CA-4 parcial | [BATCH-377.md](BATCH-377.md); `c49a0eaf`, `a7c3f8c9`, união `c0604145`; par Site BATCH-257 |
| BATCH-380 | implemented-pending-homologation | REQ-370 · canal distribuído sem N+1: cache de `banco_campos_nomes` por destino (limpo em DDL), memo seguro em `banco_distribuido_query`, `banco_distribuido_lote`/`queries[]` no `/db` com travas fail-closed e fallback para site antigo, `X-C2F-Dist-Db-Stats` + alerta N+1, addons do CodeMirror no vendor | PHPUnit 2939 (só falhas OpenSSL do Windows, 4/4 com `OPENSSL_CONF`), Vitest 1410/1410, revisão Opus liberada, 2 Labs; view 107 → 14 POSTs, 0,73 → 0,21 s | [BATCH-380.md](BATCH-380.md); commit `3513de57`; par Site BATCH-254 |
| BATCH-379 | implemented-pending-homologation | REQ-369 · UI 3.0 mobile no iPhone (Logo Ícone na Editbar/Topbar sem colisão com o Ctrl+K, dropdowns contidos, × na paleta), Logo Ícone e Favicon em `admin-environment`, dica + `aria-label` em todos os 223 switches do Core e loading de navegação no iframe distribuído (BL-093, capacidade `navloading`) | Vitest 1410/1410, PHPUnit 2917 (Windows) com derivados renovados, revisão Opus (F4 aprovada na 2ª passada), Chromium 2 Labs 375/393/1280 | [BATCH-379.md](BATCH-379.md) |
| BATCH-378 | diagnosed-pending-architect | REQ-368 · diagnóstico de latência do distribuído (somente leitura, sem deploy): `subscriptions` faz 99–107 POSTs SQL síncronos Central → cliente por tela (hidratação N+1 + `SHOW COLUMNS` sem cache) | cold + 3 warm curl/Chromium, contagem no access log | [BATCH-378.md](BATCH-378.md); plano P0 Core (`banco_campos_nomes` com cache) + Site (hidratação em lote) aguardando REQ de fix |
| BATCH-376 | implemented-pending-homologation | REQ-366 · UI 3.0 Core: P0 do Editor HTML (painéis presos atrás do `<dialog>` top layer), motor de dica flutuante `fixed`/popover com colisão de viewport, selects da Topbar, switches/cor e dicas em admin-categorias/arquivos/templates/publisher-highlights | Vitest 1339/1339, PHPUnit LF 2896/0, Chromium 2 Labs 1280/393/375, revisão 2ª passada aprovada | [BATCH-376.md](BATCH-376.md); ponta `caf78aa0` |
| BATCH-374 | implemented-pending-homologation | REQ-364 · avatar nativo (migration `usuarios.avatar`, galeria/upload GD/Gravatar, Topbar e Editbar ao vivo) e aba Personalizações (`editbar_ativa` em `gestor.php`, movimento reduzido, Dashboard) | idem + GD real no `ssh lab` 34/34 | [BATCH-374.md](BATCH-374.md); `e4dab0e0`; par Site REQ-263 |
| BATCH-373 | implemented-pending-homologation | REQ-363 · Editbar sem scroll horizontal: overflow por medição real nas duas barras, menu "•••" com ícone+rótulo, `pushHeight` | idem; 375/393 sw=cw, 1280 sem recolhimento | [BATCH-373.md](BATCH-373.md); `cf5e9cc8` |
| BATCH-375 | implemented-pending-homologation | REQ-365 · UI 3.0 polimento: dica acima das abas/indicador FLIP, `data-c2f-dica` + `aria-label` bilíngues (topbar, sidebar, componentes e ~20 módulos), busca sem resultado animada sem piscar, modal `Configurações do widget` contido sob a Editbar | [BATCH-375.md](BATCH-375.md) | Vitest 1235/1235; PHPUnit LF no `ssh lab` 2799, 0 falhas; revisão Opus (0 bloqueantes; 2 importantes corrigidos); Chromium 1280/390 normal+reduce nos 2 Labs com Editbar real (2 passadas). Branch `feat/req-365-…` em `8479faa1` enviada ao `origin`; sem push na `main`. Layout EN `user_modified` do Lab principal aplicado com autorização. |
| BATCH-372 | implemented-pending-homologation | REQ-362 · UI 3.0 fechamento: iframe distribuído sem faixa escura e com rolagem só no pai, Agendas no 1º clique, Empty State limpo e animado, indicador FLIP em todas as barras de abas, Lousa (rotação 18 px, sem setinha legada, redimensionar fluido) e consolidação REQ-358 → 360 → 361 → 362 na `main` + poda MDD | [BATCH-372.md](BATCH-372.md) | Vitest 1217/1217 na `main`; PHPUnit completo 2771, 0 falhas; revisão Opus (0 bloqueantes; 2 importantes corrigidos); Chromium 1280/390 normal+reduce nos 2 Labs a partir da `main`. `integ/*` descartadas, resíduo `req332` removido, 18 arquivados. Sem push na `main`. |

### Histórico arquivado

Resumo de 1 linha por arquivo histórico; linhas completas nos arquivos.

| Arquivo | Conteúdo |
| --- | --- |
| [archive/BATCH-INDEX-historico-temas-ate-BATCH-410.md](archive/BATCH-INDEX-historico-temas-ate-BATCH-410.md) | BATCH-383 e 397 a 410, temas das ondas 1 a 4 (`implemented-pending-homologation`, linhas completas), movidos no fechamento da onda 5 |
| [archive/BATCH-INDEX-historico-ate-BATCH-371.md](archive/BATCH-INDEX-historico-ate-BATCH-371.md) | BATCH-363 a 368, 370 e 371 (linhas completas), movidos na abertura dos BATCH-377 e BATCH-381 |
| [archive/BATCH-INDEX-historico-ate-BATCH-362.md](archive/BATCH-INDEX-historico-ate-BATCH-362.md) | BATCH-362 (linha completa), movido na poda do BATCH-375 |
| [archive/BATCH-INDEX-historico-ate-BATCH-361.md](archive/BATCH-INDEX-historico-ate-BATCH-361.md) | BATCH-354 a BATCH-361 (linhas completas) e o histórico anterior que estava neste índice até a poda do BATCH-372 |
| [archive/BATCH-INDEX-historico-ate-BATCH-352.md](archive/BATCH-INDEX-historico-ate-BATCH-352.md) | linhas completas até BATCH-352 (poda anterior) |
