---
id: "BATCH-383"
req: "REQ-373"
title: "Temas isolados Original e Clássico na UI 3.0 (piloto do recurso themes)"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "execution-architect"
target_repo: "conn2flow"
branch: "feat/req-373-temas"
base: "8304c48c"
commit: ""
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Aparência por usuário atrás de flag, com Original e Clássico no recurso nativo themes. Correções do parecer do Master aplicadas (2ª rodada). Publicado só no Lab v3.1; 19 de 19 no aceite e 0 diferença visual com a flag desligada."
---

# BATCH-383 — REQ-373 R3 (temas Original e Clássico)

- **Raiz:** `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow-req373`, worktree autorizada pelo operador. Motivo: a árvore principal estava na branch da REQ-372 com trabalho pendente e a REQ-374 ocupa outra worktree.
- **Base:** `main` em `8304c48c`. Commit seletivo, push e merge autorizados pelo operador em 21/12, na onda 2. Sem release.
- **Destino:** somente o Lab local `v3.1-conn2flow.local`, autorizado pelo operador. Os Labs com a REQ-374 não foram tocados.
- **Preflight:** `mdd req preflight` com 0 erros e 0 avisos.
- **Evidências:** `memory/raw/active/req373/` (roteiros, saídas numéricas e capturas com dados fictícios).
- **Subagentes:** no máximo 2 simultâneos, por ordem do operador, que substituiu os três da REQ. Repasse nativo.

## Decisões do operador (2026-12-21)

1. Worktree a partir da `main`.
2. Lab `v3.1-conn2flow.local` como destino, com cópia de segurança prévia.
3. Migration aditiva com duas tabelas, executada só nesse Lab.
4. Homologação visual da troca entre Original e Clássico: "Ficou legal [...] Até onde eu pude ver, então tá homologado". Dada antes do fim da medição final; não cobre revisão de código nem publicação.

## Contrato

- **Tabelas:** `themes` (base, única por `owner, id`) e `themes_languages` (parcela por idioma, única por `owner, language, id`). Migration `20261221120000_create_themes_tables.php`, idempotente, `down()` vazio (DEC-136).
- **Fontes:** `gestor/resources/themes/` e, opcional, `gestor/resources/<idioma>/themes/`. Dois conjuntos declarativos em `tables_config.json`, sem mudar o laço do compilador.
- **Flag:** `ADMIN_APPEARANCE_ENABLED`, desligada por padrão. `ADMIN_APPEARANCE_DEFAULT` define o padrão do projeto. Ambas no `.env` de exemplo.
- **Identificadores:** `original`, `classic` e `<owner>:<id>` para projeto. Preferência `admin_appearance` na tabela existente.
- **Resolução:** preferência válida, padrão do projeto, Original. Base primeiro, parcela do idioma depois. Donos diferentes nunca se combinam. A leitura não regrava a escolha.
- **Falha segura:** sem flag, tabela, catálogo ou marca no layout, a página sai sem atributo e sem folha de temas.
- **Elegibilidade:** o layout declara `data-c2f-aparencias="1"` no `<html>`. Cópia antiga do layout num projeto continua no visual de sempre.
- **CSS do tema** (`gestor/bibliotecas/aparencias.php`): só regras sob `html[data-c2f-appearance="<id>"]`, sem `!important`, `*` como alvo, `<`, `@import` ou recurso externo. Tema de projeto usa os papéis públicos `--c2fc-*` e classes `.tema-<owner>--<id>-*`.
- **Dono reservado:** o compilador recusa `owner=core` em semente de projeto.
- **Cache:** só por requisição, separado por idioma.

## Entregas

- **PHP:** `aparencias.php` (novo); gravação única de preferência para topbar e perfil; endpoint `admin-topbar-aparencia`; o endpoint genérico do dashboard só aceita a lista exata de chaves dele (ver "Correções do parecer", item 2).
- **Visual:** papéis de cor em `controles.css`; layout, topbar, cards e admin-categorias passam a usá-los; `original.css` e `classic.css`.
- **Interação:** seletor no menu da conta, entre Largura e Idioma; cartões no perfil com prévia, Aplicar, Cancelar e Restaurar original; uma gravação por vez, com volta ao valor confirmado em erro.
- **Projetos com CSS compilado próprio:** 52 utilities geradas pelo compilador ficam em `controles.css`, numa subcamada que perde para o CSS da página. Nenhum projeto precisa recompilar.

