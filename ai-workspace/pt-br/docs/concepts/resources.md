---
title: "Sistema de recursos"
description: "Como layouts, páginas, componentes, templates e variáveis saem dos arquivos em resources/, chegam ao banco de dados e preservam edições feitas no painel."
section: concepts
order: 30
sources:
  - gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php
  - gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php
  - gestor/resources/resources.map.php
  - gestor/resources/tables_config.json
  - cli/src/Commands/ResourcesSyncCommand.php
  - cli/src/Commands/CssRebuildCommand.php
  - gestor/controladores/agents/arquitetura/atualizacao-versoes-assets.php
  - gestor/bibliotecas/gestor.php
verified_at: 554efe72
---

# Sistema de recursos

No Conn2Flow, um **recurso** é qualquer registro do banco de dados que nasce a partir de arquivos versionados no Git — layouts, páginas, componentes, templates, variáveis de texto, prompts de IA, tarefas agendadas ou menus.

Esse modelo resolve um problema clássico de projetos web: você edita HTML, CSS e metadados confortavelmente no editor de código, com histórico no Git, enquanto o site em produção lê tudo do banco de dados com rapidez e ainda permite que editores façam ajustes pelo painel sem que o próximo deploy apague esse trabalho.

> [!IMPORTANT]
> Em produção, o site é servido **do banco**. Editar um arquivo em `resources/` não muda nada no ar até o pipeline rodar. Só com `DEVELOPMENT_ENV=true` o runtime lê HTML e CSS direto dos arquivos (layouts, páginas e componentes), e mesmo assim os metadados (caminho, layout, permissão) continuam vindo do banco.

## O caminho de um recurso até o ar

O trajeto entre o arquivo que você edita e a página pronta no navegador passa por três etapas encadeadas:

```
# 1. Autoria no repositório (o que você edita)
resources/<idioma>/<tipo>/<id>/<id>.html (+ .css, .precompiled.css, .md)
resources/<idioma>/<tipo>.json            # metadados: nome, caminho, layout, versão, checksum
        │
        │  c2f resources:sync   (atualizacao-dados-recursos.php)
        ▼
# 2. Dados compilados (prontos para sincronização)
gestor/db/data/<Tabela>Data.json   +   gestor/db/data/schema-metadata.json
        │
        │  atualizador (atualizacoes-banco-de-dados.php), executado no deploy
        ▼
# 3. Banco de dados em produção
tabelas paginas, layouts, componentes, templates, variaveis, …
        │
        │  c2f css:rebuild
        ▼
# 4. CSS derivado sempre sincronizado com o HTML real do banco
css_precompiled regenerado a partir do HTML do banco, com assinatura de procedência
```

Para rodar o pipeline completo do sistema, use `c2f manager:update-all`. Para um projeto, use `c2f project:update-all <id>`. Ambos terminam executando `css:rebuild`.

## Onde cada recurso vive

Os recursos ficam distribuídos conforme o escopo (global, de um módulo ou de uma tabela declarativa):

| Origem | Pasta | Tipos suportados |
| --- | --- | --- |
| Globais do core ou do projeto | `gestor/resources/<idioma>/` com os arquivos listados em `resources.map.php` | `layouts`, `pages`, `components`, `templates`, `variables` |
| Módulos | `gestor/modulos/<id>/resources/<idioma>/`, declarados no bloco `resources.<idioma>` do `<id>.json` | os mesmos acima, além de `ai_prompts`, `ai_prompts_targets`, `ai_modes`, `widgets` (somente registro, sem arquivos) e `forms` |
| Tarefas agendadas | chave `cron` na **raiz** do `<id>.json` do módulo | uma por `id`, sem idioma (biblioteca `cron.php`) |
| Tabelas declarativas | `tables_config.json` (core), `project_tables_config.json` (projeto) ou bloco `tabela` do módulo, com `sync_resources: true` | qualquer tabela: `menus`, `publisher_pages`, `pages_index`… |

Os idiomas disponíveis vêm de `resources.map.php` (`pt-br` e `en` no core). Um recurso criado em apenas um idioma simplesmente não existe no outro.

