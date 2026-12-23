---
id: "BATCH-397"
req: "REQ-387"
title: "Inventário automatizado e reproduzível de aparência"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-387-389-temas-onda-2"
base: "6000581e"
commit: ""
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Ferramenta Python somente leitura que separa autoria, consumidores, CSS compartilhado e derivados, classifica cores literais, simula substituições e gera a matriz priorizada. Rodada 2 aplica a revisão independente: contrato real dos layouts, classes alternadas por JS, sentinela completa. 42 testes Python, 1 PHPUnit e duas execuções com sha256 iguais."
---

# BATCH-397 — REQ-387 (inventário de aparência)

- **Categoria B.** Só checks locais: sem deploy, sem Lab, sem banco. A ferramenta não escreve em `gestor/`.
- **Raiz:** worktree `conn2flow-req373`. Sem commit, push ou troca de branch neste recibo.
- **Evidências:** `memory/raw/active/req387/` (`inventario.json`, `inventario.md`, `matriz.md`, `simulacao.diff`, `prova.txt`).
- **Referência do piloto:** commit `5b49d12a` (temas Original e Clássico).

## Contrato e uso

Arquivos: `cli/scripts/ui_inventario.py`, `cli/scripts/ui_inventario.excecoes.json` (exceções versionadas), `tests/Unit/Python/test_ui_inventario.py` e `tests/Unit/PHP/Req387InventarioAparenciaTest.php` (roda os testes Python; pula com aviso sem Python e falha se `CI` estiver definida).

```
python cli/scripts/ui_inventario.py [--formato md|json] [--modulo M] [--papel P]
python cli/scripts/ui_inventario.py --saida <pasta fora de gestor/>     # json, md, matriz e simulacao.diff
python cli/scripts/ui_inventario.py --simular                           # diff só na saída
python cli/scripts/ui_inventario.py --gravar-base <arquivo>             # linha de base (não gerada neste lote)
python cli/scripts/ui_inventario.py --sentinela --base <arquivo>        # código 1 se surgir cor literal nova
```

- **Leitura:** `gestor/resources`, `gestor/modulos/*`, PHP de `bibliotecas` e `controladores`, e `gestor/assets/{global,interface,interface-v2,dashboard,configuracao,widgets}`. Com Git, só entram arquivos rastreados ou não ignorados. Nunca lê `dev-environment`, `.env`, `vendor`, `node_modules`, bibliotecas de terceiros nem banco. Recusa `--raiz` sem `gestor/`.
- **Escrita:** só com `--saida` ou `--gravar-base`, nunca dentro de `gestor/` (código 2). Um arquivo existente só é sobrescrito se tiver a assinatura da ferramenta (`ui_inventario v2` na 1ª linha, ou o campo `ferramenta` no JSON). Se um alvo for recusado, nada é gravado. `--saida memory/human-requests/temas` não apaga mais o `inventario.md` normativo. `--sentinela` junto de `--gravar-base` é recusado.
- **Procedência separada:** autoria HTML, autoria CSS, consumidor PHP, consumidor JS, CSS compartilhado. Derivados (`*.precompiled.css`, `*.min.*`, `db/data`) só são contados.
- **Classificação:** `tema` (inequívoco, com token do contrato), `ambiguo`, `fora-do-contrato`, `semantico` (erro, sucesso, aviso, info), `marca`, `autoral`, `dado`, `estrutural`, `adiado`, mais os estados `estado-fallback` (reserva em `var(--x, #hex)`) e `estado-token` (definição `--c2fc-*`). Exceções exigem `motivo` e filtram por arquivo (glob), valor e linha.
- **Contrato dos layouts (A4):** só página, layout e componente que aderem a temas (`data-c2f-aparencias`) contam. Tela ou layout que não adere (login, cadastro, senha, OAuth, públicos, 3D, iframe) vira `fora-do-contrato`, sai da simulação e dos totais por módulo. Componente usado dos dois lados vira `ambiguo` com `compartilhado_publico`. Componente sem rota conhecida mantém a classificação.
- **Classes alternadas por JS (A3):** `classList.*`, `addClass/removeClass/toggleClass`, `.replace(`, `.concat(`, arrays e constantes de classes em JS. A classe do HTML vira `ambiguo` com `alternada_por_js` (arquivo:linha) e sai da simulação. Atribuir `className` a elemento criado no JS e strings de marcação não contam. Escopo: JS do mesmo módulo, JS global (`assets`, `bibliotecas`, `controladores`) e, para recursos do Core, JS de qualquer módulo. O casamento é pelo token inteiro (`hover:bg-slate-100`), não pelo elemento.
- **Papéis (A5):** fundo `sky-50` com texto ou borda `sky` (e as regras CSS equivalentes) é aviso informativo; `bg-white` de `<iframe>` é autoral (prévia); a peça branca da chave sobre a ação é `controle-sobre-acao`, ambígua; o `html-editor*.js` é `adiado` (mistura interface e conteúdo) e a simulação do publicador dentro do editor é autoral, ambos por exceção. `marca` só com fronteira de palavra (`logo-x` sim; `catalogo` e `dialogo` não); `dataset` solto não é mais dado.
- **Sentinela (A2):** conta toda classificação, com a classificação na chave (`arquivo|classificação|valor`), e só isenta exceção explícita do JSON. Acusa classe semântica nova, `style` com cor, nome de cor (`color:red`), cor em JS, reserva nova em `var(--x, #cor)` e arquivo de marca novo.
- **Detecção:** `solid #ff00aa` em JS não é mais confundido com `id`; nomes de cor CSS (148) em propriedades de cor e em `fill="white"`; valores arbitrários do Tailwind (`shadow-[0_0_4px_#fa0]`, `bg-[linear-gradient(#…)]`, `[--x:#…]`); literal de regex JS com aspas não engole a cor seguinte.
- **Simulação:** só `tema` com token, autoria HTML/CSS e CSS compartilhado; a saída começa por uma linha de assinatura e `git apply --check` a aceita. `exige_citacao` marca a classe que PHP/JS também cita; a simulação não escreve o comentário de citação do piloto.
- **Matriz (M3):** só páginas cujo layout adere a temas. Cada linha separa dependências declaradas (`tailwind_dependencies`) de componentes citados literalmente no HTML da página ou no PHP/JS do módulo, e mostra inequívocos / alternados / ambíguos. Prioridade: P1 = admin-atualizacoes, admin-environment, admin-cron e variables com qualquer candidato; P2 = admin-comunicacao e admin-arquivos; P3 = demais com inequívoco na página, nas dependências ou nos citados; P4 = resto.
- **Saída determinística:** ordem estável, `/` nos caminhos, sem data nem caminho absoluto, com SHA do HEAD, hash do conteúdo (1.936 arquivos) e hash das exceções.