## Aceite (numeração da REQ)

| # | Situação | Evidência e lacuna |
| --- | --- | --- |
| 1 | Provado | `main` × flag desligada: 0 diferença em 39 páginas do Core, 35 telas de projeto e 12 interações, a 1440 e 393 px, em repouso, hover, foco e ativo. Clássico sem falha de contraste no piloto. Avatar provado localmente, com imagem, sem imagem, galeria, envio e remoção |
| 2 | Provado, com lacunas | Duas contas, sem flash, valor inválido, falha de gravação, troca rápida, CSRF, anônimo, GET e página pública no Lab. Login por senha provado só localmente, com contas fictícias em SQLite. Tabela ausente e erro 500 só em teste PHP |
| 3 | Provado | `manager:update-all` completo, código 0. SQL, `project` e `user_modified` conferidos |
| 4 | Provado | Medidas abaixo. Reversão pela flag sem remoção |
| 5 | Provado | Original → Clássico → externo → Original sem mudança de arquivo do Core nem de autoria SQL (2.202 linhas de hash e versão, iguais antes e depois da rodada final). Segunda sincronização sem mudanças |
| 6 | Provado em parte | Tema invasor recusado e regra privada aceita no Lab. Página inicial sobrescrita por projeto no mesmo ID, já existente no Lab, ficou idêntica. Projeto fictício com HTML próprio no mesmo ID provado com compilador, sincronizador e roteador reais, em SQLite |
| 7 | Provado | Raiz, variação pt-br, fallback en e tema exclusivo de en; 30 de 30 respostas certas alternando contas e idiomas |

`aceite.mjs` com `ficticio:marca`: **19 de 19**, sem relaxar limites. Na 1ª rodada foram 18 de 19.

## Correções do parecer (2ª rodada)

1. **Recuperação de recursos.** `recuperacao-dados-recursos.php` agora lê `language_agnostic` e resolve a raiz para `themes`. Gerar → recuperar → gerar, em pasta temporária com os `*Data.json` reais (11 tabelas, 160 registros), só muda `themes` em relação à `main`. Dois testes do ciclo falham com o recuperador antigo. A regra ficou restrita a `themes`; a extensão às outras quatro tabelas depende do Master (ver "Decisões para o Master").
2. **Preferências.** Correção do recibo anterior: o endpoint do dashboard **não** tinha bloqueio geral; só as chaves reservadas eram recusadas e qualquer chave desconhecida passava. Agora vale uma lista exata de oito chaves (`dashboard_aba_ativa`, `dashboard_cards_order`, `dashboard_densidade` e `dashboard_widgets_{fonte,layout,modo,primeiro,salvos}`). Nenhum outro endpoint mudou.
3. **Layout alternativo.** O risco era real: a biblioteca `controles` trocava selects, calendário e abas do conteúdo do projeto e até o preço enviado (`1234.50` virava `1234.5`). Agora ela só entra no layout que aderiu, com a flag ligada. Os demais recebem um `<style>` de cerca de 10 KB, só com as cores da topbar. Resultado contra a base: 0 diferença nos 8 casos.
4. **Contraste do tema fictício.** Das 28 ocorrências, 26 vinham de papéis que o tema não definia e herdava do Original; 2 vinham do verde de sucesso, regra compartilhada. A fixture passou a definir os papéis, e o verde escurece com qualquer tema que não seja o Original. `ficticio:marca` e Clássico: 0 ocorrência. O CSS antigo virou o controle negativo `marca-negativa`, que reprova (26 ocorrências no Lab, 30 na fixture local).
5. **Avatar e login.** `Req373LoginEAvatarTest`: login pelo formulário, logout, novo login e segunda conta. A aparência não altera a foto e a foto não altera a aparência.

### Versões dos temas

| Tema | Parcela | `*Data.json` | SQL do Lab |
| --- | --- | --- | --- |
| Original | global | 1 | 1 |
| Clássico | global | 2 | 2 |
| Clássico | pt-br | 1 | 1 |

O retorno anterior ao Master dizia "versão 1" para os dois temas. Os checksums do gerado e do SQL são iguais.

## Medidas da rodada final (pt-br, 1440 px, bytes)

