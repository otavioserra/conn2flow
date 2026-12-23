---
id: "BATCH-434"
req: "REQ-424"
title: "403 em widget-render e troca de idioma com várias abas"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/integracao-core-pre-release"
commit: "ca5a6f321"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Reproduzir e corrigir em separado o 403 em widget-render e a troca de idioma com várias abas, preservando o CSRF."
---

# BATCH-434: REQ-424

Raiz: worktree `conn2flow-req373`. Origem: BL-120. [REQ-424](../human-requests/temas/onda-6/req-424.md). Publicação só no Lab v3.1, no pipeline único comum aos BATCH-433 a 435.

## Preflight

`mdd req preflight <item> --path <raiz da worktree>`, sem `--warn-only`, em 2026-12-23: REQ-424 código 0 (5 referências encontradas, 0 erros, 1 aviso `outside-roots` do caminho do repositório principal); BL-120 código 0 (1 encontrada, 0 erros, 0 avisos).

## Reprodução

Ambiente próprio e descartável no `ssh lab`: cópia do Gestor da worktree, MariaDB por socket e conta fictícia. Os roteiros e as saídas estão em `memory/raw/active/req424/bl120/`. O Lab v3.1 não foi alterado.

### (a) 403 em `widget-render`

Cenários com 3 abas do Dashboard abertas juntas:

- **S1**: cookie de sessão sem linha no banco.
- **S2**: linha existente sem `csrf_token`.
- **S3**: login válido sem cookie de sessão (navegador reaberto ou sessão vencida).

| Cenário | Antes, por HTTP | Antes, no Chromium |
|---|---|---|
| S0, sessão aquecida | 0 de 30 rodadas com 403 | 0 de 20 |
| S1 | 3 de 30 | 6 de 20 |
| S2 | 7 de 30 | não medido |
| S3 | 30 de 30 | 20 de 20; 4 de 240 cards terminam em erro |
| S3, 250 ms entre abas | não medido | 20 de 20; 8 de 240 cards em erro |
| S3, 6 abas a 120 ms | não medido | 10 de 10; 32 de 240 cards em erro |

Todos os 403 traziam a marca `CSRF_INVALID_OR_EXPIRED`.

### (b) Troca de idioma

- Uma aba pt-br e outra en: a listagem da primeira passa a sair com rótulos e filtro da segunda. No Chromium, 20 de 20 rodadas em `admin-categorias` e 10 de 10 em `admin-paginas`; em sequência por HTTP, 9 de 15 módulos.
- Com o idioma guardado no cookie, trocar o idioma em uma aba faz o AJAX da outra responder em inglês ("Could not load the widget.").
- **Formato de data trocado: NÃO reproduzido.** Foram 178 páginas com 3 cargas cada, sem diferença de data. O Core usa um padrão fixo na listagem.

## Causa

- **(a) S1 e S2:** `gestor_csrf_token()` lia, não achava e gravava sem trava. Cada aba recebia um token e só um valia.
- **(a) S3:** cada aba cria a sua sessão e o último `Set-Cookie` vence. O cookie ainda pode mudar entre a renovação e a repetição do `global.js`, que só repetia uma vez.
- **(b) listagem:** a configuração ficava em uma chave de sessão por módulo e usuário, sem o idioma. A última aba aberta vencia.
- **(b) AJAX:** sem idioma na URL, o servidor usa o cookie, comum a todas as abas.

## Mudança

- **A1, `bibliotecas/seguranca.php`:** a criação do token usa `GET_LOCK` por banco e sessão (nome de 49 caracteres), relê, gera só se vazio e solta em `finally`. Sem trava (SQLite, erro ou 5 s esgotados), vale o comportamento anterior.
  - **S1 também fica coberto.** Requisições simultâneas podem inserir linhas repetidas em `sessoes` para o mesmo cookie, e a trava é pelo cookie, não pela linha. Se a linha de menor id aparecer depois de outra já ter token, esse token é adotado e copiado para ela. Houve linha repetida em 18 das 30 rodadas finais, com um só token em todas.
