---
id: "BATCH-402"
req: "REQ-392"
title: "Cobertura real das rotas, dos estados e das ocorrências do Clássico"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-392-395-temas-onda-3"
base: "fbed986f6"
commit: ""
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Das 109 rotas em escopo, 104 têm execução real no Lab, 1 vale só por tela montada e 4 seguem pendentes. Seis aprovações da REQ-389 tinham medido outra tela; três foram refeitas e três voltaram para pendente. Nenhuma regressão de tema encontrada."
---

# BATCH-402: REQ-392 (cobertura real)

Categoria B: só medição e evidência, sem mudança em `gestor/` nem em `tests/`. Raiz: worktree `conn2flow-req373`. Lab `v3.1-conn2flow.local`, banco `u11_c2f`. Sem pipeline, deploy ou outro destino neste lote; o pipeline da onda está no fechamento.

## Rotas

Matriz única em `memory/raw/active/req392/matriz-rotas.md`. Denominador: 113 rotas, 4 fora de escopo, 109 em escopo.

| Situação | Rotas |
| --- | ---: |
| aprovada com execução real no Lab | 104 |
| aprovada só por tela montada (`/admin-plugins/executar/`) | 1 |
| pendente | 4 |

- Das 11 rotas do lote, 10 foram fechadas com execução real. `/admin-plugins/editar/` segue pendente: o cadastro exige um ZIP e o grava em `contents/plugins/`.
- **Correção da REQ-389:** o roteiro não comparava a URL final com a pedida, e 20 das 303 coletas mediram outra tela. Seis rotas tinham sido aprovadas assim. `/admin-ia/editar/`, `/admin-layouts/editar/` (pt-br) e `/modulos/variaveis/` foram refeitas e passaram. `/dashboard-pages/clonar/`, `/dashboard-pages/editar/` e `/equipe/` voltaram para pendente.
- Coleta: 13 rotas, 52 coletas (pt-br e en, 1440 e 393 px), 0 erro. Original e recurso desligado contra a versão `e8b5df66d` emulada no navegador: 0 diferença, em repouso e com hover, foco e ativo forçados. O controle negativo acusou 148 elementos.
- Nas 3 rotas refeitas, o Clássico tem 0 ilha em repouso, agora medido em 1440 e 393 (`ilhas.mjs --rotulo=labX --lang=pt-br,en --vp=d,m`: 12 coletas, 3.256 cobertos). Antes, só 1440 tinha sido medido.
- Clássico: 0 falha de contraste. 16 bordas de um `<pre>` escuro em `/admin-atualizacoes/detalhe/` mantêm a cor, por desenho (`controles.css:252`).

## Estados

| 211 não atingidos na REQ-389 | Estados |
| --- | ---: |
| alcançados agora | 183 |
| excluídos, com prova no código | 6 |
| pendentes | 22 |

Pendentes: `admin-plugins` 6, `dashboard-pages` 6 e `dashboard-pages/editar` 10. Outros 8 estados contados como atingidos estavam em tela trocada: 2 refeitos e 6 pendentes (`equipe` 4, `dashboard-pages/editar` 2). **Sobre os 812: 778 alcançados, 6 excluídos, 28 pendentes.**

Exclusões (cada uma em 1440 e 393):

| Estado | Motivo | Prova |
| --- | --- | --- |
| `admin-ia/editar` diálogo de exclusão | a tela de edição não tem botão de excluir; o único fica na lista | `admin-ia.js:584` (`.excluir-servidor`), `admin-ia-listar.html:50`; nenhum no HTML de `admin-ia-editar` |
| `forms-submissions` diálogo de exclusão | a lista só declara a opção `visualizar` | `forms-submissions.php:394-401` |
| `admin-templates/adicionar` erro de validação | **defeito do produto**, não estado inexistente (abaixo) | `admin-templates.php:167-171`, `interface-tailwind.js:279-287` |

Voltaram a pendente as 4 exclusões sem prova: "busca sem resultado" em `admin-plugins` e `dashboard-pages` (1440 e 393). Sem registro, a lista mostra o estado vazio e esconde os filtros; a cena de busca só aparece com ao menos um registro (`interface-listar-tailwind.js:230-236`).