| CSS sem compressão | `main` | Flag desligada | Flag ligada |
| --- | --- | --- | --- |
| Painel: embutido no HTML | 79.962 | 90.185 | 92.769 |
| Perfil: embutido no HTML | 47.459 | 57.495 | 60.079 |
| Folha compartilhada `controles.css` | 109.674 | 131.064 | 131.064 |
| Demais CSS | 9.260 | 9.260 | 9.260 |
| **Total do painel** | 198.896 | 230.509 | 233.093 |
| **Total do perfil** | 166.393 | 197.819 | 200.403 |

- **De onde vem o acréscimo, com a flag desligada:** 21.390 bytes são da folha compartilhada; o CSS embutido soma 10.223 no painel e 10.036 no perfil.

| Transferência medida (Chromium) | Cache frio | Cache quente |
| --- | --- | --- |
| HTML do painel, desligada / ligada | 604.830 / 607.827 | 604.710 / 607.698 |
| HTML do perfil, desligada / ligada | 214.736 / 226.826 | 214.559 / 226.646 |
| `controles.css` (gzip) | cerca de 28.650 | 0 |
| Demais CSS (gzip) | cerca de 2.770 | 0 |

- O Lab comprime CSS e JS, mas não o HTML, que leva o CSS embutido. Com gzip, por **cálculo**, o HTML do painel iria de 604.269 para 49.776 bytes e o do perfil de 214.382 para 33.187.
- `controles.css` com gzip, por cálculo: 24.951 na `main` e 28.520 no lote (+3.569). Não há medida de rede da `main`.
- **Consultas** (`main` / desligada / ligada): painel 720 / 719 / 720; lista 511 / 510 / 511; perfil 651 / 656 / 669. No perfil a medição anterior foi 650 e 663. A conta tinha uma sessão ativa a mais e a tela monta um cartão por sessão; é a explicação provável das 6 a mais nos dois estados. O custo da flag no perfil segue em 13.

**Regressão, flag desligada × `main`:** 0 diferença visual em 39 páginas do Core, 35 telas de projeto (1440 e 393 px) e 12 interações. A `main` foi emulada no navegador a partir de `8304c48c`; dois controles negativos confirmaram que a comparação acusa mudança.

## Testes

- Vitest: 1.479 aprovados.
- PHPUnit, em um processo só: 3.047 testes, **nenhum erro**, 18 pulados.
- Correção: os "6 erros da `main`" do recibo anterior (`ApiMemoriaMinimaTest`, `DocsBuildReq178Test`) só aparecem quando a suíte é dividida em processos, como fizemos antes. `DocsBuildReq178Test` depende de um arquivo carregado por outros testes. Não são defeitos da `main` nem do lote.
- `AtualizacoesSistemaTravaBackupTest` é instável conforme a ordem, igual na `main`.

## Defeitos achados e corrigidos no lote

- O higienizador de HTML apagava comentários dentro de strings e desfazia o isolamento de um tema malicioso.
- Trocar classes literais por tokens tirava do CSS compilado classes que outros componentes usavam (hover do menu, miniatura, cabeçalho de widget). Há teste que compila e compara com a `main`.
- Telas de projeto com `tailwind-page-bundle` perdiam as cores do menu e da topbar, mesmo com a flag desligada (9 telas no Lab).

## Contrastes herdados do Original

Iguais na `main`, não alterados por contrato: 13 tipos, 40 ocorrências. O Clássico não os tem.

| Grupo | Razões |
| --- | --- |
| Bordas de controle (mínimo 3:1) | filtro do menu 1,72; busca do painel 1,36; select 1,48; busca da lista 1,48; campo de edição 1,49 |
| Textos do painel (mínimo 4,5:1) | 3,74; 4,10; 4,34; 4,35 |
| Botões e select vazio (mínimo 4,5:1) | azul 4,02 (dois tipos); verde 3,65; select vazio 2,56 |

Na rodada final o Original deu 36 ocorrências, porque a conta estava na aba Widgets; na aba Módulos o conjunto da `main` reaparece.

## Integração com as REQ-367, 371 e 372

Sequência do Master: 367/371/372 primeiro, 374 se validada, 373 por último. Uma simulação de merge, fora das árvores, mostrou um risco que o git **não** acusa:

