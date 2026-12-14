---
title: "Variáveis globais e configuração"
description: "Entenda como o Conn2Flow organiza configurações, estado da requisição e acesso ao banco em $_GESTOR, $_CONFIG, $_BANCO e $_INDEX, além da camada controlada GestorState."
section: concepts
order: 20
sources:
  - gestor/config.php
  - gestor/gestor.php
  - gestor/autenticacoes.exemplo/dominio/.env
verified_at: ad58064f
---

# Variáveis globais e configuração

Quando uma página do Conn2Flow é carregada, o sistema precisa compartilhar informações entre várias etapas: onde estão os arquivos, qual domínio está respondendo, quem é o usuário logado, qual idioma está ativo e quais scripts precisam ir para o HTML final.

Como o Gestor tem base procedural, esse estado compartilhado vive em **quatro arrays globais** principais. Cada um tem um papel bem definido — saber quem escreve e quem lê evita efeitos colaterais difíceis de rastrear.

| Global | O que guarda | Quem escreve |
|---|---|---|
| `$_INDEX` | Apenas `sistemas-dir`: o caminho da pasta do Gestor | `index.php` público |
| `$_GESTOR` | Estado da instalação **e** da requisição atual: caminhos, idioma, página, módulo, usuário e filas de CSS/JS | `config.php`, roteador, bibliotecas e módulos |
| `$_CONFIG` | Configurações lidas do `.env` (sessão, cookies, segurança, e-mail, captcha e integrações) | `config.php` (somente leitura depois do boot) |
| `$_BANCO` | Credenciais e conexão ativa do banco de dados | `config.php` e [banco.php](../reference/libraries/banco.md) |

Além desses quatro, você pode encontrar mais dois arrays em contextos específicos: `$_CRON` (definido por `cron.php` antes do `config.php`, com `SERVER_NAME` e `ROOT_PATH` do domínio agendado) e `$_ENV` (com as chaves cruas carregadas do `.env`).

Dentro de funções PHP que ainda acessam os arrays diretamente, lembre-se de declarar o escopo global antes de usar:

```php
// Dentro de uma função, declare apenas as globais que realmente vai usar
function meu_modulo_exemplo() {
    global $_GESTOR, $_CONFIG;

    $idioma = $_GESTOR['linguagem-codigo'];
    $nomeSite = $_CONFIG['site-name'];
}
```

> [!TIP]
> Em código novo, dê preferência às funções de acesso controlado (`gestor_get()`, `gestor_set()`, `gestor_has()` e `gestor_contexto()`), descritas no fim desta página.

## Como o sistema encontra o `.env` certo

Uma única instalação do Conn2Flow pode atender múltiplos domínios. Por isso, o arquivo `.env` não fica solto na raiz: ele vive separado por domínio dentro da pasta `autenticacoes/`.

Na inicialização, o `config.php` segue esta ordem:

1. Define `ROOT_PATH` como a pasta do Gestor: `$_INDEX['sistemas-dir']` na web, a própria pasta do `config.php` no CLI ou `$_CRON['ROOT_PATH']` em tarefas agendadas.
2. Procura `autenticacoes/<SERVER_NAME>/.env` e carrega as variáveis com o Dotenv. No CLI, se `SERVER_NAME` não estiver definido, assume `localhost`.
3. Se esse arquivo não existir, percorre **cada pasta de `autenticacoes/` em ordem alfabética** e carrega **a primeira que tiver um `.env`**.
4. Se nenhum `.env` for encontrado, devolve **HTTP 503** com JSON `Configuration file (.env) not found`. Se as dependências do Composer (Dotenv) não estiverem instaladas, devolve **HTTP 500**.

> [!WARNING]
> O passo 3 faz uma requisição com um cabeçalho `Host` desconhecido usar a configuração de outro domínio da mesma instalação. Em servidores com vários domínios em `autenticacoes/`, configure o servidor web para aceitar apenas os hosts conhecidos.

### Isolamento de cookies por domínio

Para evitar que dois projetos no mesmo domínio-pai compartilhem sessão por acidente, os nomes de cookie recebem automaticamente um **sufixo por domínio**: `_` seguido dos 8 primeiros caracteres em maiúsculas do MD5 do nome da pasta do domínio (por exemplo, `_C2FCID_05B11065`).

Por causa disso, qualquer script de CLI que gere ou manipule cookies para um site específico precisa rodar com o `SERVER_NAME` daquele site definido no ambiente.

