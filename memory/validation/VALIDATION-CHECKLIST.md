# Validation Checklist

## BATCH-394 — REQ-384 (chaves de acesso, Onda 8) — aguarda homologação

- [x] Passkeys sob flag desligada por padrão; revisão independente aprovada em duas passadas.
- [x] Regressão: PHPUnit Core 3821 (3684 passaram, 136 pulados, 1 falha antiga de teste) e Site 302 (283, 19 pulados); MariaDB 279 e 49; Vitest 1545 e 897; só de Windows 12/12 e 46/46.
- [x] Publicado só o Core no dev1 em 24/12; demonstração 51/51 com autenticador virtual; fim com a flag `false`.
- [x] Matriz de compatibilidade, recuperação, suporte e reversão no recibo.
- [ ] Corrigir datas 3 h adiantadas, resumo de segurança sem a chave e campo do nome a 393 px.
- [ ] Aparelhos e navegadores reais, Safari, iframe distribuído e provedor social real.
- [ ] Homologação humana.

[Recibo](../implementation/BATCH-394.md)

## BATCH-444 — REQ-434 (Sistema, Onda 7) — aguarda homologação

- [x] CLI, conta social, suspensão na Equipe e três polimentos; revisão R2 aprovou na segunda passada.
- [x] Regressão Linux: PHPUnit 3799 (3658 passaram, 135 pulados, 5 falhas antigas de teste e 1 de teste corrigida em `367b54539`), MariaDB 277/277, Vitest 1537.
- [x] Testes só de Windows: 12/12 e 46/46.
- [x] Publicado no dev1 em 23/12; inventário de 53 para 0 módulos sem classe.
- [ ] Tela Equipe e suspensão no dev1.
- [ ] Vincular conta social com provedor real.
- [ ] Homologação humana.

[Recibo](../implementation/BATCH-444.md)

## BATCH-386 e 387 — REQ-376 e REQ-377 (Sistema, Onda 5) — aguarda homologação

- [x] Vínculo administrativo em `observacao` (386) e segundo fator de quem administra (387), com revisão independente.
- [x] Regressão integrada: PHPUnit 3526 de 3646 (109 pulados que passam no MariaDB, 11 erros antigos de teste), MariaDB 265, Vitest 1537, E2E 16/16.
- [x] Publicação no dev1 em 23/12: provas 55/55 e 34/34, com a política desligada.
- [ ] Bloco do vínculo e Perfil › Segurança com fator ativo no dev1.
- [ ] Bloqueio total, política ligada e acesso distribuído em instalação real.
- [ ] Homologação humana.

Recibos: [386](../implementation/BATCH-386.md) e [387](../implementation/BATCH-387.md).

## BATCH-389 a 393 — REQ-421 (Sistema, Onda 4) — aguarda homologação

- [x] 389 central de segurança (R2), 390 contas e perfis (R4), 391 catálogo (R1), 392 PayPal por Gateways (R6), 393 Ambiente (R2): revisados e corrigidos.
- [x] Regressão integrada: PHPUnit 3420 de 3494 (63 pulados que passam no MariaDB, 11 erros antigos de teste), MariaDB 150, Vitest 1516, E2E 16/16.
- [x] Derivados gerados e publicação no dev1 em 23/12.
- [x] Conferência visual em 1280 e 393 px, pt-br e en, com ações canceladas sem gravar.
- [ ] Salvar pelas prévias e confirmar a senha em Lab.
- [ ] Sandbox do PayPal; publicar 382 só com o Site 275.
- [ ] Homologação humana.

## BATCH-420 — REQ-410 (Sistema, Onda 3) — aguarda homologação

- [x] Perfil padrão por idioma só muda por troca explícita; revisão R3 aprovou para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [ ] Ver a troca e a confirmação na tela.
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-420.md)

---

## BATCH-421 — REQ-411 (Sistema, Onda 3) — aguarda homologação

- [x] Segundo fator no login por código de e-mail; revisão R2 aprovou para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [ ] Antes de publicar: consulta de administradores em risco e sessão administrativa aberta.
- [ ] Decidir o 411-3 (matrícula por quem só provou o e-mail).
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-421.md)

---

## BATCH-422 — REQ-412 (Sistema, Onda 3) — aguarda homologação

- [x] Resumo, autorização e proteção de entrada nas chaves críticas; reprovado na primeira revisão R2, corrigido e aprovado para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [x] E2E `req378-segredos` 9/9.
- [ ] Antes de publicar: conferir o `.env` e a operação `gerenciar-segredos-ambiente` dos administradores.
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-422.md)

---

## BATCH-423 — REQ-413 (Sistema, Onda 3) — aguarda homologação

