---
id: "BL-062"
title: "Módulo de Idiomas: separar suporte de ativação, CRUD no painel e idiomas como recurso de projeto"
status: "READY"
date: "2026-12-08"
author: "executor"
target_repo: "conn2flow"
---

# BL-062 — Módulo de Idiomas: suporte × ativação, CRUD no painel e recurso de projeto

- **Repositório:** `conn2flow` Core
- **Origem:** Go-Live do SnapPhoton (lumix REQ-184 / BATCH-332), 2026-12-08. Um salvamento do `/admin-environment/` tirou en/es do painel administrativo de `snapphoton.com`.
- **Prioridade:** Média. Hoje qualquer salvamento da tela pode tirar idiomas do admin de um cliente sem aviso.
- **Status:** READY: desenho fechado com o operador em 2026-12-08; executável só depois de promoção humana para `req-XXX.md` e DEC.

## Erro lógico atual

- Uma única chave do `.env`, `LANGUAGES`, carrega dois significados: idiomas **suportados** pela instalação e idiomas **ativos**.
- Em [admin-environment.php](../../gestor/modulos/admin-environment/admin-environment.php), a função `admin_environment_language_settings()` grava em `LANGUAGES` só os checkboxes marcados. "Desativar" um idioma o apaga de `LANGUAGES` e, com isso, de `$_GESTOR['languages']` (`config.php`):
  - o idioma some do seletor do menu do admin e das telas que dependem dele;
  - para voltar, alguém precisa editar o `.env` no servidor.
- Caso real: `snapphoton.com` às 20:16:50 de 2026-12-08. `LANGUAGES` passou de `pt-br,en,es` para `pt-br` e o seletor de idioma sumiu do admin. Foi restaurado à mão no `.env`.
- O site público já tem um interruptor próprio, `LANGUAGE_WIDGET_ACTIVE`. A intenção do operador era "desativado no site, mas o suporte continua no painel".

## Onde cada parte é definida hoje

| O quê | Onde |
| --- | --- |
| Idiomas ativos | `.env` `LANGUAGES` → `$_GESTOR['languages']` (`gestor/config.php:160`, `idiomas_ativos_normalizar`) |
| Idioma padrão | `.env` `LANGUAGE_DEFAULT` (`config.php:158`) |
| Visibilidade no site | `.env` `LANGUAGE_WIDGET_ACTIVE` / `LANGUAGE_AUTO_DETECT` (`config.php:344-345`) |
| Pastas e `data/*.json` de cada idioma, mais o nome | `resources.map.php` (Core: `pt-br`, `en`; projeto quando existe), lido por `atualizacao-dados-recursos.php` e por `admin_environment_language_catalog()` |
| Rótulo na tela | variável `language-label-<código>` nos `variables.json` |

- O `resources.map.php` **não define** quais idiomas a instalação usa. Ele descreve a estrutura de recursos por idioma, e o `admin-environment` o usa só como catálogo do que pode ser marcado.
- **Não existe registro explícito de "idiomas suportados".** O suporte é implícito: pastas do mapa somadas a `LANGUAGES`. É essa ausência que faz "desativar" virar "remover".
- O SnapPhoton ganhou `es` editando a cópia de `gestor/resources/resources.map.php` no próprio projeto (lumix `3639fa8`, REQ-147) e criando `language-label-es`. Incluir idioma exige mexer em arquivo PHP; não há fluxo pelo painel nem tipo de recurso.

## Proposta do operador, a detalhar em REQ e DEC

1. **Separar suporte de ativação.**
   - Nova chave ou registro de **idiomas suportados**: o idioma existe na instalação, o painel e os recursos o carregam.
   - `LANGUAGES` fica como **idiomas ativos** e `LANGUAGE_WIDGET_ACTIVE` como visibilidade no site.
   - Desativar nunca apaga o suporte.