- **A2, `assets/global/global.js`:** fetch e XHR/jQuery repetem até 2 vezes além da primeira repetição, só com a marca de CSRF e só se o token renovado for diferente do usado. Corpo em stream continua sem repetição.
- **B1, `interface.php` e `interface-listar-tailwind.php`:** `interface_listar_sessao_chave()` inclui o idioma nos 7 pontos. A leitura AJAX tem reserva: chave antiga primeiro, depois outro idioma ativo.
- **B2, `global.js` e `gestor.php`:** o AJAX leva `X-Gestor-Language`, só para a própria origem e só em método mutável ou URL com `ajax=`. O servidor aceita só em AJAX, sem idioma na URL e com idioma ativo. Não grava cookie.
- **Ajuste da revisão, `global.js`:** `mesmaOrigem()` lia `input.url`, que não existe em um objeto `URL`, e respondia "mesma origem" para qualquer destino. O token CSRF (já antes deste lote) e o idioma sairiam para outra origem. Agora o endereço vem de string, `Request` ou `URL`. O XHR já convertia a URL em texto. Por grep, nenhuma página do Core fazia `fetch` externo com objeto `URL`: `dashboard.demo-package.js` usa a própria origem, e `demo-wasm/central.js` roda no service worker, sem o `global.js`.
- **XHR e jQuery, `global.js` (após a conferência no Lab):** o ouvinte que retém o 403 passou a ser registrado na criação do objeto, por um `Proxy` do construtor, antes de qualquer ouvinte do chamador. Está em captura porque o Firefox chama esses ouvintes antes dos comuns; o Chromium segue só a ordem de registro. Objeto criado antes do `global.js` só é coberto a partir do `open()`: no Chromium, ouvintes registrados antes disso ainda veem o 403. Ele retém também `progress`, os estados 2 e 3 e o `readystatechange` 1 e o `loadstart` do reenvio. `abort()`, `timeout` e reuso do objeto durante a renovação cancelam a repetição.
- **Prazo da renovação, `global.js`:** 15 s sem resposta contam como falha. XHR, jQuery e `fetch` recebem o 403 original uma vez, a próxima tentativa abre outra renovação e a resposta tardia é ignorada.

### Correção do relato anterior sobre XHR

Os relatos anteriores deste lote diziam que `fetch` e XHR/jQuery tinham a mesma cobertura. **Estava errado para XHR e jQuery.** O ouvinte era registrado no `send()`, em captura. No próprio XHR o Chromium ignora a captura e segue a ordem de registro, então o `onload` do chamador vinha antes. No Firefox 150 a captura tem prioridade: `onload` já recebia só o 200, e o que falhava era ouvinte de captura do chamador, estados intermediários, `abort` e `timeout`. O dublê do Vitest só conhecia a ordem com captura primeiro e escondeu o defeito, que vem da REQ-175. O chamador recebia o 403 e o reenvio acontecia depois, sem ele saber.

### Mudança de contrato da REQ-175

A REQ-175 fixava "uma única repetição". Agora são até 3 no total, porque em S3 a primeira pode sair com um cookie já trocado por outra aba. Não há execução dupla: `gestor_start()` valida o CSRF antes do canal distribuído e do roteador, e recusa antes de qualquer efeito. Prova em MariaDB e SQLite: o mesmo POST de gravação com token velho, alheio ou vazio dá 403 e não altera nenhuma linha; com o token atual, grava uma vez.

**Ressalva:** isso vale para o servidor. Pela tela havia risco de gravação duplicada por XHR e jQuery, desde a REQ-175: a tela mostrava erro, o reenvio gravava em silêncio, e quem tentasse de novo gravava outra vez. O mesmo ocorria depois de `timeout` do jQuery. Corrigido neste lote.

## Segurança

- `gestor_csrf_validar`, isenções e métodos HTTP não mudaram.
- Token vencido, de outra sessão e vazio: 403, 403 e 403. Token atual: 200.
- O token adotado em S1 vem só de linhas com o mesmo cookie de sessão.
- 403 sem a marca (permissão) segue sem repetição.
- A troca deliberada de idioma pela topbar persiste: recarregar a primeira aba segue a escolha nova.

## Provas

| Cenário | Depois, por HTTP | Depois, no Chromium |
|---|---|---|
| S0 | 0 de 30 | 0 de 20 |
| S1 | 0 de 30 (6 abas: 0 de 15) | 0 de 20 |
| S2 | 0 de 30 (6 abas: 0 de 15) | não medido |
| S3 | 30 de 30 (6 abas: 15 de 15); 0 depois de renovar | 20 de 20; **0 de 240 cards em erro** |
| S3, 250 ms | não medido | 20 de 20; **0 de 240 cards em erro** |
| S3, 6 abas a 120 ms | não medido | 10 de 10; **0 de 240 cards em erro** |