- [x] Proteção do catálogo e do pacote de plugin; revisão R3 aprovou para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [ ] Três achados baixos do R3 seguem abertos.
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-423.md)

---

## BATCH-424 — REQ-414 (Sistema, Onda 3) — aguarda homologação

- [x] Lote do perfil do usuário; revisão R2 aprovou para o dev1.
- [x] Regressão integrada sem falhas (PHPUnit 3386 e 59 pulados, MariaDB, Vitest 1500) e derivados gerados.
- [x] E2E `req385-convite` 7/7.
- [ ] Ver o CSS novo no navegador, em desktop e 390 px.
- [ ] Publicação no dev1 e homologação humana.

[Recibo](../implementation/BATCH-424.md)

---

## BATCH-412 — REQ-402 (Sistema, Onda 2) — aguarda homologação

- [x] Oito lotes (413–418 no Core, 265–266 no Site) com revisão independente.
- [x] Regressão Linux sem falhas (Core 3281 e, com Temas, 3397; Site 1684; MariaDB 60 e 13).
- [x] dev1 publicado, com provas funcionais; distribuído e `conn2flow.local` publicados, só leitura.
- [ ] Painel autenticado no distribuído e no `conn2flow.local`.
- [ ] Sandbox do PayPal (formato da devolução) antes de produção da REQ-278.
- [ ] Integração com Temas.
- [ ] Homologação humana.

Consolidado: `memory/implementation/BATCH-412.md` na árvore de governança. Recibos: [413](../implementation/BATCH-413.md) a [418](../implementation/BATCH-418.md).

---

## BATCH-384 — REQ-374

- [x] Parecer R3 sobre o contrato. Reproduzidos bloqueios de permissões inconclusivas e perfil inativo e sucesso de perfil ativo com consulta única. Site liberado para integração supervisionada.
- [x] Parecer R3, item 1: cadastro aberto pelo próprio `perfil_usuario_signup()` com POST real, sessão e CSRF do Core em SQLite descartável: `CadastroPublicoEscritorRealReq374Test` 4/4, 41 asserções, no Windows e no WSL (21/12/2026).
- [x] Parecer R3, item 2: inspeção visual somente leitura de Ambiente nos dois Labs, 1280 e 393 px, PT-BR e EN: console limpo e sem transbordo.
- [ ] Corrigir os textos PT-BR/EN trocados do cadastro público em `admin-environment.json` (23 variáveis) e decidir a prévia no central. Ver [evidências](../implementation/BATCH-384.md).

