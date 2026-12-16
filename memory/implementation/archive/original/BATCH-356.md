---
id: "BATCH-356"
title: "Páginas públicas no Central e release gestor-v3.1.7"
status: "homologated"
date: "2026-12-10"
author: "executor"
target_repo: "conn2flow"
summary_short: "REQ-346 corrigida; PHPUnit LF 2391 sem falhas; Lab anonimo validado; gestor-v3.1.7 Latest com CI verde."
summary_medium: "Paginas publicas e AJAX liberados; administracao continua 403. Release publicada e ZIP/SHA conferidos. Producao intocada; revisao e homologacao humana pendentes."
---

# BATCH-356 — REQ-346

Projeto `conn2flow`, raiz `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`; topologia dupla, autonomia autonomo_monitorado. Autorização explícita para commit seletivo na main, push, tag e release; deploy somente no Lab `conn2flow-site-local` (`conn2flow.local`). Nenhum comando `ssh prod` autorizado.

## Live Todo

- [x] Corrigir guarda Central e auditar AJAX público.
- [x] PHPUnit focado e suíte completa Linux LF sem falhas.
- [x] Pipeline oficial no Lab e Chromium anônimo.
- [x] Sincronizar versão/documentação e publicar release gestor-v3.1.7.
- [x] Conferir workflow/artefatos, registrar evidências e handoff.

## Rodada 1 — diagnóstico e implementação

- Entrada: main `2c5520d0`, somente CURRENT.md modificado e req-346.md não rastreado (intake humano). REQ-345/BL-052 já integrada via `54eb1d66`. Infra local `ok` versão 1. MCP Hub não exposto nesta sessão; execução pelas ferramentas locais.
- Tag gestor-v3.1.7 inexistente no remoto; Latest inicial gestor-v3.1.6. Branch 3.1 remota `c992032c`.
- Três chamadas da guarda: prefixo antes da consulta SQL, página antes do hook e página após o hook. A guarda passa a receber a página armazenada; somente `gestor_pagina_sem_permissao()` autoriza público. A guarda do prefixo é adiada até a resolução SQL e aplicada a rotas sem página, evitando barrar slugs públicos iguais ao módulo. Fronteira de contexto de iframe permanece intacta.
- AJAX já seleciona sem_permissao no SQL e despacha para *.ajax.public.php; usa as mesmas guardas corrigidas. Não houve mudança em CSRF, protocolo, allowlists de tabelas ou permissões administrativas.

## Evidências