**Erro de validação que não aparece em `admin-templates/adicionar`.** A regra declara `'campo'=>'nome'` e `'identificador'=>'template-nome'` (`admin-templates.php:167-171`). `interface.php:2776-2777` grava o identificador, mas `validarFormulario` (`interface-tailwind.js:279-287`) procura só `[name=campo]`/`#campo`, não acha e sai sem validar. O servidor ainda valida `template-nome` (`admin-templates.php:66-75`). Mesmo padrão, por busca em `roteiros/valida-identificador.py` (107 regras lidas, 15 com campo ausente do HTML e identificador presente): `admin-paginas.php` 202, 208, 765, 771, 1161, 1167; `admin-templates.php` 169, 557, 787; `publisher-pages.php` 731, 737, 1634, 1640, 2321, 2327. Dívida anterior ao tema; não corrigida.

Cada estado alcançado agora foi medido também com hover, foco e ativo forçados: contraste novo 0. Contra a versão anterior, amostra de 37 dos 183: 0 diferença no Original e desligado. As 99 reprovações de contraste da coleta de estados `lab3` são todas do mesmo tipo: `textarea` sem classe, 1:1, #000 sobre #000 (89 `div>div>textarea` e 10 `div:2>div>textarea`). É a captura de teclado do CodeMirror, falso positivo já tratado na REQ-389 (`roteiros/herdadas.mjs estados/lab3`).

## Ocorrências

- **60 de cor** (1440 px): `forms/view` 22 e rótulo cinza de Atualizações 2, corrigidas na REQ-389; miniaturas de aparência do perfil 30, por desenho; Assistente de IA 6, projeto privado. Remedidas: restam 36.
- **57 de superfície** (1440 px): prévias em `iframe` 19, por desenho; páginas do layout antigo fora de escopo 25; pino da chave do dashboard 10, das quais 5 são o mesmo dashboard contado em `equipe`; `forms/view` 2 e filtro de Arquivos 1, corrigidas.

## Banco

- Cópia antes da primeira gravação: feita na máquina do Lab, fora do repositório, com acesso restrito. Legível e com 159 tabelas; a restauração não foi testada.
- 8 registros "REQ392 teste": `galleries`, `forms_search`, `publisher_highlights` e `forms_submissions`, IDs 1 (pt-br) e 2 (en). Detalhe em `registros-criados.md`. Ficam no Lab; retirada só com confirmação do operador.
- Páginas, layouts, componentes, modelos, temas, `alvos_ia`, os 8 `user_modified`, arquivos de `contents/` e `.env`: iguais antes e depois.
- Mudou além dos registros: contador de acesso, logs do formulário, sessões, cron, e o token de linha de comando da conta 1, trocado por `auth:cookie`. A preferência `editbar_ativa` foi regravada com o mesmo valor por um Chrome comum em `/perfil-usuario/`, não pelos roteiros. Houve, portanto, outro uso do Lab durante o lote.

## Dívidas anteriores ao tema

- Modal de exclusão das telas de edição: o foco não entra, nem com Tab. Igual na versão anterior. O diálogo de exclusão das listas recebe o foco.
- Arquivos em 393 px: "Excluir selecionados" passa 53 px da barra e cria 37 px de rolagem lateral. Igual na versão anterior.
- Galerias (adicionar, clonar, editar): a prévia pede uma imagem com o marcador `[[item#...]]` literal e recebe 404.
- `forms-search/clonar`: a prévia mostra `[[option#value]]` literal (marcadores em `forms-search.widget.php:101-120`).
- `publisher-highlights` em en: rótulos em português.
- `forms-submissions/view` em 393 px: rótulos partidos.
- Validação no navegador ignorada quando a regra usa `identificador` (15 regras, acima).

## Limites

- Zoom de 200% medido só em pt-br e numa rota por módulo.
- Estados de tela só em pt-br; contra a versão anterior, por amostra.
- Recurso desligado simulado no navegador; a flag real não foi desligada no Lab.
- As 90 rotas da REQ-389 sem en 393 foram medidas na coleta consolidada.

## Coleta consolidada (concluída no Lab em 2026-12-21)

`bash memory/raw/active/req392/roteiros/coleta-consolidada.sh`, depois do pipeline. Cobre as 208 combinações rota × idioma em 1440 e 393 (inclui as 90 em en 393), zoom de 200% (720x450, densidade 2) em 34 rotas (uma por módulo), referência `e8b5df66d` emulada, controle negativo, conferência de destino, contraste e ilhas, estados em pt-br, editor HTML sem salvar (Tailwind e Fomantic, escolhidas por SELECT), aviso de manutenção por 503 interceptada, capturas das 3 rotas refeitas, tamanhos servidos, SELECT e rede, e foto do banco antes e depois. Para sem auth:cookie se a sessão tiver caído e deixa o dashboard de fora se `instalacao-sucesso` existir. A medida "antes" de SELECT e rede exige abrir o Lab no estado atual: `roteiros/antes.sh`, só com ok do coordenador.