- **(b):** Chromium 0 de 20 e 0 de 10; HTTP 0 de 15 módulos e corrida 15 de 15 certas. Após a troca do cookie, a aba pt-br lista e responde em pt-br.
- **SQLite, servidor com 16 processos:** S1 ainda tem 403 em 6 a 9 de 15 rodadas e S2 em 14 de 15, por falta de trava; todos passam depois de renovar. No Chromium (S1 e S3, 10 rodadas cada), 0 de 240 cards em erro. (b): 0 trocas.
- **Testes novos contra o código anterior:** A1 5 de 5 falham, B1 1 de 2, integração 2 de 4, `global-csrf-refresh` 7 de 31. Do ajuste da revisão, o teste de `URL`/`Request` falha antes e passa depois. Os que já passavam são controles de segurança e de compatibilidade. Com o código novo, todos passam.
- **PHPUnit completo:** 3248 testes, 27 pulados, 2 falhas:
  - `DemoWasmBundleTest`: `DEMO_WASM_UNAPPROVED_CONTENT` em `global.js`; esperado até a allowlist ser atualizada.
  - `ProjectUpdateDistTest`: 500 por OPcache compartilhado entre processos PHP no Windows, com `disable_functions` diferente. O erro cita `chgrp()` em uma linha que não a chama. Passa com `opcache.cache_id` próprio (2 de 2; sem ele, falha 2 de 2) e em cópia limpa, com e sem este lote.
- **Vitest completo, após o ajuste da revisão:** 1821 passaram, 2 pulados. PHPUnit completo, Playwright e os roteiros com várias abas são de antes desse ajuste; depois dele, 198 testes PHP focados passaram.
- **Playwright** (REQ-389, 394, 396, 398, 399-servidor, 400, 401 e 416): 187 passaram, 4 pulados. `demo-wasm.spec.js` não foi executado: depende da allowlist.
- **XHR e jQuery em navegador real:** `tests/E2E/req424-csrf-xhr.spec.js`, com o jQuery 3.7.1 do repositório, em Chromium e Firefox: 19 de 19 passam, também com o `global.min.js`. Com o `global.js` publicado no Lab (`8ada540ac`), 16 de 19 falham; com o de `7b05328c9`, antes das ressalvas da 2ª revisão, 7 de 19 (renovação presa nos dois navegadores e ouvintes de captura no Firefox). Cobre resposta única em cada forma de ouvir, gravação única, teto, token igual, 403 sem marca, outra origem, cabeçalhos, corpo, opções, envio com progresso, `abort`, `timeout`, renovação presa (relógio adiantado), exceção no reenvio, XHR síncrono e reuso. Um dos testes grava uma preferência no Gestor real, só no Chromium.
- **Dublê do Vitest corrigido** para a ordem de registro: 4 testes falham com o código publicado e passam agora.
- **Suíte após a correção do XHR:** Playwright completo em Windows: 380 passaram, 9 pulados, 2 falhas em `demo-wasm.spec.js` por allowlist (`global.js` novo). Depois do último retoque no `global.js`, repetidos com sucesso `req424`, `req320`, `req394`, `req396`, `req399-servidor` e `req401`, e o Vitest completo: 1821 passaram, 2 pulados. Após as ressalvas da 2ª revisão: Vitest completo com 1822 passaram, 2 pulados, e o `req424` de novo; o Playwright completo não foi repetido.
- `assets:minify --verificar`: nenhum derivado desatualizado.

## Resíduos

- **XHR, limites conhecidos:** os eventos de `xhr.upload` se repetem no reenvio, porque o envio acontece de novo. O `timeout` nativo vale para cada envio e para a espera da renovação, não para a soma. `abort()` durante a renovação gera `abort` e `loadend`, sem `readystatechange` 4. Se a marca vier só no corpo, os estados 2 e 3 do 403 ainda aparecem; o Gestor sempre manda o cabeçalho.
- **Versão dos assets no Lab não muda:** `ai-workspace/en/scripts/projects/sync-core-to-project.sh:153` exclui do envio os arquivos que também existem no projeto, e `conn2flow-site` tem `assets/asset-versions.json`. Com cache `immutable` de 1 ano, quem já abriu o Lab pode ver JS e CSS antigos.
- **CRÍTICO, união com o Sistema:** `gestor/modulos/usuarios/usuarios.php:349`, na worktree `conn2flow-req374`, monta a chave de sessão da listagem à mão, sem idioma. Com este lote, a listagem de Usuários responde 503 `AUTORIDADE_INDISPONIVEL`, e o merge não acusa conflito. Na união, usar `interface_listar_sessao_chave()` ali e em `tests/Fixtures/ContasPerfisReq380Processo.php:53`; sem trocar a fixture, o teste continuaria verde com a tela quebrada.
- Formulário comum (não AJAX) ainda segue o cookie: `gestor/modulos/admin-paginas/admin-paginas.php:141` pode gravar `language` com o idioma da outra aba. É anterior a este lote.
- O revisor não reproduziu S1 no código anterior em 20 rodadas; aqui foram 3 de 30 por HTTP e 6 de 20 no Chromium. É uma corrida e depende da carga da máquina.
- Em S3 o primeiro 403 continua existindo e é recuperado pelo `global.js`. Eliminá-lo exigiria mudar a criação da sessão.
- Linhas repetidas em `sessoes` para o mesmo cookie continuam possíveis (não há índice único).
- Paginação, busca e ordenação lembradas na sessão passam a ser por idioma.
- SQLite não tem trava: depende da repetição do `global.js`.
- `interface_listar_ajax` sem configuração na sessão ainda gera erro fatal de tipo (visto em `admin-arquivos`). É anterior a este lote.
- A troca de idioma foi conferida pela topbar; pela tela de perfil, não.
- Pendente com a coordenação: allowlist do Demo WASM, `asset-versions.json`, índices, commit e pipeline.