- PHPUnit focado: **7 testes, 119 asserções**, zero falhas. Testes exercitam a função real em subprocesso e o roteador até o ponto posterior às duas guardas. Anônimo/usuário comum, page/AJAX, contacts/subscription, ausência/null/false/0 de sem_permissao, orders/products/subscriptions, admin, iframe ativo, iframe de outro módulo e contexto expirado. Parâmetro `sem_permissao=1` da requisição não libera administração; hook que transforma público em administrativo volta a ser barrado.
- Teste de sensibilidade no clone LF: código anterior gera **2 falhas** nos casos públicos; código corrigido recolocado em finally. [Log vermelho](../../../raw/active/req346-phpunit-red.log).
- Primeira suíte completa Linux LF: **2.391 testes, 31.755 asserções, zero erros/falhas**, 7 pulados, 4 depreciações + 4 do runner, 2m18,821s. [Log](../../../raw/active/req346-phpunit-lf.log). O wrapper Windows falhou somente ao imprimir Unicode em cp1252 depois de salvar o log; saída da suíte preservada. Wrapper ajustado para UTF-8. Clone isolado `/tmp/c2f-req346-lf-5ZcLjb`, sem worktree; dependências Linux por symlink dos clones REQ-345. Nenhum banco real de produção usado.
- Deploy autorizado: `./c2f manager:update-all --target=conn2flow-site-local --transport=ssh --skip-css` **exit 0**, seis etapas sequenciais, manutenção e lock tratados pelo pipeline. Destino: `local=true`, URL `https://conn2flow.local/`, SSH `lab.conn2flow.local`, Core `/home/admin/web/conn2flow.local/conn2flow-gestor`. [Log completo](../../../raw/active/req346-manager-lab.log).
- Compilação: 5.188 recursos, nenhum problema; banco: +2 páginas, ~1 componente e ~1 pages_index, zero órfãos; 133 hooks. `dist/`: 630 verificados/inalterados, zero falhas/remoções. Aviso local de DocumentRoot ausente na etapa de recursos não impediu a publicação remota correta da etapa 6.
- Transparência de preservação: o pipeline oficial aplicou seu rsync `--delete` ao cache `db/data` do destino, retirando dez arquivos derivados exclusivos do projeto (listados no log), sem retirada de registros SQL (zero órfãos). Não houve comando manual de remoção, `--confirmar-retirada`, nem operação em produção. Não alegamos ausência absoluta de remoções de arquivos pelo pipeline existente.
- Snapshot dos arquivos versionados anterior ao pipeline preservado em ZIP temporário, localização em `req346-pipeline-snapshot.txt`. Apenas ruído próprio de EOL em minify-manifest e generated_at em schema-metadata foi revertido ao snapshot, com igualdade semântica verificada. Não houve descarte de trabalho alheio.
- [Chromium anônimo](../../../raw/active/req346-anonymous.json), contexto novo sem cookies autenticados injetados: `/contacts/` 200 (formulário, 1.237 caracteres); `/subscription/` 200 (planos, 3.221 caracteres); `/subscriptions/`, `/orders/`, `/products/` 403 com corpo vazio; `/store/` e `/cart/` 200. Zero erros JS/console nas páginas públicas. 1280×900 e 390×844: overflow 0 nas duas páginas principais. Screenshots desktop/mobile preservados em raw/active/ e inspecionados. O aviso HTTP 403 no console das páginas negadas é esperado.
- Auditoria `php cli/c2f.php docs:audit`: exit 0, **zero erros**, 295 itens com avisos, 32 limpos, 355 avisos. Revisão de release limitada aos documentos sincronizados da release; não reescrevemos todo o acervo técnico. READMEs bilíngues, CHANGELOGs e config com 3.1.7; workflow já verifica os quatro arquivos e `make_latest: true`, sem mudança necessária.
- Avanço concorrente local: `19f67651` (REQ-203) acrescentou somente READMEs e novidades 3.1 bilíngues; os bumps de README inicialmente preparados neste lote foram incluídos nesse commit. Diff completo inspecionado e preservado. Nenhuma mudança PHP nessa atualização; clone final avançado por ff-only para a mesma base antes do novo teste completo.

## Release

Publicada. Segue o padrão da 3.1.6: tag anotada na main; branch histórica 3.1 ainda aponta à release 3.1.4, portanto não recebe merge divergente nem cherry-picks fora do padrão vigente. Produção intocada.