- `usuario_preferencia_chave_reservada()` existe na 371 e na 373. O git mantém as duas sem conflito e a reserva do Gravatar se perde. Mantenha só a da 373 e inclua `USUARIO_GRAVATAR_CHAVE` em `$reservadas`.
- No conflito de `usuario_preferencias_carregar()`, mantenha `formato` e some a chave e o desvio do Gravatar.
- `testReservasDaAparenciaEDoGravatarSomamNaIntegracao` acusa a perda. Na simulação, `testAcaoDoPerfilVerificaNaHora`, da 371, falhou em todas as variantes; a causa provável é o `perfil-usuario.php` da 371, ausente na cópia. Conferir no merge real.
- Conflitos prováveis em `gestor.php`, `admin-topbar.php/.js`, `controles.css`, `usuario-preferencias.php`, `dashboard.php`, `perfil-usuario.*` e nos derivados. Regerar derivados e `cli/demo-wasm.allowlist`.

## Decisões para o Master

1. **Recuperação das outras tabelas `language_agnostic`** (`usuarios`, `usuarios_perfis_modulos`, `usuarios_perfis_modulos_operacoes`, `categorias`): hoje a recuperação grava em `pt-br/`, que o compilador não lê. Corrigir faria a recuperação sobrescrever as sementes reais. O impacto passa do lote; não foi alterado.
2. **Commit seletivo** e integração: autorizados em 21/12. `AlvosIaData.json` ficou fora do commit: só tinha incremento de `versao`.

## Pendências e riscos

- [x] Segunda revisão do Arquiteto Master: favorável ao fechamento técnico e à integração.
- [ ] Alerta de integração: a `main` de 21/12 (`8304c48c`) ainda não tem a REQ-371. Quando ela entrar, somar `USUARIO_GRAVATAR_CHAVE` à reserva da 373 (ver "Integração com as REQ-367, 371 e 372").
- [ ] Sem prova: login por senha e troca de foto no Lab (não há conta fictícia); tabela `themes` ausente e erro 500 em servidor real; recuperação pela API com MySQL; projeto com Tailwind v3 no layout alternativo.
- [ ] Limites da recuperação: não devolve `user_modified` nem `project`; dois donos com o mesmo ID de tema disputam o mesmo arquivo de CSS, limite que também é do compilador.
- [ ] Telas fora do piloto ficam só parcialmente no Clássico: `admin-atualizacoes`, `admin-environment`, `admin-cron` e `variables`. Contraste baixo em `admin-cron`, `admin-comunicacao` e `admin-arquivos`; borda do campo do Assistente com 2,72:1. Matéria do BL-096.
- [ ] Páginas do painel em iframe (seletor de arquivos) ficam no visual padrão, pois dividem o layout com a Editbar. Canal distribuído sem propagação, conforme o escopo.
- [ ] Tema recusado gera uma linha de log por página.
- [ ] Defeitos anteriores ao lote, não corrigidos: em SQLite nenhuma preferência é gravada, porque o dialeto não traduz `ON DUPLICATE KEY UPDATE` (a Demo WASM usa SQLite e deve ser afetada; não testada); Fatal em `interface.php:5356` na listagem AJAX sem sessão; aviso em `interface.php:5948`; o endpoint genérico do dashboard aceita GET para as próprias chaves; rolagem horizontal de 37 px no perfil em 393 px, aba Dados Pessoais.
- [ ] Origem não apurada: 403 em `widget-render` com três páginas abertas ao mesmo tempo em sessão recém-criada (2 de 4 tentativas); datas no formato do outro idioma quando pt-br e en carregam em paralelo na mesma sessão. O lote não mexe em CSRF nem em `widget-render`; não testado na `main`.

## Estado do Lab e reversão

- Pipeline da 2ª rodada completo, sem choques; `themes` sem mudança na nova sincronização. Autoria SQL idêntica antes e depois da medição.
- Flag ligada; contas em `original`; temas fictícios inativos (`status='I'`), sem exclusão.
- Reversão: `ADMIN_APPEARANCE_ENABLED=false`. As tabelas ficam paradas.
- Cópia anterior ao lote (Core 3.0.15): `/root/backup-req373-20261221/` no Lab, banco e arquivos.
- Worktree a remover depois da integração: desfazer antes as junctions `vendor`, `node_modules` e `dev-environment/data`.

[ ] Homologação formal do lote por _____

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