## `$_BANCO`: credenciais e conexão

As credenciais do banco vêm direto do `.env` e são mapeadas no `config.php`:

| Chave em `$_BANCO` | Variável no `.env` | Padrão |
|---|---|---|
| `tipo` | `DB_CONNECTION` | `mysqli` |
| `host` | `DB_HOST` | `localhost` |
| `nome`, `usuario`, `senha` | `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | vazio |

A conexão em si (`$_BANCO['conexao']`) não é aberta no boot — ela é iniciada sob demanda por [banco.php](../reference/libraries/banco.md) na primeira consulta.

## `$_CONFIG`: mapa do `.env`

O `config.php` lê as chaves do `.env`, aplica valores padrão quando necessário e expõe tudo em `$_CONFIG`. Depois do boot, trate esse array como somente leitura.

| Chave em `$_CONFIG` | Variável no `.env` | Padrão |
|---|---|---|
| `session-authname` / `session-lifetime` | `SESSION_AUTHNAME` / `SESSION_LIFETIME` | `_C2FSID` / 10800 s |
| `session-garbagetime` | `SESSION_GARBAGETIME` | 86400 s (vida dos tokens de sessão) |
| `cookie-authname`, `cookie-authprofile`, `cookie-verify`, `cookie-language` | `COOKIE_AUTHNAME`, `COOKIE_AUTHPROFILE`, `COOKIE_VERIFY`, `LANGUAGE_COOKIE` | `_C2FCID`, `_C2FCP`, `_C2FCVID`, `_C2FCL` |
| `cookie-lifetime` / `cookie-renewtime` | `COOKIE_LIFETIME` / `COOKIE_RENEWTIME` | 1296000 s (15 dias) / 86400 s |
| `openssl-password` | `OPENSSL_PASSWORD` | senha da chave privada RSA |
| `usuario-hash-password` / `usuario-hash-algo` | `USUARIO_HASH_PASSWORD` / `USUARIO_HASH_ALGO` | HMAC dos tokens / `sha512` |
| `captcha-provider` | `CAPTCHA_PROVIDER` | `none`, ou `google-recaptcha` se `USUARIO_RECAPTCHA_ACTIVE=true` |
| `turnstile-*` | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, `TURNSTILE_MODE` | `managed` |
| `usuario-recaptcha-*`, `usuario-recaptcha-v2-*` | `USUARIO_RECAPTCHA_*`, `USUARIO_RECAPTCHA_V2_*` | — |
| `usuario-maximo-senhas-invalidas`, `usuario-autorizacao-lifetime`, `token-lifetime`, `autenticacao-token-lifetime` | `USUARIO_MAXIMO_SENHAS_INVALIDAS`, `USUARIO_AUTORIZACAO_LIFETIME`, `TOKEN_LIFETIME`, `AUTENTICACAO_TOKEN_LIFETIME` | 3, 300, 3600, 15552000 |
| `site-name`, `site-description`, `site-keywords`, `site-og-image` | `SITE_NAME`, `SITE_DESCRIPTION`, `SITE_KEYWORDS`, `SITE_OG_IMAGE` | `Conn2Flow`, vazio… |
| `crawler-tokens-extra-ativo` / `crawler-tokens-extra` | `CRAWLER_TOKENS_EXTRA_ATIVO` / `CRAWLER_TOKENS_EXTRA` | `false` / vazio |
| `site-restricted-access` / `site-restricted-profiles` | `SITE_RESTRICTED_ACCESS` / `SITE_RESTRICTED_PROFILES` | `false` / vazio |
| `security.csp`, `security.csp-report-only`, `security.x-frame-options` | `SECURITY_CSP`, `SECURITY_CSP_REPORT_ONLY`, `SECURITY_X_FRAME_OPTIONS` | vazio, `false`, `SAMEORIGIN` |
| `api.cors-origins`, `api.rate-limit-max`, `api.rate-limit-window` | `API_CORS_ORIGINS`, `API_RATE_LIMIT_MAX`, `API_RATE_LIMIT_WINDOW` | vazio, 100, 3600 s |
| `api.mcp-rate-limit-max`, `api.mcp-rate-limit-window` | `API_MCP_RATE_LIMIT_MAX`, `API_MCP_RATE_LIMIT_WINDOW` | 600, 600 s (só `/_api/mcp/`) |
| `acessos-*` | `ACESSOS_*` | limites de login e cadastro por IP |
| `formularios-*` | `FORMULARIOS_*` | limites e limpeza de formulários |
| `email.ativo`, `email.server.*`, `email.sender.*` | `EMAIL_ACTIVE`, `EMAIL_HOST`, `EMAIL_USER`, `EMAIL_PASS`, `EMAIL_SECURE`, `EMAIL_PORT`, `EMAIL_FROM(_NAME)`, `EMAIL_REPLY_TO(_NAME)` | desligado, porta 587 |
| `language.widget-active` / `language.auto-detect` | `LANGUAGE_WIDGET_ACTIVE` / `LANGUAGE_AUTO_DETECT` | `false` |
| `paypal.*`, `oauth2.*`, `modulo-distribuido.*` | `PAYPAL_*`, `OAUTH2_*`, `MODULO_DISTRIBUIDO_*` | — |

> [!NOTE]
> Os padrões internos do `config.php` nem sempre coincidem com o `.env` de exemplo. `ACESSOS_TEMPO_BLOQUEIO_IP`, por exemplo, assume `86400` se estiver ausente, enquanto o arquivo de exemplo traz `900`. Na dúvida, o valor efetivo é sempre o do `.env` do domínio.

Para ler configurações no código, prefira `$_CONFIG`. Quando uma chave também pode ser consultada fora do bootstrap web (como em scripts auxiliares ou CLI), os módulos do core seguem a cascata `$_CONFIG` → `$_ENV` → `getenv()`: se você ler de apenas uma fonte, a chave pode ficar silenciosamente vazia nos contextos em que aquela fonte não foi preenchida.

## `$_GESTOR`: estado da instalação e da requisição

O array `$_GESTOR` cumpre dois papéis complementares: guarda dados fixos da instalação (preenchidos no boot) e concentra o estado vivo da requisição atual (preenchido pelo roteador e pelos módulos).

### Estado da instalação (definido em `config.php`)

| Chave | Conteúdo |
|---|---|
| `versao`, `id` | Versão do Gestor (`2.10.13`) e prefixo `conn2flow-` |
| `ROOT_PATH`, `AUTH_PATH`, `AUTH_PATH_SERVER` | Pasta do Gestor, pasta `autenticacoes/` e pasta do domínio efetivamente carregada |
| `bibliotecas-path`, `modulos-path`, `controladores-path`, `assets-path`, `contents-path`, `logs-path`, `plugins-path` | Pastas internas do sistema |
| `openssl-path` | Pasta das chaves RSA dentro da pasta do domínio (`OPENSSL_KEYS_SUBDIR`, padrão `chaves/gestor/`) |
| `url-raiz`, `url-raiz-sem-lang` | `URL_RAIZ` (`/` ou `/subpasta/`). A primeira recebe o prefixo de idioma quando ele vem na URL |
| `url-full`, `url-full-http`, `url-full-http-sem-lang` | `//dominio/raiz/` e `https://dominio/raiz/` (esta última sempre com `https`) |
| `linguagem-padrao`, `linguagem-codigo`, `languages` | `LANGUAGE_DEFAULT` (padrão `pt-br`), idioma ativo da requisição e lista `LANGUAGES` separada por vírgula. Sem `LANGUAGES` no `.env`, o PHP emite um *warning* (`$_ENV['LANGUAGES']` é lido sem `??`) |
| `development-env` | `DEVELOPMENT_ENV`: lê recursos do disco, relaxa cookie `Secure` em HTTP e desliga a higienização |
| `variavel-global` | Marcadores `@[[`/`]]@` (banco) e `[[`/`]]` (edição) |
| `bibliotecas-dados`, `bibliotecas` | Registro de bibliotecas disponíveis e lista das sempre carregadas ([veja](../reference/libraries/index.md)) |
| `asset-versions`, `asset-version`, `project-asset-version` | Tokens de cache lidos de `assets/asset-versions.json` e `contents/asset-version.json` |
| `public-path`, `dist-path`, `dist-url`, `dist-manifest`, `dist-ativo` | Assets publicados em `public_html/dist/`, com `PUBLIC_PATH` e `ASSETS_DIST` |
| `pagina#contato-url` | `contato/` |

