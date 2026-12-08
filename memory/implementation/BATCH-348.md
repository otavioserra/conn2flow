---
id: "BATCH-348"
title: "Seletor de imagens no iframe distribuído e release 3.1.3"
status: "released"
date: "2026-12-07"
author: "executor"
target_repo: "conn2flow"
summary_short: "Corrige o seletor distribuído, coordena o backdrop e suprime o widget de idioma dentro da moldura."
summary_medium: "REQ-339 inclui publicação exclusiva no Lab e release 3.1.3 condicionada à validação. O Catálogo 3D passou a usar o campo de imagem da UI 3.0 no conn2flow-site."
---

# BATCH-348 — REQ-339

[Requisição](../human-requests/req-339.md) · Topologia `dupla` · Autonomia `autonomo_monitorado`.

- Core em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-339-picker-overlay-e-release-3-1-3`, criada de `897a9038` com as REQs 337 e 338. Nenhuma worktree criada.
- Site em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-site`. O operador autorizou migrar a capa do Catálogo 3D para o seletor UI 3.0 e publicar a migração exclusivamente no Central do Lab. Commit `94bee008` na branch `feat/core-req-339-catalog-picker-ui3`, criada de `5120b6c1`.

## Execução

- [x] Reproduzir os caminhos de abertura do picker no Chromium.
- [x] Corrigir a ponte no Core, migrar o campo de capa no Site e atualizar minificados e versões.
- [x] Publicar o Core nos três alvos autorizados do Lab.
- [x] Publicar e validar a migração do Site no Central do Lab.
- [x] Validar o Chromium nos três alvos e fechar as suítes.
- [x] Integrar `main` e `3.1`, publicar a tag e conferir a release Latest.

## Diagnóstico e implementação

- No Lab distribuído, `/3d-catalog/` abriu a listagem. O botão de imagem em `/3d-catalog/adicionar/` tentou abrir `/_distributed/run/[contexto]/admin-arquivos/?paginaIframe=sim` no Central e recebeu HTTP 403. O módulo ainda inicializava um seletor próprio. O campo compartilhado `imagepick` da UI 3.0 assumiu as capas de Adicionar, Editar e Clonar, incluindo URL manual, prévia e limpeza. O PHP continua aceitando POST de formulário aberto antes da migração.
- Em Produtos no mesmo Lab, o picker do Core já abriu o `admin-arquivos` do cliente, com HTTP 200, iframe de 742 px e cinco itens após a listagem AJAX. O endereço do picker passou a partir de `url-raiz` para seguir a origem da moldura e preservar o caminho da instalação e o idioma.
- O Core guarda o estado do modal interno enquanto o `<dialog>` do picker está aberto e suspende o backdrop externo. Ao concluir ou cancelar, restaura o backdrop externo apenas se o modal interno ainda estiver ativo. O carregamento de outro documento no painel limpa esse estado. O Chromium entrega o Escape ao documento que tem foco. O picker escuta essa tecla no iframe local, dando prioridade a diálogos internos do gerenciador de arquivos.
- O renderizador omite o widget de idioma nos layouts distribuídos mínimos. O controle fica disponível nas páginas normais conforme a configuração, com os cabeçalhos de proteção existentes.
- O Core atualizou `distributed-frame.min.js`, `minify-manifest.json`, `asset-versions.json` e seis hashes canônicos LF de `cli/demo-wasm.allowlist` na trilha da `main`.

## Evidências

