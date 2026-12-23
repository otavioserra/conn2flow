---
id: "BATCH-413"
req: "REQ-403"
title: "Sistema · Compatibilidade da Onda 1 com Temas e cron"
status: "implemented-pending-review"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-413 — REQ-403: compatibilidade com Temas e cron (parcial)

> **Alcance:** prova da **fotografia anterior à Onda 2**. A composição **final**, com as edições da Onda 2, está **pendente**. Nada publicado, integrado, commitado ou homologado; sem revisão independente ainda.

## Antes

| Parte | Referência |
| --- | --- |
| Base comum | `8304c48c6` |
| Cron | `main` `26ba1b11e` (REQ-386) |
| Temas | `origin/main` `230be6545` (inclui `db852059d`; conferido por `ls-remote`) |
| Sistema | `C:/Users/otavi/c2f-onda2/base/conn2flow-req374.tgz` sobre a base, sha256 conferido por arquivo |

## Depois

- Composição descartável em `C:/Users/otavi/c2f-onda2/A/comp` (sem `git merge`, worktree, índice ou refs das origens).
- Interseção: Sistema × Temas 13 fontes e 9 derivados; Sistema × cron só a allowlist do Demo; Temas × cron 2 de memória e a allowlist. Detalhe e versões: `C:/Users/otavi/c2f-onda2/A/inventario.md`.
- Dois conflitos de autoria (`admin-environment.json`, `perfil-usuario.json`), resolvidos por chave, preservando os dois lados. Demais fontes por três vias, sem conflito. Arquivos de um lado só chegaram idênticos (fora `asset_version` regenerado).
- Migrations sem número repetido; traduções pt-br/en em paridade; nenhum registro de Data.json de qualquer lado faltando.
- **Nenhuma mudança de fonte na árvore de Sistema.** Diff próprio neste repositório: apenas este recibo.

## Comandos

```bash
cd C:/Users/otavi/c2f-onda2/A
python -I compor.py --build      # compõe e roda manager:update-all --build-only só na cópia
python -I renovar.py             # hashes divergentes da allowlist do Demo e linha de base de cores
# composição final: acrescentar --sistema C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req374
```

## Testes na composição (PHP 8.5.8, Windows, SQLite)

| Rodada | Testes | Falhas | Pulados |
| --- | --- | --- | --- |
| PHPUnit Unit | 3135 (37.431 asserções) | 0 | 16 |
| PHPUnit Integration | 148 (14.336 asserções) | 0 | 5 |
| Vitest | 1599 | 0 | 0 |
| Playwright req320, 378, 385, 388, 389, 393, 394, 395 | 136 | 0 | 2 |

Provado por esses testes: tema (REQ-373/387–395) e cron (REQ-386 e admin-cron) presentes; cadastro fechado por padrão (374); convite expirável e revogável (385); segredo mascarado (378); login por `signin/` nas integrações de 378/385/391; OAuth antigo encerrado e PAT autorizado (375).

### Falhas da primeira rodada (antes de regenerar os derivados)

| Falha | Origem | Causa e tratamento |
| --- | --- | --- |
| `Req388SentinelaCorTest` (2) | passa em `origin/main` puro; não existe em Sistema | **Efeito da composição:** 66 valores de cor novos, de arquivos de Sistema. Linha de base renovada só na cópia |
| `DemoWasmBundleTest` (1) | passa em `origin/main` e em Sistema puros | Derivado: allowlist desatualizada. 27 hashes renovados na cópia |
| Vitest 4 (req373, req389) | passam com repositório local | Ambiente: a cópia não tinha Git. O roteiro agora cria um índice descartável dentro dela |

## Para a integração (não é edição na árvore de Sistema agora)

Os arquivos abaixo só existem do lado de Temas ou são derivados, então o ajuste nasce no momento da integração:

1. `php cli/c2f.php manager:update-all --build-only` (páginas do Ambiente sobem para 1.77 pt-br e 1.75 en).
2. `python cli/scripts/ui_inventario.py --gravar-base tests/Fixtures/req388/linha-de-base-cores.json`, explicando na revisão:
   - `cadastro-convite` pt-br/en (novo) e o bloco "cadastro fechado" de `cadastrar-no-sistema`: telas públicas, fora do contrato de temas, no mesmo estilo do cadastro;
   - `bibliotecas/oauth-canais.php`: página 410 autônoma, CSS em linha (`#f6f7f9`, `#1b1c1d`, `#fff`, `#4b4f56`);
   - `admin-environment` pt-br/en: `text-slate-600` 28→30 e `text-slate-700` 8→12, classes que o tema já traduz.
3. Renovar só os hashes divergentes de `cli/demo-wasm.allowlist`.
4. Recomendado, para rastreio: `perfil-usuario.json` `versao` 1.8.1 (o composto fica em 1.8.0, igual ao de Temas; o cache usa `asset_version`).

