---
id: "BATCH-450"
req: "REQ-440"
title: "Bundle Tailwind consolidado por projeto, camadas CSS e aviso de atualização"
status: "implemented-pending-homologation"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Implementação da DEC-140 (bundle consolidado, opt-in), do BL-168 e do aviso de atualização legível. Publicado só no dev1 em 2026-12-25; falta a homologação humana."
---

# BATCH-450: bundle Tailwind consolidado por projeto

[REQ-440](../human-requests/req-440.md) · [DEC-140](../decisions/DEC-140-bundle-tailwind-consolidado-por-projeto.md). Base: `f1a725afd`.

## 1. Live Todo

- [x] Requisição, lote e decisão abertos.
- [x] Compilação, `css:rebuild` e `css:audit`.
- [x] Runtime, camadas CSS (BL-168), editor visual e Editbar.
- [x] Aviso de atualização. No Original, dois itens ficam abaixo de 4,5:1 (BL-177).
- [x] Derivados em geração única. Refeitos por inteiro depois das correções da primeira regressão.
- [x] Regressão no Linux.
- [x] Revisão independente: aprovada, sem achado bloqueante, alto ou médio.
- [x] Publicação no dev1, com backup, e comparação antes e depois.
- [ ] Provas com login no dev1.
- [x] Recibos e índices.
- [ ] Homologação humana.

## 2. Frentes

Quatro implementadores, com um dono por arquivo e o mesmo contrato técnico.

| Frente | Arquivos |
| --- | --- |
| Compilação e CLI | geração de recursos, `css:rebuild`, `css:audit` |
| Runtime e editor | `gestor/bibliotecas/gestor.php`, editor visual, Editbar |
| Aviso de atualização | recursos do Dashboard e testes de tema |
| Documentos e provas | `memory/`, medições e roteiros |

## 3. Medições

Código final, em 2026-12-25. Tempos numa cópia isolada, na mesma máquina e com 8 núcleos. Pesos no dev1, em 74 medições públicas (37 rotas em 1280 e 393 px).

| Medida | Modo antigo | Consolidado | Rodadas |
| --- | --- | --- | --- |
| `css:rebuild --todos --dry-run` | 4 min 55 s | 3 min 15 s | 1 |
| Sincronização completa, forçada | 21,2 s | **22,9 s** | média de 3 |
| Sincronização com cache | 6,4 s | **8,6 s** | média de 3 |
| Mudar uma classe do layout (281 folhas nos dois) | 11,0 s | **12,8 s** | 1 |
| HTML somado | 22,3 MB | 8,4 MB | 1 |
| CSS dentro do HTML | 15,5 MB | 1,6 MB | 1 |
| CSS por link, sem compressão nem cache | 18,1 MB | **37,7 MB** | 1 |

- **O modo só acelera o `css:rebuild --todos`.** Na sincronização, o bundle é trabalho a mais: cerca de 2 s.
- O bundle sozinho leva de 2 a 3 s. O `css:rebuild` comum levou 5,2 s na cópia e 7,4 s no dev1, este com a conexão.
- O CSS por link soma o arquivo inteiro em cada medição. O bundle tem 338.138 B no dev1, com gzip e cache de um ano; o navegador baixa uma vez por versão.
- No pacote, o bundle tem 291.404 B. A diferença vem de 10 recursos que só existem no banco.
- O Lab registrou falhas de alocação de memória e recusou SSH por instantes durante os tempos. As sincronizações foram repetidas; o `--todos` e a mudança de classe, não.
- Os tempos da prévia que estavam aqui saíram: indicavam ganho na sincronização, e ele não se confirmou.

## 4. Testes e publicação

### Regressão no Linux

| Suíte | Total | Passaram | Pulados | Falhas |
| --- | --- | --- | --- | --- |
| PHPUnit do Core | 4615 | 4453 | 162 | 0 |
| PHPUnit do Site | 2311 | 2286 | 25 | 0 |
| MariaDB do Core | 325 | 325 | 0 | 0 |
| MariaDB do Site | 304 | 304 | 0 | 0 |
| Vitest do Core | 2122 | 2120 | 2 | 0 |
| Vitest do Site | 1151 | 1151 | 0 | 0 |