- [x] Revisão R2 resolvida (R3 pronta para nova revisão): leitura conclusiva das duas relações de permissões via `banco_query` + `cadastro_publico_permissoes_validas()` (recusa erro, parcial, `null` e slug vazio mantendo 0 operações válido); elegibilidade completa no OAuth (`status='A'`, idioma, permissões conclusivas, não privilegiado) preservando consulta única ao canal; prova isolada pós-CSRF de cadastro aberto legítimo; suíte explícita de 7 arquivos PHPUnit `111/111` (`5.621` asserções; isolado `38/38`, `245` asserções), Vitest `124/124` (`1.415/1.415`), Labs republicados e verificados, 25 arquivos no diff sem commit/merge/push. Ver [resolução R3](../implementation/BATCH-384.md#resolução-r3-dos-critérios-de-retorno-do-parecer-r2-18122026).

- [x] Revisão R1 resolvida (R2 pronta para nova revisão): critério explícito de perfil público (módulos `admin-*`/governança e operações) compartilhado entre `perfil-usuario` e `admin-environment`; contrato OAuth de uso único sem dupla consulta; confirmações encadeadas + sincronização de estado no `admin-environment.js` (Vitest `124/124`, `1.415/1.415`); auditoria somente pós-persistência sem segredos; CSRF obrigatório também no `/signup/` aberto (provado HTTP 403 no Lab); carregamento real de `hooks` em SQLite (PHPUnit `CadastroPublicoReq374Test` `34/34` sem avisos; suíte focada `111/111`, `5.637` asserções); 88 arquivos gerados alheios revertidos e Labs republicados. Ver [BATCH-384.md](../implementation/BATCH-384.md#resolução-r2-dos-critérios-de-retorno-da-revisão-r1-18122026).

- [x] Política central `cadastro-publico.php` fechada por padrão (ausente/vazio/inválido = fechado; somente `SIGNUP_PUBLIC_ENABLED=true` abre), com separação de finalidades (`nativo`/`oauth-novo` vs `login`/`recuperacao`/`convite`/`administrativo`/`contratacao`) e filtro injetável `cadastro-publico` / `canal.autorizado`.
- [x] Guarda em `perfil_usuario_signup()` antes de `signup.start`, limites, CAPTCHA, banco, sessão e e-mail; revalidação na escrita; página fechada sem `<form>`/`<input>`, POST recusado com 403, redirecionamento informativo opcional somente em GET.
- [x] `oauth.usuario-novo` mediado pela política; links `signup/` ocultos nas telas de login/recuperação/iframe/idiomas; plano validado por idioma/ativo/único/elegível entregue como `$planoValidado` aos hooks.
- [x] Controle **Ambiente → Usuário → Cadastro público** exibindo estado efetivo, origem, idioma, perfil inicial, permissões relevantes e prévia; confirmação obrigatória ao reabrir, POST/CSRF/autorização `salvar` e auditoria sem segredos.
- [x] PHPUnit focado `103/103` (5.569 asserções, 0 falhas, incluindo `CadastroPublicoReq374Test`, `Req353AutorizacaoTest`, `Req369*`, `DemoWasmBundleTest` e `AdminEnvironment*`); Vitest `123/123` (`1410/1410`).
- [x] Ambos os Labs (`conn2flow.local` e `distribuido-conn2flow.local`) atualizados via `manager:update-all` sequencial; provados ausente/fechado (403, zero novos usuários/tokens/e-mails), aberto e restauração sem alterar contas existentes.
- [ ] Revisão do Arquiteto Master de Sistema e homologação humana (incluindo inspeção visual de `/admin-environment/` e remoção da worktree `conn2flow-req374`).

[Relatório](../implementation/BATCH-384.md)

---

## BATCH-371 — REQ-361

- [x] Overlay do Excluir no distribuído: sombra única, fade casado, sem faixa nem fresta (Chromium 1280/390 × normal/reduce, mais DPR 1,25 e 1,1).
- [x] Deleção na tela de edição, Ctrl+K a partir do frame e picker sem nó residual (M5).
- [x] Lousa: Transformer, 8 alças, rotação só em objeto livre, guias de 1 px, Alt, selo `tabular-nums`, Tab/setas/Esc, Ctrl+K, 0 long tasks; layout restaurado.
- [x] Empty states com animação de traço no normal e estáticos sob reduce; Modelos 4:3 com CLS 0; prévia; A2 na 1ª troca.
- [x] Vitest 1147/1147 (REQ) e 1165/1165 (integração); PHPUnit focado 72 OK; allowlist do Demo verde.
- [x] Somente Labs locais (`manager:update-all` em `conn2flow-site-local` e `conn2flow-site-distribuido-lab`); sem push nem release.
- [ ] Homologação humana e aceite do passo da seta em unidades da grade (I-3).

[Relatório](../implementation/archive/original/BATCH-371.md) · [Chromium](req-361/README.md)

---

## BATCH-359 — REQ-349

- [x] Sequência na mesma página: 3 widgets, só a 1ª etapa visível, sem IDs duplicados, token único propagado, última etapa segue o redirect do formulário (Chromium 1280/390 no Lab).
- [x] Páginas encadeadas: A redireciona a B com `c2f_seq` igual ao token da sessão; token forjado é ignorado (PHPUnit `Req349FormsSequenciaTest`).
- [x] `omit_fields`/`submit_label` por instância; sem parâmetros o widget não muda.
- [x] `oauth.usuario-novo` só vincula conta ativa com o mesmo e-mail verificado.
- [x] PHPUnit focado 59/59; suíte completa sem falhas novas frente à `main`; Vitest 798/798; `assets:minify` e `cli/demo-wasm.allowlist` atualizados.
- [ ] Consentimento real Google/Meta (roteiro humano), revisão do Macro-Arquiteto e homologação humana.

---

## BATCH-367 — REQ-357 (modais `<dialog>`, `sdd.keep_menu`, `option-choice`)

- [x] Vitest 1013/1013; PHPUnit LF 2763 testes, 0 falhas; `assets:minify` 0 falhas; allowlist do Demo renovado (27).
- [x] `manager:update-all` em `conn2flow-site-local` e `conn2flow-site-distribuido-lab`: saída 0.
- [x] Chromium 1280/390 (`memory/validation/req357-lab.cjs`): 18/18, 0 `.ui.modal`, `<dialog>` aberto pelo caminho legado e fechado com Esc em 14/14 (inclui iframe distribuído).
- [ ] Homologação humana do editor visual, ImagePick, prompts de IA e galeria. Detalhes no [BATCH-367](../implementation/BATCH-367.md).

[Archived history](<archive/compacted/VALIDATION-CHECKLIST-106a0e880f1d.md>)

[Lotes arquivados em 22/12/2026](<archive/compacted/VALIDATION-CHECKLIST-22f0b8ec2077.md>)