Ensaio sem o Lab (`roteiros/ensaio.mjs`, servidor local): destino desviado vira erro, zoom coletado, aviso em 18/18 casos e editor 6/6 aberturas, com 96 comparações e 0 diferença contra a referência. `estados.mjs` grava e compara a URL final, mas o desvio ainda não foi exercitado. Na primeira passada do ensaio do editor com emulação, `emul.mjs` buscou o documento pelo Node, fora do redirecionamento do navegador: 6 GETs anônimos de `/admin-paginas/editar/` chegaram ao Lab real. Foi só leitura, sem cookie, e o vazamento foi corrigido.

### Resultado

As rotas foram medidas por inteiro nas duas versões. A repassada dos 812 estados foi interrompida a pedido do operador, por repetir o mesmo componente em cada módulo (só o diálogo de exclusão, 73 vezes), e trocada por amostra: um exemplar de cada estado por largura, 214 ao todo (`roteiros/amostra.mjs` e `coleta-final.sh`). Regra do operador para os próximos lotes: amostra por componente em cada lote e varredura completa só de vez em quando, depois de vários lotes.

| Medida | Resultado |
| --- | --- |
| Combinações rota x idioma coletadas em 1440 e 393 px (208 previstas) e erros | 208 de 208 (416 coletas), 0 erro; inclui as 90 em en 393 |
| Coletas com URL final diferente da pedida | 0 |
| Original e recurso desligado contra `e8b5df66d` | 450 coletas: 449 iguais. `dashboard` pt-br 393 acusou preenchimento 0 em 16 cartões; repetido duas vezes nas duas versões, 0 diferença (momento da captura) |
| Controle negativo | 22 elementos diferentes em 3 rotas: a comparação enxerga mudança |
| Clássico: contraste novo e ilhas | Contraste novo 0. Ilhas nas rotas: 16, as bordas do `<pre>` de `admin-atualizacoes/detalhe`, por desenho. Ilhas nos estados: 72, sendo 60 das miniaturas de tema do perfil (por desenho) e 12 do Assistente de IA (projeto privado) |
| Zoom de 200% (34 rotas) | 34 coletas, 0 erro, dentro das 450 acima |
| Estados em pt-br | 713 medidos na versão nova. Contra a versão anterior, amostra de 214 (1440 e 393): 1 diferença, a opacidade da animação de carregamento de `dashboard-3d`, fora de escopo |
| Editor HTML e aviso de manutenção no Lab | Editor sem salvar em página Tailwind e Fomantic: 96 comparações, 0 diferença, conteúdo do autor intacto. Aviso: 18 casos, 0 falha |
| Tamanhos servidos, SELECT e rede, antes e depois | `controles.css` 146.367 → 146.461 bytes (gzip em rede 30.928 → 30.937); `html-editor.min.js` 193.819 → 203.560 (48.049 → 49.649); `global.min.js` 22.426 → 22.630 (7.170 → 7.225). Rede quente 0 B de corpo. SELECT iguais nas 5 páginas medidas (503, 501, 659, 659 e 631) |
| Foto do banco antes e depois | Só sessões, cron, limite de requisições e a data de `admin_appearance` da conta 1, regravada com o mesmo valor por um Chrome comum que usava o Lab às 18h06 (a coleta usa HeadlessChrome). Páginas, componentes, temas, `alvos_ia` e registros iguais |

## Fechamento da onda (`3cc0f37b6`)

- **Pipeline:** `./c2f manager:update-all --target=conn2flow-v31-local`, 14,0 s, código 0. No banco, só os 2 componentes `html-editor-tailwind` (pt-br e en) foram atualizados.
- **Vitest:** 131 arquivos, 1.541 testes. **PHPUnit** em clone limpo no Linux: 3.060 testes, 0 falhas, 10 pulados, todos por ambiente (3 a mais que na onda 2, por falta de `node_modules` no clone; esses 3 passaram no Windows). **Sentinela:** ok, base não renovada.

## Pendências

- Prova real de `/admin-plugins/editar/`, `/dashboard-pages/clonar/`, `/dashboard-pages/editar/` e `/equipe/`.
- 28 estados pendentes, sobre os 812.
- Homologação humana.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