A primeira rodada teve 4 falhas deste lote. Causas corrigidas: uma cor escrita no código, `pwd -W` fora do Windows e a falta do `which` no servidor. Nenhum teste foi alterado para passar.

### Telas no Windows, sem Lab

- **Site:** 153 de 153.
- **Core:** 526 passaram, 10 pulados e **1 falhou**.
- **A falha:** `tests/E2E/req393-editor-html.spec.js:24`, em inglês com Tailwind. O clique em `#titulo` passou de 10 s. A regressão do Linux rodava ao mesmo tempo.
- **Repetições:** 32 de 32 no código final e 32 de 32 na base `f1a725afd`, em duas séries (8 e 24).
- **Causa não provada.** A carga da máquina é a hipótese. A falha não foi reproduzida na base, e este lote mexeu nesse editor.

### Derivados

Nada perdido na comparação com a base. Duas gerações deram o mesmo resultado, fora os horários. `build.py --check` em 0/0.

### Commits locais, sem push

`3652d8427` (bundle e camadas CSS), `4664adbd3` (aviso), `ad1ebb561` (derivados) e `b13f10f4d` (documentos). O conteúdo é igual ao testado, fora `memory/`.

### dev1

- **Backup:** `/root/req440-dev1/pre-20261225-165028`, restaurado antes em base temporária: 195 tabelas com soma igual e nenhum arquivo diferente.
- **Publicação:** Core, projeto e `css:rebuild`, sem repetir etapa, das 16h54 às 16h56.
- **Rotas:** 64 com o mesmo status e título.
- **Bundle:** token do link igual ao de `asset-versions.json`, cache de um ano, gzip e ETag.
- **Cobertura:** 972 de 1.050 recursos; 78 mantêm folha própria.
- **`css:audit`:** nenhum problema no modo consolidado. Com `--url` em duas páginas, o bundle confere. Há classes sem CSS nelas (6 e 2), não comparadas com o estado anterior: ficam só como observação. A auditoria rodou direto pelo script, porque o comando não funciona dentro do servidor ([BL-180](../backlog/temas/BL-180-css-audit-dentro-do-servidor.md)).
- **Aparência:** 13 das 74 medições mudaram. Causas no recibo do projeto: conflito de cascata que acabou, cor declarada que passou a valer e uma lista que ganhou um item.
- **Preservados:** `.env`, contas e o código dos outros quatro sites do Lab. Nenhum erro de PHP novo no log.
- **Contagens que mudaram:** `paginas` +2, `manager_updates` +2, `api_rate_limits` +2, `sessoes` de 77 para 65 e `sessoes_variaveis` de 11 para 7. As duas páginas são `instalacao-sucesso`, que toda atualização do Core recria e o Dashboard apaga na primeira visita de administrador (BL-172).

### Não provado no dev1

Falta credencial do painel, e criar conta temporária não foi autorizado. Ficam para a conferência humana:

- `login-profile` e `publisher-highlights`. Este último falhou na página inicial, que não tem o bloco; o caminho que cria a própria página exige login. `publisher-index` passou.
- Painel sem o link do bundle e ciclo editar e publicar. Passaram numa cópia do dev1 já publicado: 6 telas sem o link, delta de 174 B, 61 px no celular e 16 px no computador.

## 5. Revisão independente

Primeira rodada: correções pedidas e registradas na DEC-140.

- Cobertura estrita por regra, sem exceção por uso. O bundle inclui as classes das folhas que substitui.
- Critério próprio para o delta do editor: mesma classe, mesmo contexto e mesmos valores; diferente, é emitido.
- Regra do runtime por página, a partir da folha do layout final.
- Manifesto com `css_bytes`, detalhes em arquivo separado e trava única no build.
- `css:rebuild` obrigatório depois de deploy e ao desligar.