- **Ajuste da REQ-388:** a base é aninhada (arquivo > classificação > valor), sem SHA, e a sentinela não conta token oficial de `controles.css` nem a reserva dele; formato em [BATCH-398](BATCH-398.md).

## Números (HEAD `6000581e`)

| Procedência | tema | ambíguo | fora do contrato | semântico | autoral | marca | estrutural | adiado | fallback | token |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| autoria HTML | 2.896 | 1.209 | 714 | 602 | 5.827 | 56 | 2 | 0 | 2 | 0 |
| autoria CSS | 112 | 370 | 128 | 56 | 48 | 0 | 220 | 0 | 184 | 69 |
| consumidor JS | 57 | 196 | 0 | 109 | 0 | 0 | 44 | 373 | 0 | 0 |
| consumidor PHP | 78 | 58 | 0 | 34 | 0 | 0 | 0 | 0 | 0 | 0 |
| CSS compartilhado | 3 | 80 | 0 | 73 | 21 | 0 | 12 | 0 | 14 | 124 |

- Antes da revisão eram 4.182 inequívocos; agora são 3.146. A diferença vem de 842 achados fora do contrato, 524 classes alternadas por JS (368 em páginas e componentes do contrato, nos totais por módulo) e dos papéis corrigidos (info, prévia, chave).
- Fora do contrato: 842 achados em telas que não aderem a temas (perfil-usuario 468, com login, cadastro, senha e OAuth; dashboard 228, com a barra do site e o painel 3D; gestor 144, com layouts públicos e CSS do 3D). 329 achados de componentes são compartilhados com essas telas e ficaram ambíguos.
- Derivados, à parte: 634 arquivos, 9.247 utilitários de cor, 48.295 literais. 8 classes dinâmicas. Divergência pt-br x en: 1 recurso.
- Matriz: 218 linhas (109 rotas por idioma), só com layout que adere. P1 10, P2 6, P3 202.

### Por módulo, só o contrato (2 idiomas)

| Módulo | inequívocos | alternados por JS | ambíguos | literais CSS | PHP/JS |
| --- | ---: | ---: | ---: | ---: | ---: |
| admin-atualizacoes (P1) | 434 | 0 | 98 | 0 | 68 |
| admin-environment (P1) | 198 | 0 | 4 | 0 | 2 |
| admin-cron (P1) | 162 | 0 | 38 | 0 | 16 |
| variables (P1) | 4 | 0 | 2 | 0 | 0 |
| admin-comunicacao (P2) | 144 | 10 | 14 | 0 | 20 |
| admin-arquivos (P2) | 83 | 6 | 102 | 150 | 1 |
| perfil-usuario | 200 | 150 | 167 | 2 | 15 |
| dashboard | 15 | 8 | 303 | 174 | 102 |
| gestor (Core) | 210 | 160 | 228 | 84 | 18 |

Rotas pt-br (página: inequívocos / alternados / ambíguos / CSS; dependências declaradas; citados no PHP):