## Limites e pendências

- Composição final (com a Onda 2) e revisão independente.
- Não executado: MariaDB, Lab, conferência visual do Ambiente com o tema Clássico nos blocos novos de Sistema, `dist/` (sem `PUBLIC_PATH` na cópia, erro esperado).
- A onda 4 de Temas (`conn2flow-req373`, não commitada) não entrou; hoje só alterava testes, derivados e evidências.
- As cópias usam junções para `vendor/` e `node_modules/` da raiz de governança (lista em `A/juncoes.txt`); apagar só por `compor.py`, que desfaz a junção antes.
- Publicação continua bloqueada até a integração Git, com autorização própria.

## Rodada 2 (22/12, ensaio com a árvore viva congelada às 10:51)

Modelo: Claude Sonnet 5.6. Continua sendo ensaio: a árvore viva mudou depois da cópia e o `admin-environment.js` ainda vai mudar. A versão definitiva depende de nova cópia.

- Referências: `origin/main` `230be6545` e `main` `26ba1b11e`, sem avanço. Temas onda 4 (`579fa52e3`) não entrou. Migrations sem número repetido.
- Cópia: `A/congelada`, manifesto `A/congelada.sha256`, junções só para `vendor/` e `node_modules/` (`gestor/vendor` é rastreado e foi copiado). Sem `.git`, `gestor/autenticacoes`, logs e temporários.
- Duas composições (Temas; `main` com cron): nenhum conflito aberto. Resolução nomeada no roteiro: `perfil-usuario.json` `versao` 1.8.1 quando o JS composto difere do de Temas. Na árvore viva segue 1.7.10.
- Derivados na árvore de Sistema (`derivar.sh --so-onda`): 13 arquivos. `VariaveisData` (162 novas, 24 alteradas, 0 removidas, todas com fonte mudada pela onda), `PaginasData` (Ambiente e Comunicação), `ModulosOperacoesData` e `UsuariosPerfisModulosOperacoesData` (`gerenciar-publicacao-api`), `admin-comunicacao` e `admin-environment` (`.json` e `.min.js`), 2 `precompiled.css` de Comunicação, `minify-manifest`, manifesto Tailwind e allowlist. `ModulosData` e `schema-metadata` não mudam.
- Sem o filtro, saem 54 arquivos: os tokens de asset são hash dos bytes crus (CRLF na árvore) e há defasagem anterior no próprio HEAD (21 arquivos mudam na base pura).
- `perfil-usuario.ajax.public.php` fora da allowlist do Demo está correto: o módulo `perfil-usuario` não entra no pacote do Demo.

| Composição | PHPUnit filtrado | Vitest | Playwright |
| --- | --- | --- | --- |
| Temas | 654, 0 falhas, 38 pulados | 1611/1611 | 122 passam, 2 pulados, 2 `afterAll` estourados sob carga; 378 e 385 repetidos sozinhos: 15/15 |
| `main` (dev1) | 539, 0 falhas, 38 pulados | 1480/1480 | 378 e 385: 15/15 |

Pulados: 37 integrações das REQs 404, 405 e 407 pedem MariaDB descartável (`C2F_TEST_MARIADB`) e `DemoPacoteTest`. Filtro: `DemoWasmBundle|MinifyDerivadosReq286|Req37|Req38|Req39|Req40|Cron|DemoSqliteSeed|DemoPacote`.

Sentinela de cor (só na composição com Temas): 72 valores novos, renovados apenas na cópia. O ajuste dos dois CSS do Ambiente para `var(--c2fc-tx-2, …)` e `var(--c2fc-tx-3, …)` não está aplicado.

Fechamento: `bash C:/Users/otavi/c2f-onda2/A/fechar.sh` (cópia nova até os testes) e, se servir, `bash C:/Users/otavi/c2f-onda2/A/aplicar.sh`, que recusa se o manifesto não bater. A suíte Linux completa (`T/rodar.sh`) não foi executada.

## Versão definitiva (22/12, Core congelado depois da REQ-405)

Modelos: executor Claude Sonnet 5.6; revisor do método Claude Opus 5.6. O método foi aprovado como ensaio: nada de Sistema, Temas ou cron se perdeu ou duplicou e os derivados estavam corretos. A versão final abaixo não passou por nova revisão.