### Anatomia de um recurso na prática

Uma página combina um arquivo de conteúdo (HTML/CSS) com uma entrada de metadados no JSON do tipo correspondente:

```
gestor/resources/pt-br/pages.json
gestor/resources/pt-br/pages/404-pagina-nao-encontrada/404-pagina-nao-encontrada.html
```

O trecho abaixo mostra como essa página é declarada dentro de `pages.json` — definindo rota, layout, permissão pública e controle automático de versão:

```json
{
    "name": "404 - Página Não Encontrada",
    "id": "404-pagina-nao-encontrada",
    "layout": "layout-pagina-sem-permissao",
    "path": "404/",
    "type": "page",
    "without_permission": true,
    "version": "1.4",
    "checksum": { "html": "ee70…", "css": "", "combined": "ee70…" }
}
```

Os metadados usam chaves em inglês que o compilador traduz automaticamente para as colunas do banco:

- `name` → `nome`
- `layout` → `layout_id`
- `path` → `caminho`
- `type` → `tipo` (`page` → `pagina`, `system` → `sistema`)
- `module` → `modulo`
- `option` → `opcao`
- `root` → `raiz`
- `without_permission` → `sem_permissao`

As formas em português também são aceitas. Se uma página não declarar `path`, ela recebe `<id>/` automaticamente.

## Versão e checksum

Você não precisa controlar versões na mão — o compilador faz isso para garantir que só o que mudou seja regravado:

- **Não edite `version` nem `checksum` manualmente.** Na etapa 2 do `resources:sync`, o compilador recalcula o checksum de cada recurso e, se houve mudança, incrementa `version` e **reescreve o JSON de origem**. Por isso é normal ver `pages.json`, `layouts.json` e `<modulo>.json` modificados no `git status` após rodar `resources:sync` — esses arquivos devem ser commitados juntos.
- **Formato do checksum:** usa **MD5** (`html`, `css`, `css_precompiled` e `combined`; prompts usam o MD5 do `.md`). O objetivo não é segurança criptográfica, apenas detecção de alteração.
- **Formato da versão:** segue o padrão `X.Y`, incrementando apenas `Y` (`1.27` → `1.28`). Valores fora desse padrão (como `2.0.1` ou `v2`) são **reiniciados para `1.0`**.
- **Duas versões no `*Data.json`:** `file_version` guarda a versão do arquivo de origem, enquanto `versao` é um inteiro que sobe sempre que o checksum difere do `*Data.json` anterior.

## Unicidade e órfãos

Para evitar colisões silenciosas no banco, o compilador verifica regras de unicidade por tipo. Registros duplicados são rejeitados e gravados em `gestor/db/orphans/<Tipo>Data.json`, ficando de fora do deploy:

| Tipo | Regra de unicidade |
| --- | --- |
| Layouts, componentes | idioma + módulo + id |
| Páginas | idioma + módulo + id **e** idioma + caminho (sem barras, minúsculo), mesmo entre módulos diferentes |
| Templates | idioma + `target` + id |
| Variáveis | idioma + módulo + id + grupo (sem grupo, apenas uma) |
| Prompts, modos, alvos de IA, widgets | idioma + id |
| Tarefas de cron | id (também são rejeitadas se não tiverem callback ou tiverem frequência inválida) |

> [!WARNING]
> Um recurso órfão some do deploy **sem erro**: o `resources:sync` termina com sucesso. Depois de adicionar recursos, confira sempre o relatório final ou a pasta `gestor/db/orphans/`. Dois módulos declarando uma página no mesmo caminho é o caso mais comum.

## O atualizador: o que muda e o que é protegido no deploy

Ao implantar, o atualizador compara cada `*Data.json` com a tabela correspondente e só processa as tabelas cujo arquivo mudou desde a última execução. As regras por tabela vêm de `schema-metadata.json` (gerado a partir de `tables_config.json`, do bloco `tabela` dos módulos e de `project_tables_config.json`):