## Fechamento

Commits do lote: `ca5a6f321`, depois `893d40695` (repetição em XHR e jQuery) e `16857bf88` (prazo de 15 s na renovação), com derivados em `7b05328c9` e `26f9f0a0b`. Versões de assets e 10 entradas da allowlist do Demo em `2aeae34d6`; ajustes de teste em `8ada540ac`. Commits locais.

- **Bateria Linux LF:** a 1ª rodada (`2aeae34d6`) teve 2 falhas, ambas de teste: corrida no `req423` (sublinhado das abas a 768 px) e prazo de 5 s no `req373-ponte-utilities` (agora 30 s). A 2ª, completa, em `8ada540ac`: PHPUnit 3253, 0 falhas, 12 pulados; Playwright 378, 0 falhas, 5 pulados; Vitest 1823, 0 falhas, 2 pulados; 400 s, código 0. Inclui `DemoWasmBundleTest` e `demo-wasm.spec.js` ([resumo](../raw/active/integracao-pre-release/bateria/resultados/8ada540ac/resumo.txt)). CI não executada.
- **Pipeline único no v3.1** (`8ada540ac`): código 0, 22,9 s, banco +0 ~0, 0 órfãos, `css:rebuild` 0 erros; o `ERROR DocumentRoot não informado` do build local é benigno ([log](../raw/active/onda-6/pipeline-v31.log)). `conn2flow.local` e o distribuído não foram tocados.
- **Conferência no Lab** (`8ada540ac`, conta de ensaio): REQ-423 passou em 190 medições, sem rolagem lateral nem botão cortado. REQ-424: hashes iguais; sessão nova sem 403 em 204 pedidos; token vazio, alheio e inventado 403, atual 200; idioma mantido em `admin-templates` e `publisher`; troca pela topbar persiste. Sem cookie de sessão, `fetch` sempre recuperou e **XHR falhou em 44 de 132 pedidos**, o que levou à correção acima. A correção foi publicada na 2ª publicação; revisão independente final: aprovada. Não provado, por falta de permissão da conta: Usuários, Equipe, `admin-categorias`, linhas de `admin-paginas` e cards reais do Dashboard. Evidências em `memory/raw/active/onda-6/lab/`.
- **Bateria final** (`26f9f0a0b`): PHPUnit 3253, 0 falhas, 12 pulados; Playwright 397, 0 falhas, 14 pulados (9 são os de Firefox, que não existe no Lab Linux; no Windows passaram); Vitest 1824, 0 falhas, 2 pulados; 364 s ([resumo](../raw/active/integracao-pre-release/bateria/resultados/26f9f0a0b/resumo.txt)). CI não executada.
- **2ª publicação no v3.1** (`26f9f0a0b`, porque a 1ª conferência reprovou a repetição de CSRF em XHR/jQuery): código 0, 14,4 s, banco +0 ~0, foto igual ([log](../raw/active/onda-6/pipeline-v31-2.log)).
- **Reconferência no Lab em `26f9f0a0b`:** aprovada, com a conta de ensaio. `fetch`, XHR e jQuery entregam só o 200 a quem chama; 3 e 6 abas sem cookie de sessão terminam com 36/36 e 72/72 pedidos em 200; token vazio, alheio ou inventado dá 403. Sem linha nova no log PHP e foto do banco igual. **Não provado no Lab:** cards reais do Dashboard, Usuários, Equipe e Categorias (a conta não tem permissão), o prazo de 15 s e o Firefox.

Homologado provisoriamente em 2026-12-23 por instrução do humano; a conferência é dele, no fim: [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