2. **Tela de configuração**, mantida no `admin-environment`: incluir idioma (a partir dos suportados), definir o padrão (já existe) e ativar/desativar (já existe), sem que o idioma suma.
3. **Módulo de Idiomas no Core** com tabela própria e CRUD completo (scaffold CRUD V2): código, nome, ordem, status, padrão. O `admin-environment` continua com as ativações, porque afetam o sistema todo.
4. **Idiomas como recurso de projeto.** Novo tipo de recurso (ou semente em `project_tables_config.json` com `sync_resources`), para que o projeto entregue seus idiomas pelo pipeline e o painel não seja o único caminho.
5. **Fonte única do idioma.** A tabela ou o recurso passa a ser o registro de suporte (código, nome, rótulo). O `resources.map.php` fica só com a estrutura de pastas e `data/*.json`, ou passa a gerar essa estrutura por convenção, e deixa de servir de catálogo. As chaves do `.env` viram fallback ou saem, depois de garantir que pipeline, `atualizacao-dados-recursos.php` e instalações antigas leem a nova fonte.
   - Pontos a decidir na DEC: migração de instalações existentes (ler `LANGUAGES`, `LANGUAGE_DEFAULT` e o mapa atuais e semear a tabela); compatibilidade com projetos que já têm a cópia do mapa (lumix); onde ficam os rótulos (`language-label-*` ou a própria tabela).

## Desenho do recurso de idiomas (operador, 2026-12-08)

O idioma passa a ser um **recurso do sistema**, e não um conjunto de variáveis soltas. É o primeiro de uma família de recursos globais do Core.

1. **Raiz: `resources/languages.json`.** Lista única dos idiomas suportados pela instalação: código, ordem, status e o que mais for global (por exemplo, sentido de escrita). Core e projeto têm cada um o seu, com a mesma precedência dos demais recursos (o projeto acrescenta ou sobrepõe).

   ```json
   { "languages": [
       { "code": "pt-br", "order": 1, "status": "A" },
       { "code": "en", "order": 2, "status": "A" },
       { "code": "es", "order": 3, "status": "A" }
   ] }
   ```

2. **Por pasta: `resources/<idioma>/languages.json`.** Os rótulos de todos os idiomas suportados, traduzidos para o idioma da pasta. Exemplo: em `pt-br/` o `es` se chama "Espanhol"; em `es/`, "Español".

   ```json
   { "labels": { "pt-br": "Português (Brasil)", "en": "Inglês", "es": "Espanhol" } }
   ```

3. **Substitui as variáveis `language-label-<código>`** que hoje vivem em `resources/<idioma>/variables.json` (Core: `pt-br`/`en`; lumix: `pt-br`/`en`/`es`) e o `name` do bloco `languages` de `resources.map.php`. A migração precisa ler as duas fontes atuais.
4. **Compilação e banco.** O pipeline compila o recurso como os outros tipos (`*Data.json` e sincronização) e alimenta a tabela do Módulo de Idiomas (item 3 da proposta). O painel edita a tabela; o recurso do projeto continua sendo a semente versionada.
5. **Precedência Core × projeto.** O projeto entrega seu próprio `gestor/resources/languages.json` e os `gestor/resources/<idioma>/languages.json` (à mão ou gerados) e **substitui** os do Core, como na estrutura atual de recursos. Isso não é risco: os arquivos são só **sementes**. A fonte final dos idiomas é o **banco** (tabela do Módulo de Idiomas), alimentado pelo pipeline e editado pelo painel. Sobrescrever a semente não perde nada que já esteja no banco, porque as proteções de sincronização (`user_modified`, DEC-136) continuam valendo.
6. **Relação com `.env`.** `LANGUAGES`, `LANGUAGE_DEFAULT` e `LANGUAGE_WIDGET_ACTIVE` passam a falar só de ativação e visibilidade sobre a lista de `languages.json`, sem nunca removê-la.

## Caso de origem: estado atual do SnapPhoton

- Em 2026-12-08 a produção ficou com `LANGUAGES=pt-br`, por decisão do operador: as telas en/es do Miguel ainda não estão prontas. Quando estiverem, o operador volta `pt-br,en,es` à mão no `.env`.
- Até este item ser feito, desmarcar um idioma no `/admin-environment/` continua tirando-o do painel.

## Critérios mínimos sugeridos

- Desativar um idioma no painel não o tira do admin nem dos recursos. Reativar não exige SSH.
- Incluir um idioma novo pelo painel ou pelo recurso do projeto, sem editar PHP.
- Instalações existentes migram sem perder `pt-br,en,es` (caso SnapPhoton) nem o padrão.
- Testes PHPUnit cobrindo o salvamento do `admin-environment` com idioma desmarcado.
- `resources/languages.json` e `resources/<idioma>/languages.json` compilam e sincronizam pelo pipeline. Cada pasta de idioma tem os rótulos de todos os suportados, e a falta de um rótulo é apontada na compilação.
- Nenhum `language-label-*` restante em `variables.json` depois da migração (ou mantido só como fallback documentado).