Segunda rodada: aprovado com ajustes. Roteiros de publicação corrigidos: o `css:rebuild` que não compila agora falha, a etapa do projeto e as duas voltas só terminam com ele, e uma parada antecipada solta a trava. Provado com 35 casos simulados.

Cobertura medida na segunda rodada: 972 de 1.050 recursos; bundle de 338 KB, 42 KB com gzip.

Achados da prova na cópia, encaminhados à frente da CLI:

- Com `resources/` antigo no disco, o `css:rebuild` gerava bundle sem classes do cabeçalho e do rodapé e mesmo assim as dava como cobertas. Mudavam 50 de 74 medições.
- O `css:rebuild --todos` caía com "MySQL server has gone away" onde o `wait_timeout` do banco é de 10 s.

**Parecer final (2026-12-25): aprovado**, sem achado bloqueante, alto ou médio.

- **Repetido pelo revisor no código final:** testes do bundle na compilação (48) e no runtime (44), leitura das camadas CSS (25) e arquivos minificados (81 de 81).
- **Não verificado por ele:** dev1, execução real da publicação, regressão no Linux, E2E, Vitest, registro da falha do `req393`, zip do distribuído e `build.py --check` depois da geração final. Para esses pontos, vale só o que o implementador mediu, na seção 4.
- **Falha do `req393-editor-html.spec.js:24`:** pela leitura do código, o revisor não vê como o lote a causaria. A carga da máquina é a explicação mais provável, mas não está provada.

Achados baixos:

- **B-1:** itens feitos que estavam desmarcados nos recibos. Corrigido.
- **B-2:** fim de linha do CSS consolidado no repositório do projeto. Registrado no backlog do projeto.
- **B-3:** `pwd` com link simbólico em `deploy-project-v2.sh`. Registrado no [BL-173](../backlog/BL-173-sobras-do-fechamento-bl-171-172.md).

## 6. Pendências

- Homologação humana no dev1, com as provas que pedem login.
- Decidir se o modo consolidado continua ligado e o contraste do aviso no Original ([BL-177](../backlog/temas/BL-177-contraste-do-aviso-no-original.md)).
- Sobras: [BL-174](../backlog/temas/BL-174-verificacao-de-atualizacao-sem-origem.md), [BL-175](../backlog/temas/BL-175-delta-do-editor-depende-do-bundle.md) (alta), [BL-176](../backlog/temas/BL-176-editor-sem-layout-e-peso-da-tela.md), [BL-178](../backlog/temas/BL-178-templates-do-core-com-folha-propria.md), [BL-179](../backlog/temas/BL-179-comparacao-do-delta-casos-menores.md) e [BL-180](../backlog/temas/BL-180-css-audit-dentro-do-servidor.md).

## 7. O que sobrou nas máquinas

Nada foi apagado. A limpeza pede confirmação humana (DEC-136).

- **Windows, `C:/Users/otavi/c2f-req440/`:** `antes-correcao`, `deriv`, `deriv-1`, `e2e`, `e2e-1`, `ensaio`, `pub`, `pub-1`, `teste-export`, `velho` e cinco `teste-roteiros-*`. Guardar `roteiros` e `evid` até a homologação.
- **Cuidado:** várias dessas pastas têm junctions para `node_modules` e `vendor` reais. Desfazer as junctions **antes** de apagar, senão a exclusão alcança o original.
- **Lab:** `/home/otavio/c2f-req440/` (3,1 GB), `/home/otavio/c2f-onda-final/` (resultados `req440*`), bases `c2freq440_antes` e `c2freq440_final` e usuário de banco `c2freq440_app`. As contas sintéticas existem só nessas duas bases. O roteiro `lab/remover-copia.sh` **não** remove a base `c2freq440_final` nem as pastas `inst-final` e `inst-previa`.
- **Backup:** `/root/req440-dev1/`, para manter até a homologação.