- **`strategy`:** define como localizar o registro — `natural_key` (casa pelas colunas de `natural_key_columns`, como `language, modulo, id`) ou `pk`.
- **`insert_only`:** apenas insere registros novos, nunca atualiza os existentes (usado em `usuarios`). Vale nas duas estratégias e impede que a semente sobrescreva login, e-mail ou senha do administrador de uma instalação.
- **`preserve_on_user_modified`:** lista os campos protegidos quando o registro tem `user_modified=1` (foi editado pelo painel). Em `paginas`, os campos protegidos são: `nome, layout_id, caminho, framework_css, sem_permissao, html, css, css_compiled`.
- **`deletar` e `forcar_atualizacao`:** listas explícitas de registros a remover ou sobrescrever ignorando as proteções (e voltando `user_modified` para `0`).

### Preservação com espelho de atualização

Quando o deploy traz uma versão nova de um campo protegido que o usuário editou no painel, a atualização do sistema **não se perde**: o valor novo é gravado em colunas espelho (`html_updated`, `css_updated`; em variáveis, `value_updated`) e o registro recebe `system_updated=1`. Atualmente nenhuma tela do painel lê essas colunas — a versão do sistema fica guardada para aplicação manual ou via `forcar_atualizacao`.

### Regras para projetos e integridade de escrita

- **Sementes de sistema num projeto:** as tabelas semeadas pelo `tables_config.json` do core (módulos, grupos, operações, perfis, permissões, usuários e categorias) são lidas, na compilação de um projeto, das sementes **do próprio projeto**. Se o projeto não tiver semente para uma tabela, ela é pulada (`DYNAMIC_SKIP_PROJETO_SEM_SEMENTE` no log): os dados do core chegam ao banco pela sincronização do core, e não pelo `db/data` do projeto.
- **Falha de escrita interrompe o processo:** se o compilador não consegue gravar um `*Data.json` (por exemplo, arquivo bloqueado), ele tenta novamente e, se a falha persistir, encerra com erro. Continuar deixaria o banco desatualizado enquanto a versão e o checksum já teriam avançado nos arquivos de origem.
- **Isolamento de projetos (`--project=<id>`):** registros tocados no deploy de um projeto recebem `project=<id>`. Uma atualização posterior do **core** não sobrescreve registros de projeto (exceto campos não protegidos de registros editados pelo usuário) e nunca substitui o `css_precompiled` deles.

### Opções diretas do atualizador

Ao executar `php gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php`, estão disponíveis as flags: `--dry-run`, `--log-diff`, `--debug`, `--force-all`, `--tables=paginas,variaveis`, `--skip-migrate`, `--backup`, `--reverse` (exporta o banco de volta para `*Data.json`), `--orphans-mode=ignore|export|log`, `--hooks-only`, `--project=<id>` e `--env-dir=<dominio>`.

## CSS: autoria e derivados

Cada layout, página, componente e template mantém quatro colunas de CSS no banco, separando o que você escreveu do que foi gerado automaticamente:

| Coluna | Papel | Quem escreve |
| --- | --- | --- |
| `css` | Autoria: o CSS escrito à mão (`<id>.css`) | você |
| `css_precompiled` | Derivado: o Tailwind compilado para aquele HTML (`<id>.precompiled.css`) | `resources:sync` (a partir dos arquivos) e `css:rebuild` (a partir do banco) |
| `css_compiled` | Derivado: o delta gerado pelo editor online | o editor visual |
| `css_source_hash` | Assinatura de procedência: registra de qual HTML, CSS, layout e versão do Tailwind o derivado saiu | quem gera o derivado |

No HTML final enviado ao navegador, cada camada entra em sua própria tag `<style>` marcada (`data-c2f-css-role="authored"`, `data-tailwind-role="page-precompiled"`, `data-c2f-css-role="compiled"`), deduplicada por hash.

Sempre que o deploy altera a autoria ou o derivado, o atualizador zera `css_source_hash`: o CSS anterior continua sendo servido sem quebrar a página, mas o recurso fica marcado como **desatualizado** para que o `c2f css:rebuild` o recompile contra o HTML que realmente está no banco. Isso evita o estado híbrido de "HTML novo com CSS antigo". Consulte `c2f css:rebuild --help` para ver as opções `--project`, `--tipo`, `--id`, `--todos` e `--dry-run`.