| Prio | Rota | Página | Dependências | Citados | PHP/JS |
| --- | --- | --- | --- | --- | --- |
| P1 | /admin-atualizacoes/ | 1 / 0 / 0 / 0 | 184 / 4 / 63 | 2 comp., 0 / 0 / 0 | 68 |
| P1 | /admin-environment/ | 98 / 0 / 2 / 0 | 5 / 4 / 18 | 1 comp., 0 / 0 / 0 | 2 |
| P1 | /admin-cron/ | 74 / 0 / 18 / 0 | 34 / 32 / 30 | 0 | 16 |
| P1 | /variables/ | 2 / 0 / 1 / 0 | 29 / 21 / 32 | 0 | 0 |
| P2 | /admin-comunicacao/ | 65 / 5 / 4 / 0 | 5 / 4 / 18 | 0 | 20 |
| P2 | /admin-arquivos/ | 20 / 3 / 43 / 55 | 9 / 12 / 18 | 2 comp., 0 / 0 / 1 | 1 |
| P3 | /perfil-usuario/ | 86 / 52 / 47 / 0 | 31 / 42 / 54 | 17 comp., 0 / 4 / 4 | 15 |

Em `/perfil-usuario/` a rodada 1 mostrava 136 inequívocos e 21 ambíguos; agora são 86 inequívocos, 52 alternados (abas, `CLASSES_ABA_ATIVA`) e 47 ambíguos, mais 17 componentes citados no PHP do módulo (2FA e login social) que a rodada 1 não via.

## Calibração com o piloto

Nos arquivos migrados em `5b49d12a` não restam inequívocos em: layout administrativo (HTML e CSS), `admin-topbar-tailwind`, `admin-categorias-adicionar/editar` e `dashboard-cards-tailwind.css`. Restam, explicados:

- `dashboard-cards-tailwind.html`: o seletor de densidade P/M/G, cujas classes o JS do Dashboard alterna; agora aparecem como alternadas por JS (ambíguas), não como inequívocas.
- `controles.css`: 1 inequívoco (`#cbd5e1` da borda de `.c2fc-alerta`, linha 637). O aviso informativo (`.c2fc-nota`, `.c2fc-alerta-info`) é semântico e a peça branca da chave é ambígua.

## Validação

- `python -m unittest tests/Unit/Python/test_ui_inventario.py`: 42 testes, 0 falha. `php vendor/bin/phpunit --filter Req387InventarioAparenciaTest`: 1 teste, aprovado. Cada item da revisão tem teste. Conferi que falham sem a correção: com a regra antiga de âncora e a contagem antiga da sentinela, 3 dos testes novos reprovam (6 falhas, contando os subtestes). Os demais cobrem comportamento que não existia (`fora-do-contrato`, `alternada_por_js`, assinatura, matriz com citados), reprovam por construção.
- Provas (`prova.txt`): duas execuções no mesmo HEAD com sha256 iguais nos quatro arquivos; `git status --short gestor/` vazio antes e depois; `git apply --check` do diff aceito.
- Amostra manual de 26 achados de categorias diversas, mais as 12 telas da revisão (admin-arquivos.html:70, admin-comunicacao.html:73 e 219, admin-arquivos-adicionar:21 e 42, atualizacoes-lista:9, perfil-usuario-sessoes:48, controles.css 384, 490 e 638, `.menu-panel-notice`), todas com a classificação esperada. Linha e coluna dos 13.771 achados conferidas automaticamente contra o texto (0 divergência).
- Tempo: cerca de 6 s por execução. JSON de 3,2 MB.

## Limites reais

- "Inequívoco" quer dizer que a classe ou valor está no mapa calibrado no piloto, não prova de equivalência visual. Revisar a simulação e citar as classes onde `exige_citacao` for verdadeiro (3.389, porque a busca é global e conservadora).
- O casamento de `alternada_por_js` é pelo token inteiro dentro do módulo ou do JS global, não pelo elemento. Uma tela do módulo que use a mesma classe sem alternância também fica ambígua (524 achados). Falta correlacionar por `id` ou `data-*` se o Master quiser separar.
- Classe inteira numa variável ou montada fora do padrão prefixo + concatenação não é vista. O tokenizador de strings PHP/JS é simples; hex de 3 ou 4 dígitos só vale com palavra de cor na linha. `hsl`, `oklch` e `lab` são contados e nunca mapeados; semântica por matiz só em hex e `rgb`.
- Rotas de componente vêm das dependências declaradas e de ids citados literalmente; inclusões montadas em tempo de execução ficam de fora. Componente sem rota conhecida mantém a classificação.
- A exceção de login social cobre o arquivo inteiro de `perfil-usuario-login-metodos` (56 achados como `marca`), inclusive classes que não são do logotipo.
- `autoral` inclui todo o tipo de recurso `templates` e `layout-emails` (5.896 achados), sem revisão item a item.
- A simulação lê o texto sem BOM; o diff de arquivo com BOM não traz o BOM no contexto.

## Decisões para o Master

1. Exceções ativas, a confirmar: `html-editor*.js` (adiado), simulação do publicador no editor e `quill-content.css` (autoral), Dashboard 3D e `interface-v2` (estrutural, fora do contrato), logos de login social (marca).
2. Gerar a linha de base da sentinela (`--gravar-base`) só depois da REQ-388 decidir o que entra.
3. Correlação por elemento para as classes alternadas por JS, se o ruído de 524 ambíguos atrapalhar a REQ-389.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
