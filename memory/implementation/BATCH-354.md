---
id: "BATCH-354"
title: "REQ-345 — Recuperação de datas do Transformamp e preservação no sincronizador"
status: "implemented-pending-review"
date: "2026-12-10"
author: "executor"
target_repo: "conn2flow"
summary_short: "Recuperação cirúrgica das datas editoriais e proteção contra ON UPDATE nos três caminhos de sincronização."
summary_medium: "Produção autorizada exclusivamente em transformamp_site.\nCorreção local no Core, testes PHPUnit e commit seletivo sem push."
---

# Rodada 1 — REQ-345

Projeto: `conn2flow`, raiz `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Topologia dupla, autonomia supervisionada; operação de recuperação e commit local expressamente autorizados pelo usuário. Homologação humana não atribuída.

## Live Todo

- [x] Ler CURRENT e REQ-345 e conferir branch `main` e alterações pré-existentes.
- [x] Backup prévio protegido de `paginas` e `publisher_pages`.
- [x] Comparar fonte anterior ao incidente e recuperar exclusivamente datas afetadas.
- [x] Validar SQL e três listagens públicas.
- [x] Corrigir três blocos, conferir compilador e testar com PHPUnit.
- [x] Atualizar estados, revisar e fazer commit seletivo sem push (índice exclusivo; recibo verificável em `git log main --grep=REQ-345`).

## Parte A — evidências

- `ssh prod`, banco explicitamente selecionado `transformamp_site`.
- Backup: `/root/req-345-transformamp-datas/pre-20261210T124917.sql`, 68.704.459 bytes, modo `0600`; diretório `0700`. `mariadb-dump --single-transaction --hex-blob` das duas tabelas.
- Schema real: `paginas.data_modificacao` é `datetime ON UPDATE current_timestamp()`; `publisher_pages` não tem `data_criacao` nem `data_modificacao`. Portanto não cabe UPDATE de datas nessa tabela; vínculos e `fields_values` serão conferidos e preservados.
- Fonte: `/backup/transformamp.2026-12-10_05-14-27.tar`, último Hestia anterior às 08:34. Não existe `backups/atualizacoes/full/` na instalação; os snapshots da aplicação disponíveis começam às 08:37:26. Portanto não foi necessário recorrer ao R2.
- Extraído somente `./db/transformamp_site/transformamp_site.mysql.sql.zst`, descomprimido em `/root/req-345-transformamp-datas/source-hestia-20261210T051427.sql` (62.725.436 bytes, `0600`). Nenhum dump importado em banco algum.
- SHA-256 do backup prévio: `7fcbeb34dff33760bf5cf385a1ae4ae7c1630aa62958004c8d07e50c79041de0`; fonte: `0253803541828914fd5452afbf655d0de045aa21fcc2b995916a03b1b04385c3`.
- Parser isolado extraiu 1.521 páginas e 1.210 vínculos de publicações do dump, respeitando escapes SQL e INSERTs multilinha. Mapa permanece somente na pasta protegida da VPS.
- Simulação e aplicação: **107 UPDATEs** em `paginas`: **58 artigos, 29 notícias, 20 notas**. Correspondência por `(id,publisher_id,language)`; UPDATE por PK com guarda da data anterior e publisher. Limitado ao minuto `2026-12-10 08:34`; registros criados a partir desse minuto são excluídos. Ambos os campos de data foram explicitados no SET; nenhuma `data_criacao` precisou mudar.
- Conferência cruzada: criação idêntica ao backup nos 107 registros; 12 deles têm `fields_values.data_publicacao` (lista `{id,value}`), com 5 datas iguais ao dia de criação. Divergência editorial entre data de publicação/criação não foi reinterpretada: a data de modificação vem do backup. SQL confirmou zero criações de notícias/artigos/notas no minuto do incidente.
- Transação com `SELECT ... FOR UPDATE`: comparação integral de todas as linhas/colunas de `paginas` antes/depois contra resultado esperado; apenas as 107 datas mudaram. `publisher_pages` integralmente idêntica; **110 outras tabelas com checksums idênticos**, incluindo overlay. Zero publicações dos três tipos com modificação ainda no minuto do incidente. [Resultado](../raw/active/req345-restore-report.json).
- Scripts reproduzíveis: [extração](../raw/active/req345-extract-dates.py), [simulação/aplicação](../raw/active/req345-restore-dates.php). Execução manual pontual via `ssh prod`; sem pipeline/deploy, sem mudanças em outros domínios.
- Chromium/Playwright anônimo em `/noticias/`, `/artigos/`, `/notas/`: **HTTP 200**, **0 erros de console/pageerror**, respectivamente 40/40/20 ocorrências de datas em ordem decrescente (inclui duplicação visual dos cards); nenhum timestamp do incidente. Primeiras datas: notícias `12/11/2026 15:56`, artigos `08/12/2026 16:20`, notas `12/11/2026 10:27`. [Script](../raw/active/req345-public-validation.cjs), [resultado](../raw/active/req345-public-result.json). A autorização explícita de inspeção de produção da REQ prevalece sobre a restrição genérica da skill de inspeção local.
- Nenhum banco inteiro será importado. Sistema de Recursos não usado na recuperação: ele não representa as datas históricas individuais perdidas; a operação autorizada exige extrair um mapa do backup e atualizar somente datas, sem sincronizar conteúdo ou overlay.

## Parte B e validação

- Três blocos de UPDATE corrigidos: PK, chave natural e fallback legado. Data explícita do JSON prevalece; quando omitida, a data existente não vazia entra no SET. Nenhum UPDATE novo é produzido para payload sem diferenças.
- Compilador conferido: `pages.json` repassa ambas as datas (linhas 691–692); `sync_resources` chama `processarRegistroDinamico()`, que preserva os campos escalares do metadado. Teste dinâmico de `publisher_pages` confirma ambas as datas; o banco real continua sem essas colunas nessa tabela.
- PHPUnit relevante: **10 testes, 119 asserts, 0 falhas** no `ssh lab`, PHP 8.5.12. Cobre 3 caminhos × datas omitidas/iguais/diferentes, idempotência e segundo deploy, preservação de criação e compilador dinâmico.
- Prova de regressão contra o controller de HEAD: **3 falhas**, precisamente os três caminhos sem data no JSON; os 7 outros cenários passam. Controller corrigido restaurado em `finally`. [Script](../raw/active/req345-red-test.py), [log](../raw/active/req345-phpunit-red.log).
- As quatro depreciações do runner são metadados doc-comment de outros testes (`HtmlEditorTailwindReq219Test`, `IaProvedoresReq260Test`, `ProjectSshDeployReq034Test`, `TwoFactorTest`), identificadas também na execução contra HEAD.
- Suíte completa, rodada inicial no checkout Windows (CRLF), PHP Linux: **2.382 testes, 24.638 asserções, 25 falhas**, 5 pulados. Causas: extração textual dependente de LF (`Dashboard*`, manutenção, CSS), `MemoryDualReq266Test` (49 skills por alterações pré-existentes contra contrato de 48), `DemoWasmBundleTest` (esbuild Windows executado em Linux). [Log inicial](../raw/active/req345-phpunit-full.log). Essas falhas não foram ocultadas nem corrigidas alterando trabalho alheio.
- Validação isolada equivalente à prática do BATCH-353: `git clone --shared --config core.autocrlf=false` no Lab de HEAD `f9da7d51`, **sem worktree**, em `/tmp/c2f-req345-lf-Q3GEGg`. Aplicado somente [patch do controller + testes](../raw/active/req345-validation.patch); `vendor` por symlink, `npm ci --no-audit --no-fund` no clone para dependências Linux. Nenhum arquivo copiado para espelho/destino de deploy. Clone e referências temporárias preservados, sem remoção.
- **Suíte completa Linux LF: exit 0, 2.390 testes, 31.664 asserções, zero erros/falhas, 7 pulados, 4 depreciações e 4 depreciações do runner; 1m28,821s**. [Log](../raw/active/req345-phpunit-lf.log). Nenhum deploy de Core em produção. Os avisos `EBADENGINE` de pacotes PHP-WASM com Node 22 não impediram instalação nem testes.
- Alterações pré-existentes de skills e configuração não integram o escopo; CURRENT e BL-052 já estavam modificados na entrada exclusivamente para promover esta REQ, mudanças pertinentes que serão preservadas no commit seletivo.
- Coordenação concorrente: o checkout passou para `feat/req-341-archive-memory-v2-recursive-dual`, HEAD `f9da7d51`; a `main` verificada é `e5a736bd`. A diferença é exclusivamente a REQ-341 (quatro arquivos de arquivamento/testes), não necessária à REQ-345. Por isso a validação de entrega foi repetida em clone LF de **main + somente patch REQ-345**, `/tmp/c2f-req345-main-lf-IisNDF`; dependências Linux compartilhadas com o primeiro clone, sem alterar dependências do checkout Windows.
- **Validação final na base exata da main (`e5a736bd`) + REQ-345: exit 0, 2.382 testes, 31.575 asserções, zero erros/falhas; 7 pulados, 4 depreciações e 4 depreciações do runner, 1m38,112s.** [Log final](../raw/active/req345-phpunit-main-lf.log). A contagem de 2.390 acima pertence à rodada que também continha a REQ-341; essa entrega concorrente não entra no commit da REQ-345.
- Commit local preparado com índice separado a partir da `main`; documentos compartilhados reconstruídos como versão da `main` + somente entrada REQ-345/BATCH-354/BL-052. Entradas BATCH-355/REQ-341 e outras atualizações derivadas dos índices permanecem na árvore compartilhada, fora do commit. Atualização de `refs/heads/main` usa comparação atômica do pai esperado; branch ativa e índice compartilhado preservados. [Procedimento](../raw/active/req345-commit.py).

## Revisão e limites

- Auto-revisão findings-first: nenhum defeito bloqueante encontrado no diff final. Guards de coluna, precedência da data declarada, ausência de UPDATE sem diff e três caminhos exercitados pelos testes.
- Não foi exercitado redeploy do Core em produção, nem R2 (fonte local suficiente). Outros publishers, páginas de overlay e registros fora do minuto do incidente não foram alterados. O teste automatizado inspeciona o SET real via SQLite; o comportamento MariaDB foi conferido na restauração autorizada, sem criar banco de teste em produção.
- Pendências MDD detectadas pelo `doctor --refresh`: `mdd_cli_in_path`, `archive_memory_v2`. Executado pelo Python da matriz; MCP Hub não está exposto nesta sessão. Não houve despacho para outro agente; somente o humano pode iniciar a próxima transição supervisionada.
- Retenção: sem poda ou exclusão. Memória de execução tem 41.034 bytes/286 linhas: alerta preventivo por linhas, abaixo do teto de 75 KB/300 linhas da skill; não foi reescrita. Há excedentes históricos nas pastas MDD, preservados conforme DEC-136 e pela ausência do arquivador v2; não foi ampliado o escopo para manutenção.

## Relatório REQ-081

1. **Contexto:** Core `conn2flow`, REQ-345/BATCH-354; recuperação restrita de datas em `transformamp_site` e correção de backend.
2. **Atritos:** schema de `publisher_pages` sem datas; dump com INSERTs multilinha; campos do publisher em lista `{id,value}`; aspas internas removidas por PowerShell/SSH; 25 falhas do checkout CRLF/skills alteradas/binários Windows.
3. **Skills:** aplicadas Executor, banco, shell/SSH, MDD/indexação, início de slice, validação, testes de banco, inspeção visual e auto-revisão. A skill de shell pode explicitar o transporte PowerShell/SSH por payload UTF-8/base64; a governança de infraestrutura aponta pendências reais e não bloqueia a autorização específica desta REQ.
4. **Solução validada:** backup protegido, parser sem importação SQL, comparação de linhas em transação, 110 checksums preservados; payload base64 resolveu transporte; clone LF com dependências Linux produziu PHPUnit completo sem falhas. Testes novos falham no código anterior e passam no corrigido.
5. **Melhoria:** feedback universal **FB-015**, status READY, recorrência 4, enviado pelo CLI à matriz (`memory/inbox/feedback/FB-015-powershell-ssh-remove-aspas-internas-do-comando.md`). Proposta: documentar transporte por arquivo protegido/base64 sem interpolar credenciais. Nenhuma skill foi editada neste lote.

## Handoff supervisionado

Destino: Macro-Arquiteto. Projeto `conn2flow`, raiz `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`; REQ-345/BATCH-354; dupla/supervisionado. Revisar controller, testes, evidências e commit seletivo local. Produção `transformamp.com` recuperada; nenhuma release/push/deploy do Core solicitado. Próximo passo depende do acionamento humano; homologação não atribuída. Recibo de commit será referenciado na resposta final e consultável em `git log --grep=REQ-345`.