- `manager:update-all --target=<alvo> --transport=ssh --skip-css` concluiu nos três destinos, todos `local=true`, com zero falhas de publicação de `dist/`. Destinos `conn2flow-site-local`, `conn2flow-site-distribuido-lab` e `snapphoton-local`.
- A primeira tentativa no PowerShell chegou à etapa 3 e falhou na passagem do caminho Windows para Bash. O pipeline concluiu no WSL do Lab. A publicação mista do Core e Site usa `project:update-all conn2flow-site-local --contents=Nao` e o Tailwind Linux já instalado, definido em `TAILWINDCSS_COMMAND_JSON` para evitar carregar os binários Node do Windows sob WSL.
- Vitest focado em 19/19, incluindo backdrop e Escape com foco no iframe. Os testes novos falharam antes das correções correspondentes. PHPUnit focado `ModuloDistribuido` com 150/150. Na suíte Linux de integração, `897a9038` falhou no teste gzip por herdar a confirmação de origem habilitada. A fixture agora isola a configuração e a restaura ao final, mantendo o teste do HMAC e da gravação de 3 MB em SQLite. A suíte completa após esse ajuste teve 2.319 testes, 31.212 asserções e zero falhas, incluindo o teste de montagem do bundle Demo WASM.
- PHPUnit Linux no commit da tag com 2.273 testes e 26.495 asserções, sem falhas. A fixture de fail-closed usa a conexão MySQLi não aberta para detectar qualquer chegada indevida à execução local quando o driver do Demo está ausente. Vitest completo com 791/791 na branch do Core e na `3.1.3`.
- O `project:update-all` do Site concluiu 8/8, incluindo recompilação Tailwind e publicação de `dist/`. A rodada final do Core publicou o hash SHA-256 do mesmo `distributed-frame.min.js` nos três domínios locais. O pacote do overlay do Site passou em `build.py --check` com zero diferenças e pendências.
- Chromium real em 2026-12-08. Os três alvos listaram 5, 8 e 20 itens na biblioteca local, respectivamente em Catálogo 3D no Distribuído, Produtos no SnapPhoton e Produtos no Central. A seleção real mudou o campo e decodificou a prévia. Nos dois clientes houve um único backdrop nativo com `rgba(15, 23, 42, 0.65)`, e Cancelar e Escape com foco na busca fecharam o seletor sem sobras.
- Botão do meio e Ctrl+Click abriram as sub-rotas no domínio de cada cliente, com zero HTTP 401. O “Excluir” real no SnapPhoton cobriu a sidebar e manteve o iframe visível. Escape cancelou a ação e a contagem de registros ficou igual. As molduras usaram `aria-label` e nenhum `title`.
- A rodada complementar passou em Produtos no Distribuído, incluindo o “Excluir” real, e repetiu a seleção e o fechamento na capa do Catálogo 3D com viewport de 390 px.
- O teste ativou temporariamente `LANGUAGE_WIDGET_ACTIVE` no Central por meio do painel administrativo. O widget carregou na página direta com HTTP 200 e `X-Frame-Options: SAMEORIGIN`. A recarga sem cache por CDP não produziu recusas nem erros de console nos painéis distribuídos. O valor original `false` foi restaurado e conferido.

[Roteiro Chromium](../validation/req339-lab.cjs) · [Resultado](../validation/req339-lab.json) · [Checklist](../validation/VALIDATION-CHECKLIST.md#batch-348--req-339)

## Consolidação

- `main` recebeu por fast-forward os commits das REQs 337, 338 e 339 até `f18c3371`. A trilha `3.1` partiu de `gestor-v3.1.2` (`4f4de55d`) e recebeu os commits de código e testes via `cherry-pick -x`. O único conflito nos backports de REQ-337 e REQ-338 foi o allowlist exclusivo do Demo. A trilha estável preservou a ausência desse arquivo.
- `26f9268b` prepara `3.1.3` em `config.php`, ambos os changelogs e READMEs e acrescenta o changelog PT-BR à etapa `Verify synchronized release documentation`. A verificação local passou para a tag. O diff de `gestor-v3.1.2` até `gestor-v3.1.3` não introduz arquivos do Modo Demo.
- Em 2026-12-08, `main`, `3.1` e a tag anotada `gestor-v3.1.3` foram enviadas ao GitHub. [Workflow Release Gestor](https://github.com/otavioserra/conn2flow/actions/runs/48047621718)
- O workflow concluiu com `success` em documentação, PHPUnit, Vitest, Playwright, empacotamento e publicação. GitHub confirmou `gestor-v3.1.3` como Latest em 2026-12-08 às 08h15 (Brasília). [Release](https://github.com/otavioserra/conn2flow/releases/tag/gestor-v3.1.3)
- `gestor.zip` baixado e verificado com `gestor.zip.sha256`. SHA-256 `11227c3628984b0af30a597211e3e79fb55b9546de7ba8ff59cfc4197703cd92`, 19.325.336 bytes e 2.191 entradas. O `config.php` no ZIP declara `3.1.3` e os arquivos exclusivos do Modo Demo estão ausentes.

## Escopo de publicação

O Core foi publicado em `conn2flow-site-local`, `conn2flow-site-distribuido-lab` e `snapphoton-local`. A alteração do projeto `conn2flow-site` foi publicada só no Central do Lab. `conn2flow.com`, `snapphoton.com`, `beta.conn2flow.com` e `dev.snapphoton.com` permaneceram intocados. As outras worktrees e os arquivos de requisição dos lotes paralelos foram preservados.

### Comandos para o operador em beta e Dev

Na raiz do Core, após a publicação confirmada da release:

```bash
./c2f update:core conn2flow-site-beta --tag=gestor-v3.1.3 --wait
./c2f update:core snapphoton-dev --tag=gestor-v3.1.3 --wait
```

Esses comandos foram registrados para uso do operador. A migração da capa do Catálogo 3D pertence ao projeto `conn2flow-site` e será entregue nesses ambientes pela publicação desse projeto.