Um projeto pode adicionar ou sobrescrever chaves dessa etapa criando `config-project.php` na raiz do Gestor, que é incluído ao final do `config.php`. É ali que costumam viver:

- `project-css` e `project-javascript` (incluindo as variantes `*-layouts-include` e `*-layouts-remove`);
- `project-page-tailwind-bundles`;
- `project-version`.

### Estado da requisição (preenchido em tempo de execução)

| Grupo | Chaves principais |
|---|---|
| Rota | `caminho` (segmentos), `caminho-total`, `caminho-extensao`, `language-in-url`, `page-languages`, `arquivo-estatico` |
| Controle | `ajax`, `ajax-opcao`, `ajaxPagina`, `ajaxWidgets`, `opcao`, `paginaIframe`, `hotfix` |
| Página | `pagina` (HTML em montagem), `pagina#titulo`, `pagina#titulo-extra`, `pagina#id`, `pagina#framework_css`, `pagina#og`, `pagina-alerta`, `pagina-marcadores-finais` |
| Layout | `layout` (definido pelo módulo), `layout#id`, `layout#framework_css` |
| Módulo | `modulo` (da página), `modulo-id` (do controlador), `modulo#<id>` (JSON do módulo), `modulo-registro-id`, `interface`, `interface-opcao`, `adicionar-banco`, `atualizar-banco` |
| Usuário | `usuario-id`, `usuario-token-id`, `usuario` (cache de `gestor_usuario()`), `session-id` |
| Saída | `css`, `css-precompiled`, `css-compiled`, `css-fim`, `javascript`, `javascript-fim`, `html-extra-head`, `javascript-vars` (vira o objeto JS `gestor`), `componentes`, `recursos-incluidos-hashes` |
| Resposta AJAX | `ajax-json` (o módulo preenche e o roteador serializa como JSON) |
| Caches | `variaveis[<modulo>]`, `paginas-variaveis`, `schema-tabelas`, `schema-campos`, `bibliotecas-inseridas`, `dashboard-toolbar-ativo`, `permissao-token-resultado`, `requisicao-crawler` |