- Referências: `origin/main` `230be6545` (igual no remoto), `main` `26ba1b11e`. Sistema × Temas: 16 fontes e 11 derivados; três JSON resolvidos por chave (`admin-comunicacao`, `admin-environment`, `perfil-usuario`). Sem conflito e sem remoção.
- Derivados gravados na árvore viva: 13, idênticos byte a byte aos testados.
- Cópia sem as sobras de fixture `gestor/assets/robots.txt` e `sitemap.xml` (seguem na árvore viva, não rastreadas). `tests/` e `memory/` com host `.invalid` são fontes e entram.
- Roteiros: `fechar.sh` sai com erro em qualquer rodada; `aplicar.sh` exige ensaio aprovado, guarda cópia, compara e restaura (provado em cópia com falha simulada); remoção de qualquer lado e `origin/main` remoto diferente param a composição.

| Windows | PHPUnit filtrado | Vitest | Playwright |
| --- | --- | --- | --- |
| Temas | 654, 0 falhas, 38 pulados | 1624/1624 | 125 passam, 2 pulados |
| `main` | 539, 0 falhas, 38 pulados | 1493/1493 | 16/16 |

| Linux, só Core | `core` | MariaDB | Vitest |
| --- | --- | --- | --- |
| `main` | 3323: 3274 passam, 1 falha, 6 erros, 42 pulados | 60/60 | 1493/1493 |
| Temas | 3439: 3390 passam, 1 falha, 6 erros, 42 pulados | 60/60 | 1624/1624 |

- **Falha aberta:** `tests/Integration/AmbienteSecoesReq407IntegracaoTest.php`, `testMudancaEntreAConferenciaEATravaERecusada`. Falha sempre no Linux, também sozinha. O processo filho herda o descritor da trava; `fclose` no pai não a solta, o servidor espera e o pedido expira em 60 s. Com `flock($trava, LOCK_UN);` antes do `fclose`, passou 3 de 3 numa cópia descartável no lab. Defeito do teste; **não alterado na árvore**.
- 6 erros de `DocsBuildReq178Test`: anteriores à onda. O teste não carrega `SddSource` nem `FunctionReferenceHtml` e só passa se outro os carregou antes; sozinho na base pura dá os mesmos 6.
- Pulados novos: 37 integrações das REQs 404, 405 e 407 na suíte sem banco; as 37 passam na rodada MariaDB.
- Teste que sumiu: `testInterpolacaoJaGravadaNaoApareceESalvarAApaga`, renomeado de propósito para `...ESoSaiPorEscolhaExplicita` (REQ-407, A6).
- Entrega do dev1: `C:/Users/otavi/c2f-onda2/A/entrega/dev1-main-sistema.tar.gz`, sha256 `5cddd1c275fb14522c6cf4853f38bab8be4782f4eaf588d21fa3f1b49f2c93ce` (manifesto `.sha256` ao lado).
- Site não executado nesta rodada. Nada publicado, commitado ou homologado.

## Fechamento das falhas do Linux (22/12, correção autorizada pelo coordenador)

Substitui a tabela Linux, a "falha aberta", a explicação do `DocsBuildReq178Test` e a entrega da seção anterior.

- **Teste da REQ-407:** `flock($trava, LOCK_UN)` antes do `fclose` (BATCH-417).
- **`DocsBuildReq178Test`, causa:** a divisão da suíte, não a onda. O teste não carrega `SddSource` nem `FunctionReferenceHtml`; passa quando a mesma parte tem outro arquivo que os carrega, ou `CoreTransportReq314Test`, que registra um autoload antes dele. Na referência pré-onda os dois estavam na mesma parte; no `linux.py`, com duas partes, ficaram separados. Provas: a base pré-onda pelo `linux.py` deu 3149 testes e zero erros numa divisão favorável; a composição pelo `T/rodar.sh`, zero erros de Docs; carregando os arquivos de cada parte sobre a base, a parte ruim declara só `SddSource`.
- **Roteiro:** `linux.py` mantém `DocsPerfilESddOpcionalTest` na parte do `DocsBuildReq178Test` e deixa de regravar `T/pesos.tsv`. A fragilidade do teste continua no repositório.

| Linux, só Core | `core` | MariaDB | Vitest |
| --- | --- | --- | --- |
| `main` | 3323: 3281 passam, 0 falhas, 0 erros, 42 pulados | 60/60 | 1493/1493 |
| Temas | 3439: 3397 passam, 0 falhas, 0 erros, 42 pulados | 60/60 | 1624/1624 |

- Pulados: 5 já existiam na referência; 37 são integrações das REQs 404, 405 e 407 sem banco, e as 37 passam na rodada MariaDB.
- Windows, a partir de cópia nova: 6 de 6 rodadas sem falha. A derivação sobre a árvore já atualizada não mudou nenhum arquivo.
- Árvore viva igual à cópia testada (memória à parte).
- Entrega do dev1: `C:/Users/otavi/c2f-onda2/A/entrega/dev1-main-sistema.tar.gz`, sha256 `45da491c78c503e94686935615dba57f98ac3b2ff0d4d97b70cfb30c33b73d48`.
