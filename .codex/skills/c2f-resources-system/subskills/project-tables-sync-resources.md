# Sincronizar tabelas de projeto com o Sistema de Recursos

## Nova tabela do Core ou de módulo

Crie o schema via migração e registre o bloco abaixo em `tables_config.json` sob `tabelas.minha_tabela` ou como `tabela` no manifesto do módulo. Use os nomes reais das colunas e os campos suportados pelo schema. O exemplo declara `resources_dir`, então o arquivo de metadados fica em `resources/<lang>/minha_tabela/minha_tabela.json` sob a raiz de recursos do dono.

```json
{
  "nome": "minha_tabela",
  "id": "id",
  "id_numerico": "id_minha_tabela",
  "config": {
    "strategy": "natural_key",
    "natural_key_columns": [
      "language",
      "id"
    ],
    "sync_resources": true,
    "resources_dir": "minha_tabela",
    "metadata_file": "minha_tabela.json",
    "field_types": {
      "html": "file:html",
      "css": "file:css",
      "conteudo": "file:md",
      "config": "json"
    }
  }
}
```

`field_types` aceita `json` para serializar objetos e arrays e `file:<ext>` para ler arquivos como HTML, CSS e Markdown. Os arquivos físicos ficam em `<resources_dir>/<id>/<id>.<ext>` abaixo da pasta do idioma. A compilação gera `[PascalCase]Data.json`, por exemplo `MinhaTabelaData.json`.

## Tabelas de módulos do Core preenchidas por um projeto

1. Registre as cinco tabelas necessárias ao portal em `gestor/resources/project_tables_config.json`. Adapte à seleção do projeto e confira as migrations e os manifests dos módulos.
2. Em `gestor/resources/<lang>/`, crie cada `metadata_file` como uma lista JSON de registros. Use os IDs lógicos e o schema real de cada tabela. Em escopo global e sem `resources_dir` explícito, o JSON fica diretamente na pasta do idioma. Para `file:html`, grave o HTML em `resources/<lang>/<tabela>/<id>/<id>.html`. Use a pasta e o nome de arquivo do `page_id` em `publisher_pages`. O mesmo caminho com extensão `.css` vale para `file:css`. Use `json` para campos estruturados como `fields_schema` e `fields_values`.
3. Compile e aplique os dados pelo pipeline autorizado (`c2f project:deploy <id>`), conforme a Regra #6 de `c2f-project-pipeline-and-tasks`. O pipeline chama o compilador de recursos com `--project-path`, que seleciona `project_tables_config.json`. Inspecione os cinco `*Data.json` gerados e suas chaves por idioma.

```json
{
  "tabelas": {
    "menus": {
      "nome": "menus",
      "id": "id",
      "id_numerico": "id_menus",
      "config": {
        "strategy": "natural_key",
        "natural_key_columns": [
          "language",
          "id"
        ],
        "sync_resources": true,
        "scope": "global",
        "metadata_file": "menus.json",
        "field_types": {
          "html": "file:html",
          "css": "file:css",
          "fields_schema": "json"
        },
        "preserve_on_user_modified": [],
        "insert_only": false
      }
    },
    "publisher": {
      "nome": "publisher",
      "id": "id",
      "id_numerico": "id_publisher",
      "config": {
        "strategy": "natural_key",
        "natural_key_columns": [
          "language",
          "id"
        ],
        "sync_resources": true,
        "scope": "global",
        "metadata_file": "publisher.json",
        "field_types": {
          "fields_schema": "json"
        },
        "preserve_on_user_modified": [],
        "insert_only": false
      }
    },
    "publisher_pages": {
      "nome": "publisher_pages",
      "id": "page_id",
      "id_numerico": "id_publisher_pages",
      "config": {
        "strategy": "natural_key",
        "natural_key_columns": [
          "language",
          "page_id"
        ],
        "sync_resources": true,
        "scope": "global",
        "metadata_file": "publisher-pages.json",
        "field_types": {
          "fields_values": "json",
          "html_template": "file:html"
        },
        "preserve_on_user_modified": [],
        "insert_only": false
      }
    },
    "publisher_highlights": {
      "nome": "publisher_highlights",
      "id": "id",
      "id_numerico": "id_publisher_highlights",
      "config": {
        "strategy": "natural_key",
        "natural_key_columns": [
          "language",
          "id"
        ],
        "sync_resources": true,
        "scope": "global",
        "metadata_file": "publisher-highlights.json",
        "field_types": {
          "html": "file:html",
          "css": "file:css",
          "fields_schema": "json"
        },
        "preserve_on_user_modified": [],
        "insert_only": false
      }
    },
    "publisher_index": {
      "nome": "publisher_index",
      "id": "id",
      "id_numerico": "id_publisher_index",
      "config": {
        "strategy": "natural_key",
        "natural_key_columns": [
          "language",
          "id"
        ],
        "sync_resources": true,
        "scope": "global",
        "metadata_file": "publisher-index.json",
        "field_types": {
          "html": "file:html",
          "css": "file:css",
          "fields_schema": "json"
        },
        "preserve_on_user_modified": [],
        "insert_only": false
      }
    }
  }
}
```

## Publicações

Coloque a página em `resources/<lang>/pages.json` com `publisher_id` apontando para o `id` de um publicador já semeado no mesmo idioma. A página tem seu próprio HTML em `resources/<lang>/pages/<id>/<id>.html`. Exemplo de `conn2flow-site/gestor/resources/pt-br/pages.json` com metadados de compilação omitidos:

```json
[
  {
    "name": "Como escrever e publicar a documentação",
    "id": "docs-guides-documentation",
    "layout": "layout-conn2flow-site",
    "path": "docs/guides/documentation/",
    "type": "page",
    "framework_css": "tailwindcss",
    "without_permission": true,
    "module": "documentation",
    "publisher_id": "docs-guides",
    "version": "1.16"
  }
]
```

No `publisher-pages.json`, vincule `page_id` ao mesmo `id` de `pages.json` e mantenha `publisher_id` consistente. Use os IDs de campo declarados no publicador e inclua todos os valores requeridos. Exemplo reduzido:

```json
[
  {
    "page_id": "docs-guides-documentation",
    "publisher_id": "docs-guides",
    "fields_values": [
      {
        "id": "titulo",
        "value": "Como escrever e publicar a documentação"
      }
    ]
  }
]
```

As publicações novas semeadas via `pages.json` recebem a data do deploy. Em destaques e índices, use `rule: manual` e liste os IDs em `selected_items` na ordem editorial. Exemplo de `fields_schema`:

```json
{
  "rule": "manual",
  "selected_items": [
    "artigo-01",
    "artigo-02"
  ]
}
```

Referências locais: `conn2flow-site/gestor/resources/` (publicadores, menus, publicações e índices), `website-conn2flow/gestor/resources/` (destaques e curadoria manual) e `conn2flow/gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php` (`coletarConfigsTabelas`, `lerMetadadosDinamicos` e `processarRegistroDinamico`).