## Acesso controlado: `gestor_get()`, `gestor_set()`, `gestor_has()` e `gestor_contexto()`

Manipular um array global diretamente facilita acidentes — como sobrescrever a URL raiz no meio de uma requisição ou ler uma chave inexistente sem fallback. Como preparação para uma futura refatoração orientada a objetos do core, novos desenvolvimentos devem priorizar as funções da camada `GestorState`:

- `gestor_get(string $chave, mixed $padrao = null): mixed`: lê um valor com fallback e suporta notação pontuada (ex.: `gestor_get('banco.conexao.host', 'localhost')`).
- `gestor_set(string $chave, mixed $valor): bool`: escreve com validação e protege chaves críticas do Core contra mutação acidental.
- `gestor_has(string $chave): bool`: verifica de forma determinística se a chave existe (também com notação pontuada).
- `gestor_contexto(string $escopo): array`: extrai uma fatia delimitada do estado (`modulo`, `usuario`, `sistema`, etc.).

Veja como o uso dessas funções deixa o código mais limpo e dispensa declarar `global $_GESTOR;` a cada função:

```php
// Leitura segura com valor padrão caso a chave não exista
$host = gestor_get('banco.conexao.host', 'localhost');

// Verificação explícita antes de usar o valor
if (gestor_has('modulo-id')) {
    $contextoModulo = gestor_contexto('modulo');
}

// Escrita segura para chaves comuns da requisição
gestor_set('pagina#titulo-extra', 'Resumo do pedido');
```

### Chaves protegidas do Core (imutáveis após o boot)

Para preservar a integridade do ambiente, `gestor_set()` bloqueia alterações nas seguintes chaves:

- `raiz-absoluta`
- `url-raiz`
- `linguagem-codigo`
- `versao-num`

Qualquer tentativa de sobrescrever uma dessas chaves registra um alerta nos logs do sistema e retorna `false`.

### 100% de retrocompatibilidade

O array `$_GESTOR` continua sendo o armazenamento subjacente. Códigos existentes que leem ou escrevem diretamente em `$_GESTOR['chave']` continuam funcionando sem necessidade de migração imediata.

## Veja também

- [Ciclo de uma requisição](request-lifecycle.md): em que momento cada chave de `$_GESTOR` é preenchida.
- [Instalação](../guides/installation.md): como o `.env` é criado e estruturado.
- Skills `c2f-global-variables` e `c2f-environment-configuration`.