- **Suíte final sobre a main atual `19f67651` + snapshot exato do código/versão/hash da release: exit 0, 2.391 testes, 31.755 asserções, zero erros/falhas**, 7 pulados, 4 depreciações + 4 do runner; 1m57,846s. [Log final](../../../raw/active/req346-phpunit-final-lf.log). Demo allowlist renovado somente para gestor.php e config.php com SHA-256 LF.
- Commit seletivo **`036a21b6c6141c1cefb3070e5d5b0cc97608cea2`**, tag anotada `gestor-v3.1.7` (objeto tag `2460b0bfedb2dc30a42290a49367c9bc12dcc0e3`), push atômico de main + tag concluído. A main incorpora REQ-345/BL-052. Nenhum force push, stage alheio ou `git add -A`/`git add .`.
- Workflow [Release Gestor 48601704413](https://github.com/otavioserra/conn2flow/actions/runs/48601704413), criado em 10/12/2026 às 14:15:08 BRT: **completed / success**. Gate `Verify synchronized release documentation`, PHPUnit, Vitest, Playwright, migrations, geração ZIP e publicação: todos verdes. Limpeza de tags/releases antigas: **skipped**, preservadas.
- Release [gestor-v3.1.7](https://github.com/otavioserra/conn2flow/releases/tag/gestor-v3.1.7) confirmada pela API `/releases/latest`: **Latest**, sem draft/prerelease. Assets: **gestor.zip, 19.386.093 bytes**, e **gestor.zip.sha256, 65 bytes**. Download real e SHA-256 conferido: **`e2e728e35b43e5104d761e7885bd8c3d00d6f14d9b588e49cc094cc62fcfcc61`**.
- Dentro do ZIP: config.php = **3.1.7**; `gestor.php` e `controladores/atualizacoes/atualizacoes-banco-de-dados.php` são byte a byte iguais aos blobs da tag (REQ-346 e REQ-345/BL-052). [Verificação reproduzível](../../../raw/active/req346-release-verify.py), [resultado](../../../raw/active/req346-release-verified.json), [workflow e etapas](../../../raw/active/req346-workflow.json). Artefatos baixados preservados em diretório temporário identificado no JSON; nenhum pacote instalado em produção.

## Auto-revisão e limites

- Nenhum finding bloqueante no diff final. A exceção pública usa somente a coluna armazenada, com o normalizador existente; guards antes/depois de hooks preservados. A guarda do caminho permanece no hotfix legado e no fallback sem página; não se abre um atalho administrativo antes da consulta.
- AJAX real no Lab: GET anônimo `/subscription/?ajax=sim&ajaxOpcao=check-slug` respondeu HTTP 200, `status=Ok`, `data.reason=too-short` (validação sem escrita). Mesma ação em `/subscriptions/` com parâmetro forjado `sem_permissao=1`: HTTP 403 e JSON `sem-permissao`. [Resultado](../../../raw/active/req346-anonymous.json).
- Não foram feitos envio de contato, compra, cobrança, alteração de plano ou atualização de produção. Perfis comuns/admin e contextos de iframe foram exercitados por PHPUnit com a política real e fixtures isoladas, não por login de usuários reais no Lab.
- Aprovação humana/homologação não atribuída. Sem poda de memória saudável, exclusão manual ou worktree; clones/snapshots preservados.

## Relatório REQ-081

1. **Contexto:** Core conn2flow, REQ-346/BATCH-356, hotfix de autorização, Lab e release gestor-v3.1.7.
2. **Atritos:** JSON passado por shell_exec no Windows perde aspas; transporte da fixture alterado para base64. Wrapper Python cp1252 falhou ao imprimir a suíte já concluída; saída UTF-8 explícita resolveu. Git com fsmonitor/untrackedCache habilitados omitiu arquivos novos de status; inventário final usa `-c core.fsmonitor=false -c core.untrackedCache=false`.
3. **Skills:** Executor, MDD/início/indexação, shell/SSH, gestor/globais/configuração, scripts/pipeline/JSON, testes de banco, validação/inspeção visual, documentação/governança e auto-revisão aplicadas. Sem nova lacuna universal de skill comprovada; as armadilhas de aspas/Unicode já têm orientação e feedback FB-015 anterior.
4. **Solução validada:** testes com código real em subprocessos, comparação vermelha/verde no clone LF, snapshot anterior ao pipeline, deploy único pelo pipeline oficial e navegador com contexto novo sem cookies autenticados.
5. **Sugestão:** adotar saída UTF-8 explícita nos scripts operacionais Python da sessão e desabilitar caches do Git nas auditorias finais quando a árvore OneDrive retornar status incompleto. Sem editar skills canônicas ou abrir novo feedback duplicado nesta rodada.

## Handoff

Destino: Macro-Arquiteto. Projeto `conn2flow`, raiz `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`; REQ-346/BATCH-356, dupla/autonomo_monitorado. Revisar roteador, testes, release e evidências neste lote. MCP Hub indisponível nesta sessão; este registro é o recibo persistente, sem alegação de despacho remoto. Produção continua a cargo do operador.

Operador: atualizar `conn2flow.com` pelo atualizador oficial selecionando `gestor-v3.1.7`; depois abrir `/contacts/` e `/subscription/` em janela anônima e conferir `/subscriptions/` bloqueada. Essa atualização não foi executada pelo agente.