## Tabelas declarativas (`sync_resources`)

Você não precisa escrever um compilador novo para versionar registros de uma tabela própria. Basta declará-la no `project_tables_config.json` do projeto (ou no bloco `tabela.config` de um módulo).

O exemplo abaixo transforma a tabela `menus` em um recurso sincronizável, mapeando arquivos `.html` e `.css` por registro e serializando `fields_schema` como JSON:

```json
{
  "tabelas": {
    "menus": {
      "nome": "menus",
      "id": "id",
      "id_numerico": "id_menus",
      "config": {
        "scope": "global",
        "strategy": "natural_key",
        "natural_key_columns": ["language", "id"],
        "sync_resources": true,
        "metadata_file": "menus.json",
        "field_types": { "html": "file:html", "css": "file:css", "fields_schema": "json" }
      }
    }
  }
}
```

Como cada opção funciona na prática:
- **`scope`**: use `global` (arquivos em `gestor/resources/`) ou `module` (arquivos em `gestor/modulos/<modulo>/resources/`, informando `"modulo": "<id>"`; a coluna `modulo`/`module` é preenchida automaticamente).
- **`metadata_file`**: nome do JSON com a lista de registros dentro de `<base>/<idioma>/<resources_dir ou tabela>/`. Se omitido, os registros ficam inline em `resources.<idioma>.<tabela>`.
- **`field_types`**: `json` serializa o valor como JSON; `file:<ext>` lê e injeta o conteúdo de `<id>/<id>.<ext>`.
- **`id`**: coluna que identifica o registro (pode ser outro nome, como `page_id`).
- Os registros recebem `language` e `status='A'` automaticamente quando ausentes, e o compilador gera `<Tabela>Data.json` (no exemplo, `MenusData.json`).

Quando há um `project_tables_config.json`, o compilador também grava `project-schema-metadata.json` na raiz do Gestor do projeto. Esse arquivo vai no deploy para que o servidor (que não possui a pasta `resources/`) saiba quais tabelas pertencem ao projeto ao responder `_api/project/recover` (o *pull* do banco).

**Data hooks:** se você precisar pós-processar os dados gerados no fim da compilação, basta criar um `data-hooks.php` em `gestor/resources/`, em `gestor/db/` ou na pasta de um módulo — o compilador o inclui automaticamente.

## Detalhes e armadilhas

- **`--force` no CLI:** `c2f resources:sync --force` aparece na ajuda, mas **não é repassado** ao compilador e não tem efeito. Para usar opções diretas do script (como `--no-origin-update`), execute `php gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php` diretamente.
- **Publicação de assets:** ao terminar de compilar, `resources:sync` publica os assets em `public_html/dist/` (`assets:publish --opcional`); se `PUBLIC_PATH` não estiver definido, apenas emite um aviso.
- **Cache busting automático de arquivos estáticos:** JavaScript, CSS e imagens servidos por URL (fora de `resources/`) ganham token de cache automático. O `resources:sync` calcula o SHA-256 dos arquivos de cada módulo, grava `asset_version` no `<modulo>.json` e faz o mesmo para `gestor/assets/` em `assets/asset-versions.json`. Não é preciso incrementar a versão do módulo na mão — basta commitar os arquivos atualizados.
- **Limites do modo de desenvolvimento:** com `DEVELOPMENT_ENV=true`, o runtime lê do disco layouts, páginas e componentes, mas **não** templates, variáveis nem tabelas declarativas.

## Veja também

- [Ciclo de uma requisição](request-lifecycle.md): onde o HTML do banco vira página.
- [Biblioteca gestor.php](../reference/libraries/gestor.md): `gestor_componente()`, `gestor_layout()`, `gestor_pagina_recursos_incluir()`.
- Skills `c2f-resources-system`, `c2f-project-pipeline-and-tasks` e `c2f-html-css-pages-and-components`.
