---
id: "REQ-353-AUDIT-PARTE2-INFRA"
req: "REQ-353"
batch: "BATCH-363"
fase: "0 (somente leitura)"
auditor: "audit-sec-core-infra"
date: "2026-12-13"
raiz_auditada: "C:\\Users\\otavi\\OneDrive\\Documentos\\GIT\\conn2flow-req352"
escopo: "gestor/ e cli/ (sem vendor/, node_modules/, *.min.js, db/data/, tests/)"
dominios: ["2.4 XSS e headers", "2.5 SSRF/TLS/provedores", "2.6 uploads/traversal/ZIP/exec", "2.7 cripto/segredos/logs"]
---

# REQ-353 · Fase 0 · Parte 2 (infraestrutura): XSS, TLS/SSRF, uploads/exec, cripto/logs

Análise estática apenas. Nenhum código foi alterado. Nenhum segredo foi copiado; trechos citados são de código.

## 1. Resumo

### 1.1 Placar (severidade × zona)

| Severidade | VERDE | AMARELA | VERMELHA | Total |
|---|---:|---:|---:|---:|
| CRITICO | 0 | 0 | 0 | 0 |
| ALTO | 2 | 2 | 0 | 4 |
| MEDIO | 2 | 2 | 0 | 4 |
| BAIXO | 5 | 5 | 1 | 11 |
| **Total** | **9** | **9** | **1** | **19** |

### 1.2 Placar por domínio

| Domínio | Achados | IDs |
|---|---:|---|
| 2.4 XSS e headers | 4 | C-XSS-001, C-XSS-002, C-XSS-003, C-XSS-004 |
| 2.5 TLS / SSRF | 8 | C-TLS-001..005, C-SSRF-001..003 |
| 2.6 Uploads / ZIP / exec | 5 | C-UPL-001..004, C-EXEC-001 |
| 2.7 Cripto / logs | 2 | C-CRY-001, C-LOG-001 |

(C-SSRF-003 conta em 2.5; total 19.)

### 1.3 Conferência do baseline da REQ

| Item | REQ | Real (gestor/ + cli/) | Observação |
|---|---:|---:|---|
| `CURLOPT_SSL_VERIFYPEER/HOST` desligados | 9 | **8 pontos de chamada / 10 linhas** | 3 em `atualizacoes-sistema.php` (só PEER), 3 em `admin-plugins.php` (só PEER), 1 par em `instalacao-manifesto.php`, 1 par em `cli/src/Support/ProjectApiClient.php`. Fora do escopo, mas relevantes ao BL-081: `gestor-instalador/src/Installer.php:1430-1431` (condicional `.local`) e `:1793-1794` (incondicional); `ai-workspace/en/scripts/api/renew-token.sh:150` (`-k`) e `update-system.sh` (`--insecure` opcional). |
| Execução de processo | 31 | **32** (7 em `gestor/`, 25 em `cli/`) + 2 `popen` no PHPMailer vendorizado | Nenhuma interpolação de entrada não confiável encontrada. Tabela 2.2. |
| `md5(`/`sha1(` (+ `_file`) | 41 | **41 linhas** | 40 de cache/etag/dedup/identidade; 1 em contexto de token (CLI de dev). Tabela 2.3. |
| `move_uploaded_file` | 3 | **3** | `api.php:365`, `admin-arquivos.php:903`, `admin-plugins.php:1309`. Mais `is_uploaded_file` em `dashboard.php:3871` (`.c2fdemo` lido direto do tmp). |
| `unserialize` | — | **0** | Nenhum fora de vendor. |
| `eval`/`assert`/`create_function` | — | **0** | Nenhum. |

### 1.4 O que NÃO foi coberto (franqueza)

- **JS**: há 199 sinks (`innerHTML`, `insertAdjacentHTML`, `.html(`, `document.write`) em `gestor/assets` + módulos. Li ~45 nos módulos priorizados (dashboard, admin-arquivos, admin-comunicacao, perfil-usuario, usuarios, forms*, listagem tailwind, html-editor-interface). Não revisei `html-editor.js` (47 sinks, editor admin com bypass intencional), `configuracao.js`, `interface.js`, `interface-v2.js`, `dashboard-3d-ui.js`, `pdf-viewer.js`, `publisher*`, `pages-index*`, `menus.js` linha a linha.
- **`controles.js` / `controles.php` / `admin-topbar.*`**: não auditados a fundo (outro dono nesta rodada). `controles.js:175` aceita `opcoes.html` → `innerHTML`; seguro só se nenhum chamador passar dado de outro usuário — **não verifiquei os chamadores**.
- **Padrão sistêmico** `modelo_var_troca*(…, '#campo#', $valorDoBanco)` sem `htmlspecialchars`: confirmei 3 casos exploráveis (C-XSS-001..003); **não varri os 37 módulos** atrás de todas as ocorrências. Recomendo varredura dedicada (sugestão de guarda na seção 6).
- Não confirmei por execução que `FILTER_VALIDATE_EMAIL` aceita local-part entre aspas com `\"` e `>` (é o comportamento documentado do regex do PHP; confiança média nesse sub-vetor de C-XSS-001).
- Não confirmei se o **cadastro público** (`cadastrar-no-sistema`) vem habilitado por padrão; isso define se C-XSS-002/003 são exploráveis sem convite.
- Fora do escopo: `gestor-instalador/`, `ai-workspace/scripts`, Domínios 2.1–2.3 (outros auditores).

## 2. Tabelas completas

### 2.1 TLS desligado

| # | arquivo:linha | Contexto | Credencial no pedido? | Veredicto |
|---|---|---|---|---|
| 1 | `gestor/controladores/atualizacoes/atualizacoes-sistema.php:298` | Produção: lista releases do GitHub para decidir a tag do core | Não | **Achado C-TLS-001** (decide o que instalar) |
| 2 | `gestor/controladores/atualizacoes/atualizacoes-sistema.php:323` | Produção: baixa `gestor.zip` do core | Não | **C-TLS-001** (código executável) |
| 3 | `gestor/controladores/atualizacoes/atualizacoes-sistema.php:344` | Produção: baixa `gestor.zip.sha256` pelo MESMO canal | Não | **C-TLS-001** (o checksum não protege: mesma origem, mesmo canal sem TLS) |
| 4 | `gestor/modulos/admin-plugins/admin-plugins.php:867` | Produção (admin): releases do repo do plugin | **Sim** (`Authorization: token`, quando privado) | **C-TLS-002** |
| 5 | `gestor/modulos/admin-plugins/admin-plugins.php:1007` | Produção (admin): release por tag | **Sim** | **C-TLS-002** |
| 6 | `gestor/modulos/admin-plugins/admin-plugins.php:1212` | Produção (admin): download do ZIP do plugin (+ `FOLLOWLOCATION`) | **Sim** | **C-TLS-002** |
| 7 | `gestor/bibliotecas/instalacao-manifesto.php:915-916` | Pós-deploy: health check HTTP (código de status apenas), `FOLLOWLOCATION=false` | Não | **C-TLS-004** (BAIXO; BL-081) |
| 8 | `cli/src/Support/ProjectApiClient.php:71-72` | CLI do operador: só quando `api_resolve_ip` está configurado (Lab) | **Sim** (`Authorization: Bearer` do deploy) | **C-TLS-003** (BL-081) |

Referência positiva (TLS ligado): `atualizacoes-automatica.php:248-249`, `ia-provedores.php:335`, `mercadopago.php:208-209`, `stripe.php:216`; `AssetsFontsCommand`/`AssetsVendorCommand` recusam `--insecure` por decisão registrada (decisions-114-122).

### 2.2 Execução de comando (32)

| # | arquivo:linha | Função | Origem dos argumentos | Escape | Veredicto |
|---|---|---|---|---|---|
| 1 | `gestor/bibliotecas/atualizacoes-execucao.php:106` | `proc_open(['/bin/sh','-c',$fundo])` | argv da API filtrado por lista branca + regex (`atualizacoes_execucao_argv`, l.45-69); caminhos internos | `escapeshellarg` em tudo (l.99-102) | OK |
| 2 | `gestor/bibliotecas/demo-pacote.php:522` | `proc_open([...])` (array, sem shell) | `$tabela` de lista fixa; `$id` validado por regex no pacote | n/a (array) | OK |
| 3 | `gestor/bibliotecas/instalacao-manifesto.php:819` | `proc_open([bash,-o,pipefail,-c,$cmd])` | `$_BANCO` (config) | `escapeshellarg` (l.836-837, 851-852); senha via `MYSQL_PWD` | OK |
| 4 | `gestor/controladores/agents/arquitetura/tailwind-recursos.php:217` | `proc_open(array, bypass_shell)` | binário resolvido por candidatos locais/`which` | n/a (array) | OK |
| 5 | `gestor/controladores/atualizacoes/atualizacoes-sistema.php:1056` | `passthru($cmd)` | argv do pai (escapados l.1042); `--lock-token` só adotado se `hash_equals` com a trava real (l.915-918), senão token aleatório | sim | OK |
| 6 | `gestor/modulos/admin-cron/includes/admin-cron-dispatch.php:215` | `proc_open($linha)` | `tarefa` id, `SERVER_NAME`, plataforma | `escapeshellarg` (l.199); prefixo ssh/systemd de config | OK, ver C-EXEC-001 |
| 7 | `gestor/modulos/admin-cron/includes/admin-cron-dispatch.php:449` | `proc_open($linha)` (sondas) | literais + prefixos de config | idem | OK |
| 8 | `cli/src/Commands/AssetsFontsCommand.php:412` | `exec` | URL de fonte (manifesto), temp | `escapeshellarg` (l.407-408) | OK |
| 9 | `cli/src/Commands/AssetsMinifyCommand.php:265` | `exec` | caminhos | `escapeshellarg` | OK |
| 10 | `cli/src/Commands/AssetsMinifyCommand.php:274` | `exec` | temp | `escapeshellarg` | OK |
| 11 | `cli/src/Commands/AssetsPublishCommand.php:320` | `proc_open` | script, env path, opção `--project` | `escapeshellarg` (l.289-292) | OK |
| 12 | `cli/src/Commands/AssetsVendorCommand.php:251` | `exec` | URL/destino | `escapeshellarg` | OK |
| 13 | `cli/src/Commands/AuthCookieCommand.php:453` | `proc_open(array)` | lista | n/a | OK |
| 14 | `cli/src/Commands/BaseProcessCommand.php:23` | `proc_open($cmd)` (runShell) | 25 chamadores conferidos: todo valor de usuário passa por `escapeshellarg`; flags literais | sim | OK |
| 15 | `cli/src/Commands/CssAuditCommand.php:103` | `proc_open(array)` | `PHP_BINARY`, script | n/a | OK |
| 16 | `cli/src/Commands/CssAuditCommand.php:201` | `proc_open` | `SshRemoteTransport::buildRemoteCommand` (`posixQuote` + `escapeshellarg`) | sim | OK |
| 17 | `cli/src/Commands/CssRebuildCommand.php:174` | `proc_open(array)` | idem 15 | n/a | OK |
| 18 | `cli/src/Commands/CssRebuildCommand.php:290` | `proc_open` | idem 16 | sim | OK |
| 19 | `cli/src/Commands/DbTestCommand.php:62` | `proc_open` | `--filter` | `escapeshellcmd`/`escapeshellarg` (l.55-57) | OK |
| 20 | `cli/src/Commands/DockerLogsCommand.php:40` | `proc_open` | `$lines` (cast int), container constante | int | OK |
| 21 | `cli/src/Commands/DockerPhpVersionCommand.php:38` | `proc_open` | constante | — | OK |
| 22 | `cli/src/Commands/DockerStatusCommand.php:38` | `proc_open` | literal | — | OK |
| 23 | `cli/src/Commands/DockerTruncateLogsCommand.php:38` | `proc_open` | constante | — | OK |
| 24 | `cli/src/Commands/DocsBuildCommand.php:146` | `shell_exec` | rootPath | `escapeshellarg` | OK |
| 25 | `cli/src/Commands/MotionCommand.php:312` | `proc_open(array)` | lista | n/a | OK |
| 26 | `cli/src/Commands/PageInspectCommand.php:126` | `shell_exec` | literal | — | OK |
| 27 | `cli/src/Commands/PageInspectCommand.php:140` | `proc_open` | script + config base64 | `escapeshellarg` | OK |
| 28 | `cli/src/Commands/ProjectVerifyCommand.php:214` | `proc_open` | constantes de classe (EXTENSOES/FORA) via transporte | `posixQuote` | OK |
| 29 | `cli/src/Commands/ResourcesSyncCommand.php:75` | `proc_open(array)` | `PHP_BINARY` | n/a | OK |
| 30 | `cli/src/Support/CoreTransportResolver.php:179` | `proc_open(array)` | constante | n/a | OK |
| 31 | `cli/src/Support/DemoWasmBundle.php:204` | `proc_open(array)` | caminhos | n/a | OK |
| 32 | `cli/src/Support/Docs/DocsAuditor.php:258` | `proc_open(array)` | `git` + args | n/a | OK |
| — | `gestor/bibliotecas/PHPMailer/src/PHPMailer.php:1715,1741` | `popen($sendmail)` | biblioteca de terceiros (sendmail path de config) | da biblioteca | Fora do escopo (vendorizado) |

### 2.3 md5 / sha1 (41 linhas)

| arquivo:linha | Finalidade | Veredicto |
|---|---|---|
| `gestor/config.php:164` | sufixo do nome do cookie por host | Manter (identificador, não segredo) |
| `gestor/bibliotecas/db-data.php:190,194` | checksum de dados/arquivo para sincronização | Manter (dedup) |
| `gestor/bibliotecas/dist-publicacao.php:72,83,87,110` | `sha1_file` de integridade de cópia local | Manter (dedup; trocar mudaria manifestos publicados) |
| `gestor/bibliotecas/gestor.php:843,853,868,884` | hash de cache de CSS/head | Manter (cache) |
| `gestor/bibliotecas/gestor.php:2332,2339` | `css_source_hash` v2 | Manter (troca invalida hashes gravados = VERMELHA se mexer) |
| `gestor/bibliotecas/paypal.php:4441` | referência de pedido legível | Manter (não é segredo) |
| `gestor/bibliotecas/pdf.php:59` | nome de temporário | Manter (baixo; idealmente `bin2hex(random_bytes(8))`) |
| `gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php:261,262,263,266,274,828,1391,1395` | checksums de recursos para detectar mudança | Manter (contrato de sincronização) |
| `gestor/controladores/agents/arquitetura/recuperacao-dados-recursos.php:401` | comparação de arquivos | Manter |
| `gestor/controladores/api/api-auth.php:119` | chave de throttle de login (nome de arquivo/cache) | Manter |
| `gestor/controladores/plataforma-gateways/plataforma-gateways.php:152` | nome do arquivo de rate limit | Manter |
| `gestor/modulos/admin-arquivos/admin-arquivos.php:274,289,314,333,343,346,435,447` | `caminho_hash` gravado no banco | Manter (trocar algoritmo invalida dados = VERMELHA) |
| `gestor/modulos/forms-search/forms-search.widget.php:668` | id de busca para log | Manter |
| `cli/scripts/auth-cookie-generator.php:96` | **`pubID` de sessão** (`md5(uniqid(rand()))`) | **Achado C-CRY-001** |
| `cli/src/Commands/AssetsMinifyCommand.php:114` | hash de conteúdo para cache | Manter |
| `cli/src/Support/GuardsDeployTarget.php:86` | nome do arquivo de trava | Manter |
| `cli/src/Support/Docs/DocsBuilder.php:582,720,729` | ids de âncora | Manter |

Aleatoriedade fraca (`rand/mt_rand/uniqid`) em contexto de segurança: só `cli/scripts/auth-cookie-generator.php:96` (C-CRY-001). As demais (`formulario.php:542`, `gestor.php:4022` = coleta probabilística; `paypal.php:3489` = batch id; `api.php:359,609,614` e `admin-plugins.php:1306,1361,1424,1513` = nomes de temporários) não são segredos (ver C-UPL-004 para os ZIPs de plugin).

### 2.4 Uploads e extrações

| arquivo:linha | Fluxo | Quem envia | Controles existentes | Veredicto |
|---|---|---|---|---|
| `gestor/modulos/admin-arquivos/admin-arquivos.php:903` | upload do gerenciador | usuário autenticado (inclui usuário com escopo/cota, req-240) | extensões perigosas por segmento (`arquivo.php:106-132`), assinatura por bytes mágicos (`:334-381`), nome sanitizado, destino por `arquivo_caminho_resolver` (`realpath`+prefixo, `:191-212`), cota, SVG sanitizado | Traversal OK; **C-UPL-001** (SVG) e **C-UPL-002** (HTML/XHTML/XML) |
| `gestor/modulos/admin-plugins/admin-plugins.php:1309` | ZIP de plugin enviado | admin | extensão `.zip`; grava em `contents/plugins/` | **C-UPL-004** (local de armazenamento) |
| `gestor/bibliotecas/plugins-installer.php:424` | extração do plugin + normalização de `\` | admin (pacote = código por definição) | `extractTo` do PHP remove `../` e `/` inicial | **C-UPL-003** (normalização de `\` reabre traversal) |
| `gestor/controladores/api/api.php:365-375` | deploy de projeto por API | token Bearer do projeto | `extractTo` (PHP saneia `../`) | OK (deploy é código por contrato) |
| `gestor/controladores/atualizacoes/atualizacoes-sistema.php:373-375` | extração do core | atualizador | `extractTo` | OK quanto a ZIP Slip; integridade ver C-TLS-001 |
| `gestor/modulos/dashboard/dashboard.php:3871` + `gestor/bibliotecas/demo-pacote.php:431-503` | importação `.c2fdemo` | admin (perfil `administradores`), POST + CSRF | gzip limitado, JSON depth 16, lista fixa de tabelas, regex de id/rota, HTML reconstruído por DOM com allowlist (`:330-369`), mídia com MIME real (`getimagesizefromstring`/`finfo`), bloqueio `<?php`, destino segmento a segmento com `is_link`+`realpath` (`:490-503`), `fopen('xb')` | OK (bem endurecido) |
| `cli/src/Commands/ProjectRecoverFilesCommand.php:125` | extração no CLI | operador | `extractTo` | OK |

### 2.5 Headers atuais

| Header | Onde | Valor hoje | Seguro proposto |
|---|---|---|---|
| `X-Content-Type-Options` | `gestor/bibliotecas/gestor.php:3799` (todas as respostas do bootstrap) | `nosniff` | manter |
| `Referrer-Policy` | `gestor.php:3800`; `no-referrer` no iframe distribuído (`modulo-distribuido-protocolo.php:217,670,897,1346,1490`) e em `perfil-usuario.php:1137,1278` | `strict-origin-when-cross-origin` | manter |
| `X-Frame-Options` | `gestor.php:3802-3803` (config `security.x-frame-options`, `OFF` desliga) | `SAMEORIGIN` | manter; iframe distribuído já remove e usa CSP (`modulo-distribuido-protocolo.php:895-896`) |
| CSP / `frame-ancestors` | `gestor.php:3808-3814` só se `security.csp` configurado; iframe distribuído sempre com `frame-ancestors` | ausente por padrão | ver C-XSS-004 (AMARELA) |
| `Strict-Transport-Security` | `gestor.php:3806` em HTTPS | `max-age=31536000; includeSubDomains` | atenção: `includeSubDomains` vale para subdomínios do host do gestor (C-XSS-004) |
| `Permissions-Policy` | — | ausente | C-XSS-004 (AMARELA) |
| Respostas de `contents/` (`arquivo-estatico.php:218-231`) | Content-Type por extensão; `.html`→`text/html`, `.svg`→`image/svg+xml` | sem CSP/`Content-Disposition` | C-UPL-001/002 |
| `admin-arquivos` provider (`admin-arquivos.php:552`) | `nosniff` + MIME allowlist (jpeg/png/webp/gif/pdf) | — | OK |

## 3. Achados

### C-XSS-001 · XSS armazenado de visitante anônimo na visualização de submissões de formulário
- **Domínio** 2.4 · **Severidade** ALTO · **Zona** VERDE · **Confiança** alta (`#name#`); média (`#reply_email#`)
- **Local** `gestor/modulos/forms-submissions/forms-submissions.php:130` e `:150`; origem `gestor/bibliotecas/formulario.php:791,809,1031`; template `forms-submissions/resources/pt-br/pages/forms-submissions-view/forms-submissions-view.html:15,102` (idem `en`)
- **Vetor e pré-condições**: qualquer visitante envia um formulário público. O valor do campo de nome (`field_name` do schema, ou `name`, ou o primeiro campo texto) vai para `forms_submissions.name` só com `banco_escape_field` (escape SQL, não HTML). Quando um usuário do painel abre a submissão, `#name#` é trocado cru dentro de `<strong>`. O campo e-mail do schema vai cru para `value="#reply_email#"`; `FILTER_VALIDATE_EMAIL` aceita local-part entre aspas com `\"`, o que permite sair do atributo. Executa no contexto do admin (mesma origem do painel). O mesmo módulo já escapa `name` em outro ponto (`forms-submissions.php:498`), o que confirma a omissão.
- **Evidência**
  ```php
  $name = $retorno_bd['name'] ?? '';                                              // l.85
  $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#name#',$name);    // l.130
  $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#reply_email#',$replyEmail); // l.150
  ```
- **Correção proposta**: `htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` em `$name`, `$replyEmail`, `$form_id` e `$id` antes das trocas das l.130-133 e 150; neutralizar `@[[` como já feito na l.146.
- **Teste de regressão**: PHPUnit que monta a página de visualização com `name = '<img src=x onerror=1>'` e e-mail `"\"><svg/onload=1>"@x.com` e afirma que a saída não contém `<img`/`<svg` literais nem `"` fechando o `value`.
- **Risco de regressão**: baixo; só nomes com `&`, `<`, `"` passam a aparecer escapados (que é o correto).

### C-XSS-002 · XSS armazenado via nome do usuário no formulário de edição do admin
- **Domínio** 2.4 · **Severidade** ALTO · **Zona** VERDE · **Confiança** alta no sink; média na exploração sem convite (depende do cadastro público estar ligado)
- **Local** `gestor/modulos/usuarios/usuarios.php:683-689`; template `usuarios/resources/*/pages/usuarios-editar/usuarios-editar.html:15` (`value="#nome#"`); origem `gestor/modulos/perfil-usuario/perfil-usuario.php:3169` (cadastro) e `:570` (edição do próprio perfil)
- **Vetor e pré-condições**: um usuário (auto-cadastrado ou de baixo privilégio) define seu `nome` com aspas e marcação; o valor só recebe `banco_escape_field`. Quando o admin abre `usuarios/editar/?id=…`, `#nome#` (e `#nome_conta#`, `#email#`, `#usuario#`, `#primeiro_nome#`…) entra cru em atributos `value="…"`.
- **Evidência**
  ```php
  $nome = banco_escape_field($_REQUEST['nome']);                                  // perfil-usuario.php:3169
  $_GESTOR['pagina'] = modelo_var_troca_tudo($_GESTOR['pagina'],'#nome#',$nome);    // usuarios.php:683
  ```
- **Correção proposta**: escapar com `htmlspecialchars(ENT_QUOTES)` todos os valores trocados nas l.683-689 (e equivalentes em `usuarios-hospedeiro`, se existir o mesmo padrão). Não alterar o que é gravado (preserva dados).
- **Teste de regressão**: PHPUnit renderizando a edição com `nome = '"><img src=x onerror=1>'` e afirmando `value="&quot;&gt;&lt;img…"`.
- **Risco de regressão**: baixo.

### C-XSS-003 · Histórico de alterações renderiza nome do autor, valores e texto livre sem escape
- **Domínio** 2.4 · **Severidade** MEDIO · **Zona** VERDE · **Confiança** média (sink confirmado; não segui todos os pontos de exibição do histórico)
- **Local** `gestor/bibliotecas/interface.php:905,929,958` (autor), `:1115-1116` (valor antes/depois), `:1128-1129` (`alteracao_txt`); produtor com dado externo `gestor/modulos/perfil-usuario/perfil-usuario.php:3829` (`$_SERVER['HTTP_USER_AGENT']`)
- **Vetor e pré-condições**: (a) `primeiro_nome` de qualquer usuário vira `<a …>NOME</a>` cru em todo histórico que ele assina; sem espaço no payload (o nome é quebrado por espaço) ainda é explorável. (b) No reset de senha, o User-Agent do requisitante entra cru em `alteracao_txt` e é exibido ao admin. (c) `valor_antes/valor_depois` guardam valores de campos editados por usuários comuns.
- **Evidência**
  ```php
  $autor = '<a href="'.$_GESTOR['url-raiz'].'usuarios/editar/?id='.$user_id.'">' . $user_primeiro_nome . '</a>'; // l.958
  if(existe($alteracao_txt)){ $historico_ocorrencia .= $alteracao_txt; }                                              // l.1128-1129
  $resetPasswordTXT = modelo_var_troca($resetPasswordTXT,"#user-agent#",$_SERVER['HTTP_USER_AGENT']);                  // perfil-usuario.php:3829
  ```
- **Correção proposta**: `htmlspecialchars` em `$autorName`/`$user_primeiro_nome` e em `valor_antes/valor_depois` quando não vierem de `gestor_variaveis`; escapar o UA e o IP ANTES do `modelo_var_troca` em `perfil-usuario.php:3828-3829` (o template `reset-password` contém `<b>` intencional, então não escapar `alteracao_txt` inteiro na saída). Mesmo cuidado em `comunicacao.php:891` (`$erro` do SMTP).
- **Teste de regressão**: PHPUnit de `interface_historico` com autor `<svg/onload=1>` e UA malicioso; afirmar ausência do markup ativo e presença do `<b>` do template.
- **Risco de regressão**: baixo; só exibição.

### C-XSS-004 · Headers: Permissions-Policy ausente, CSP opcional e HSTS com includeSubDomains
- **Domínio** 2.4 · **Severidade** BAIXO · **Zona** AMARELA · **Confiança** alta
- **Local** `gestor/bibliotecas/gestor.php:3794-3815`
- **Vetor**: sem CSP por padrão, qualquer XSS (C-XSS-001..003, C-UPL-001/002) roda sem contenção. `includeSubDomains` no HSTS do host do gestor força HTTPS em todos os subdomínios do mesmo domínio (pode quebrar um subdomínio só-HTTP de cliente).
- **Evidência**: `header('X-Content-Type-Options: nosniff'); … if($https) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');` e CSP só `if($csp !== '')`.
- **Correção proposta** (com guarda de configuração, padrão conservador): (1) `Permissions-Policy` configurável em `security.permissions-policy`, padrão `camera=(), microphone=(), geolocation=(), payment=(self)` — validar antes widgets que usem câmera/geo; (2) publicar um CSP **Report-Only** padrão (`frame-ancestors 'self'; object-src 'none'; base-uri 'self'`) e só depois promover; não tocar no caminho do iframe distribuído (`modulo_distribuido_cabecalhos_frame` já remove XFO e põe `frame-ancestors`); (3) tornar `includeSubDomains` configurável. Preview do editor (`html-editor-interface.js:3539`, iframe same-origin) continua compatível com `SAMEORIGIN`/`frame-ancestors 'self'`.
- **Teste de regressão**: PHPUnit de `gestor_cabecalhos_seguranca` com e sem configuração; Lab: login, painel, iframe distribuído em `distribuido-conn2flow.local`, preview do editor.
- **Risco de regressão**: médio (tenants com embeds, widgets de mapa/câmera) — por isso AMARELA.

### C-TLS-001 · Atualizador do core baixa release e checksum com verificação de certificado desligada
- **Domínio** 2.5 · **Severidade** ALTO · **Zona** AMARELA · **Confiança** alta
- **Local** `gestor/controladores/atualizacoes/atualizacoes-sistema.php:298,323,344`; uso em `:1016-1020` e `:1107-1114`
- **Vetor e pré-condições**: atacante com posição de rede entre o servidor e `api.github.com`/`github.com`/`objects.githubusercontent.com` (DNS envenenado, proxy de saída, rede do provedor) responde com certificado qualquer. Ele escolhe a tag (l.298), entrega `gestor.zip` próprio (l.323) e o `.sha256` correspondente (l.344): a verificação de checksum passa porque vem do mesmo canal adulterado. Resultado: execução de código no servidor na próxima atualização (inclusive automática pela API/cron). `atualizacoes-automatica.php:248-249` já usa TLS verificado no mesmo host, o que indica que os servidores de produção têm bundle de CA.
- **Evidência**
  ```php
  CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true,
  CURLOPT_SSL_VERIFYPEER=>false,
  ```
- **Correção proposta**: `CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`, `CURLOPT_PROTOCOLS/REDIR_PROTOCOLS => HTTPS`, `CURLOPT_CONNECTTIMEOUT => 10`; opção `CURLOPT_CAINFO` vinda de config (`ATUALIZACOES_CA_BUNDLE`) para hosts sem bundle; erro de TLS distinto de erro HTTP na mensagem. Sem fallback inseguro automático. Integridade forte (assinatura do release independente do canal) é escopo do BL-083/REQ futura.
- **Teste de regressão**: teste estático (guarda) que falha com `SSL_VERIFYPEER=>false` nesse arquivo; teste unitário com função de transporte injetável simulando erro de certificado e afirmando aborto antes de extrair.
- **Risco de regressão**: médio para instalações Windows/Lab sem CA bundle (falha de atualização, não corrupção) — por isso AMARELA.

### C-TLS-002 · Gerenciador de plugins fala com o GitHub sem verificar certificado, enviando token
- **Domínio** 2.5 · **Severidade** ALTO · **Zona** AMARELA · **Confiança** alta
- **Local** `gestor/modulos/admin-plugins/admin-plugins.php:867,1007,1212`
- **Vetor e pré-condições**: mesmo atacante de rede de C-TLS-001. Para repositório privado, o `Authorization: token <PAT>` vai num canal sem verificação (roubo do PAT); para qualquer repo, o ZIP do plugin (código PHP) pode ser trocado → execução de código. A tag/URL de download vem do JSON da release, também adulterável.
- **Evidência**
  ```php
  if (!empty($token)) { $headers[] = 'Authorization: token ' . $token; }
  curl_setopt_array($ch, [ CURLOPT_URL => $url, CURLOPT_FOLLOWLOCATION => true, CURLOPT_SSL_VERIFYPEER => false, … ]);
  ```
- **Correção proposta**: igual a C-TLS-001 (PEER true, HOST 2, protocolos só HTTPS, `CONNECTTIMEOUT`); manter `FOLLOWLOCATION` (o GitHub redireciona assets para outro host) — o curl ≥ 7.58 não reenvia `Authorization` de `HTTPHEADER` a outro host; documentar e não usar `CURLOPT_UNRESTRICTED_AUTH`. `plugins-installer.php:214-220` já usa TLS padrão (verificado).
- **Teste de regressão**: guarda estática; teste com transporte simulado.
- **Risco de regressão**: médio (mesmo motivo de C-TLS-001).

### C-TLS-003 · CLI desliga TLS ao fixar IP e envia o Bearer de deploy
- **Domínio** 2.5 · **Severidade** MEDIO · **Zona** AMARELA · **Confiança** alta (BL-081)
- **Local** `cli/src/Support/ProjectApiClient.php:67-73` (config `api_resolve_ip`, l.28)
- **Vetor**: se `api_resolve_ip` for preenchido para um destino remoto (não só o Lab), o `Authorization: Bearer` do deploy e o corpo vão sem validação de certificado. O desligamento depende de "tem IP fixo", não de "é ambiente local declarado".
- **Evidência**: `$opcoes[CURLOPT_RESOLVE] = [$resolve]; $opcoes[CURLOPT_SSL_VERIFYPEER] = false; $opcoes[CURLOPT_SSL_VERIFYHOST] = 0;`
- **Correção proposta**: manter verificação; aceitar `api_ca_file` (CA local do Lab) via `CURLOPT_CAINFO`; `CURLOPT_RESOLVE` continua funcionando com TLS verificado porque o SNI/nome permanece o do host. Alinhar com BL-081 (não implementar o BL inteiro aqui).
- **Teste de regressão**: teste unitário das opções montadas (com e sem `api_resolve_ip`) afirmando `VERIFYPEER` true e `CAINFO` quando configurado.
- **Risco de regressão**: médio no Lab (exige apontar a CA local) — AMARELA.

### C-TLS-004 · Health check pós-deploy ignora certificado
- **Domínio** 2.5 · **Severidade** BAIXO · **Zona** AMARELA · **Confiança** alta
- **Local** `gestor/bibliotecas/instalacao-manifesto.php:913-927`
- **Vetor**: só o código HTTP é lido, sem credencial e sem redirecionamento; o risco é atestar "saudável" com TLS inválido (BL-081).
- **Correção proposta**: verificar TLS; distinguir "falha de confiança" (aviso específico) de "sem conexão"; opcional `CAINFO` de config.
- **Teste**: `instalacao_saude_verificar` com `$opcoes['http']` injetado já existe; acrescentar caso de erro de certificado. **Risco**: baixo/médio no Lab.

### C-TLS-005 · API do atualizador aceita `no_verify` e `local_artifact`
- **Domínio** 2.5 · **Severidade** BAIXO · **Zona** VERMELHA · **Confiança** alta
- **Local** `gestor/bibliotecas/atualizacoes-execucao.php:12-16`; web `atualizacoes-sistema.php:1449-1450`
- **Vetor**: quem tem o token do projeto (ou admin no painel) pode pedir atualização sem checar SHA-256. Não é escalada (o mesmo token já faz deploy de código), mas remove a única defesa de integridade em produção.
- **Correção proposta**: não alterar (contrato da API/atualizador em produção). Propor REQ futura: `no_verify` só em CLI local/`development-env`, com registro em log e alerta.
- **Risco de regressão** se alterado: quebra rotinas que usam `no_verify` hoje.

### C-SSRF-001 · `health_url`/`health_ip` da API permitem sondar destinos arbitrários
- **Domínio** 2.5 · **Severidade** BAIXO · **Zona** AMARELA · **Confiança** média
- **Local** `gestor/bibliotecas/atualizacoes-execucao.php:61-62` → `instalacao-manifesto.php:897-899,913-926`
- **Vetor**: com o token do projeto, o chamador escolhe URL (`http/https`, regex sem `&;`) e IP (inclusive loopback, privado ou `169.254.169.254`). Só o código HTTP volta (oráculo de porta/serviço interno). Sem credencial enviada, sem `FOLLOWLOCATION`.
- **Correção proposta**: com guarda: restringir o host de `health_url` ao domínio da instalação e `health_ip` a IPs da própria máquina; padrão atual pode ser mantido no Lab via config.
- **Risco**: Lab usa `127.0.0.1`/IP local — AMARELA.

### C-SSRF-002 · Servidor de IA com `url_base` http e IP privado
- **Domínio** 2.5 · **Severidade** BAIXO · **Zona** AMARELA · **Confiança** alta
- **Local** `gestor/bibliotecas/ia-provedores.php:74-80` e `:327-337`
- **Vetor**: admin configura `url_base` com `http://` e host privado (ex.: `169.254.169.254`, `127.0.0.1:porta`); o servidor faz POST com a chave do provedor no cabeçalho. Intencional para Ollama/LLM local. `FOLLOWLOCATION=false` e `TIMEOUT` presentes (bom). Falta `CONNECTTIMEOUT`.
- **Correção proposta**: VERDE parcial: `CURLOPT_CONNECTTIMEOUT => 10` e `CURLOPT_PROTOCOLS => HTTP|HTTPS`. AMARELA: bloquear `169.254.0.0/16` e `[fd00:ec2::254]` sempre; loopback/privado só com flag de config.
- **Risco**: quebra quem usa IA local se o bloqueio for amplo.

### C-SSRF-003 · PayPal sem timeout
- **Domínio** 2.5 · **Severidade** BAIXO · **Zona** VERDE · **Confiança** alta
- **Local** `gestor/bibliotecas/paypal.php:504-540`
- **Vetor**: indisponibilidade da API PayPal prende o worker PHP-FPM até o `default_socket_timeout`/infinito (DoS do pool em webhook/checkout). URL é fixa (`paypal_obter_url_api`), sem SSRF.
- **Correção**: `CURLOPT_CONNECTTIMEOUT => 10`, `CURLOPT_TIMEOUT => 30` (como `stripe.php:215`, `mercadopago.php:206-207`).
- **Teste**: guarda estática "todo `curl_init` em `bibliotecas/` tem `CURLOPT_TIMEOUT`". **Risco**: baixo.

### C-UPL-001 · Sanitizador de SVG por regex é contornável (`/onload`, `<animate>`, `<set>`)
- **Domínio** 2.6/2.4 · **Severidade** MEDIO · **Zona** VERDE · **Confiança** alta
- **Local** `gestor/bibliotecas/arquivo.php:394-413`; servido por `gestor/controladores/arquivo-estatico/arquivo-estatico.php:76-94,230` como `image/svg+xml` na mesma origem do painel
- **Vetor e pré-condições**: usuário autenticado com upload (inclui usuário com escopo/cota, req-240) envia `.svg` com manipulador separado por `/` (os regex exigem `\s+on…`) ou `<animate attributeName="href" values="javascript:…">`/`<set>`. Quem abre a URL do arquivo (admin) executa script na origem do painel.
- **Evidência**
  ```php
  $conteudo = preg_replace('/\s+on[a-z]+\s*=\s*"[^"]*"/i', '', $conteudo);   // l.404: não casa "<svg/onload=…>"
  ```
- **Correção proposta**: (1) no envio de `.svg`/`.svgz` a partir de `contents-path`, acrescentar `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox` (não afeta uso em `<img>`/CSS); (2) endurecer o regex: `[\s/]+on[a-z]+`, remover `<animate|set|animateTransform|animateMotion|handler|listener>` e atributos `values|to|from|by` com `javascript:`; (3) idealmente reescrever via DOM com allowlist como `demo-pacote.php:330-369`.
- **Teste de regressão**: PHPUnit de `arquivo_svg_sanitizar` com `<svg/onload=alert(1)>`, `<animate … values="javascript:…">`, entidade `javascript&#58;`; e de `arquivo_estatico_enviar`/`content_type` afirmando o CSP para SVG.
- **Risco de regressão**: baixo (SVG ainda renderiza como imagem; animações SMIL com `href` deixam de funcionar).

### C-UPL-002 · Upload de `.html`/`.htm`/`.xhtml`/`.xml` servido como documento ativo na origem do painel
- **Domínio** 2.6/2.4 · **Severidade** MEDIO · **Zona** AMARELA · **Confiança** alta
- **Local** `gestor/bibliotecas/arquivo.php:106-112` (lista não bloqueia), `gestor/controladores/arquivo-estatico/arquivo-estatico.php:82-84` (`text/html; charset=UTF-8`)
- **Vetor**: usuário com upload grava `pagina.html` com script; a URL pública roda na origem do painel → XSS armazenado contra quem abrir o link (inclusive admin). `.xhtml`/`.xht` caem no `mime_content_type`.
- **Correção proposta** (com configuração): para arquivos servidos de `contents-path` com extensão `html|htm|xhtml|xht|xml|svgz`, enviar `Content-Security-Policy: sandbox` (origem opaca) — a página continua visível, sem acesso ao painel; alternativa mais dura: `Content-Disposition: attachment`. Padrão sugerido: `sandbox` ligado, com chave para desligar.
- **Teste de regressão**: PHPUnit de `arquivo_estatico_enviar` (ou da função de cabeçalhos extraída) afirmando CSP sandbox para `.html` de conteúdos e ausência para `assets/` e `modulos/`.
- **Risco de regressão**: médio — páginas HTML enviadas e usadas como "landing" perdem scripts/forms same-origin. AMARELA.

### C-UPL-003 · Normalização de `\` após extrair plugin reabre traversal
- **Domínio** 2.6 · **Severidade** BAIXO · **Zona** VERDE · **Confiança** alta (lógica); baixa relevância (pacote de plugin já é código confiado)
- **Local** `gestor/bibliotecas/plugins-installer.php:424-440`
- **Vetor**: no Linux, uma entrada `a\..\..\..\alvo.php` é extraída como nome literal (o `extractTo` só neutraliza `/`). Em seguida `str_replace('\\','/',…)` + `mkdir`/`rename` movem o arquivo para fora do staging, antes de qualquer validação do manifesto.
- **Evidência**: `$normalized = str_replace('\\','/',$path); … @rename($path,$normalized);`
- **Correção**: recusar (e logar) qualquer caminho normalizado com segmento `..`, ou confirmar `realpath(dirname($normalized))` com prefixo `realpath($destDir)`; abortar a instalação.
- **Teste**: ZIP sintético em teste com entrada `x\..\..\fora.txt`; afirmar que nada surge fora do staging e que a função retorna erro. **Risco**: nenhum para pacotes legítimos.

### C-UPL-004 · ZIPs de plugin (inclusive de repositório privado) guardados sob `contents/`
- **Domínio** 2.6 · **Severidade** BAIXO · **Zona** AMARELA · **Confiança** média
- **Local** `gestor/modulos/admin-plugins/admin-plugins.php:1281,1306,1361,1424`; `contents-path` = `ROOT_PATH/contents/` (`gestor/config.php:362`), servido por `arquivo-estatico.php:566-571`
- **Vetor**: `contents/plugins/plugin_priv_<uniqid>.zip` fica acessível pela URL `/plugins/<nome>.zip` se o nome for adivinhado. `uniqid` é tempo em µs (espaço grande; adivinhação remota é impraticável sem saber o instante), daí BAIXO. Também aparece no gerenciador de arquivos para admins sem escopo.
- **Correção**: mover para fora de `contents/` (ex.: `ROOT_PATH/temp/plugins/` ou `logs-path`) ou bloquear `plugins/` no `arquivo-estatico`; nomes com `bin2hex(random_bytes(16))`. Migração de `origem_referencia` existente → AMARELA.
- **Teste**: requisição simulada ao controlador estático para `plugins/x.zip` → 404. **Risco**: reinstalação de plugins que apontam para o caminho antigo.

### C-EXEC-001 · Usuário SSH do disparo de cron sem validação (injeção de opção)
- **Domínio** 2.6 · **Severidade** BAIXO · **Zona** VERDE · **Confiança** alta
- **Local** `gestor/modulos/admin-cron/includes/admin-cron-dispatch.php:380-394`
- **Vetor**: `CRON_DISPATCH_SSH_USER` (env/config.php, não painel) entra em `usuario@host` com `escapeshellarg`, mas um valor iniciado por `-` vira opção do `ssh` (ex.: `-oProxyCommand=…`). Exige controle do `.env`/config (já é RCE por outros meios), então é endurecimento.
- **Correção**: validar `usuario` com `/\A[a-z_][a-z0-9_.-]{0,31}\z/i` (como já é feito para `host`) e passar `--` antes do destino.
- **Teste**: `admin_cron_disparo_ssh_montar()` com usuário `-oProxyCommand=x` devolve `''`. **Risco**: nenhum.

### C-CRY-001 · `pubID` de sessão gerado com `md5(uniqid(rand()))` no gerador de cookie do CLI
- **Domínio** 2.7 · **Severidade** BAIXO · **Zona** VERDE · **Confiança** alta
- **Local** `cli/scripts/auth-cookie-generator.php:96`
- **Vetor**: ferramenta de dev para inspeção visual cria um token de sessão real (gravado em `usuarios_tokens`) com entropia previsível; o núcleo usa `seguranca_token_aleatorio(32)` (`usuario.php:196,316`, `autenticacao.php:693`).
- **Correção**: `seguranca_token_aleatorio(32)` ou `bin2hex(random_bytes(16))`.
- **Teste**: guarda estática proibindo `md5(uniqid` / `uniqid(` em atribuições a `*pubId*|*token*`. **Risco**: nenhum.

### C-LOG-001 · Debug SMTP do PHPMailer ecoa o diálogo SMTP na resposta HTTP
- **Domínio** 2.7 · **Severidade** BAIXO · **Zona** VERDE · **Confiança** média
- **Local** `gestor/bibliotecas/comunicacao.php:796` (flag de `$_CONFIG['email']['server']['debug']`, l.323, ou `$EMAIL_DEBUG`, l.553)
- **Vetor**: com o debug ligado em produção, `SMTP::DEBUG_SERVER` usa o `Debugoutput` padrão (eco), incluindo a troca `AUTH` (usuário/senha em base64) na página de quem disparou o e-mail — inclusive um visitante que enviou formulário público.
- **Correção**: `$mail->Debugoutput = function($s){ /* log_disco com AUTH/base64 mascarado */ };` e ignorar `debug` fora de CLI/`development-env`.
- **Teste**: unitário do callback de debug afirmando máscara de linhas após `AUTH`. **Risco**: nenhum.

## 4. Verificado e OK

- Traversal no gerenciador de arquivos: `arquivo_caminho_relativo_seguro` + `arquivo_caminho_resolver` (`realpath`+prefixo) e `arquivo_caminho_confinar` (escopo) — OK.
- Dupla extensão (`x.php.jpg`, `x.jpg.php`) e `.htaccess`/`.user.ini`: bloqueados por segmento (`arquivo.php:106-132`).
- MIME real: bytes mágicos para formatos binários (`arquivo.php:334-381`); `.c2fdemo` usa `getimagesizefromstring`/`finfo` (`demo-pacote.php:272-284`).
- Controlador estático: anti-traversal com decodificação repetida + `realpath` em bases autorizadas (`arquivo-estatico.php:27-64`); arquivos são lidos com `readfile`, nunca executados.
- ZIP Slip por `../` em `extractTo` (api.php, atualizador, plugins): neutralizado pelo próprio PHP; único desvio é C-UPL-003.
- Importação `.c2fdemo`: admin + POST + CSRF + allowlist de tabelas/HTML/CSS + escrita `xb` sem seguir links — OK.
- Execução de processos (32): nenhum argumento não confiável sem `escapeshellarg`/array; lock-token do atualizador só adotado com `hash_equals`.
- Opções do atualizador via API: lista branca + regex (`atualizacoes-execucao.php:45-69`).
- `unserialize`/`eval`/`assert`: 0 ocorrências.
- md5/sha1: 40 de 41 são cache/etag/identidade (manter); trocar `caminho_hash` e `css_source_hash` seria VERMELHA (invalida dados).
- Tokens de sessão/OAuth do núcleo: `seguranca_token_aleatorio(32)`; `oauth_validate_state` com `hash_equals`.
- `ip_get`: só confia em `X-Forwarded-For`/`CF-Connecting-IP` atrás de proxy confiável — IP não é vetor de XSS.
- Listagem Tailwind: `celulaSegura` usa `<template>` + cópia por `textContent` com allowlist (`interface-listar-tailwind.js:106-139`).
- `admin-arquivos.js`, `admin-comunicacao.js:245`, `dashboard.js:1136`: dados escapados (`adminArquivosEsc`/`escapar`/`escape`).
- `dashboard.toolbar.js:735,1765`, `html-editor-interface.js:2258,1559`: Live Editor/preview do admin — bypass intencional da regra de 2 níveis.
- `forms-submissions.php:146` (`#fields_values#`) e `:211-216` (valores por campo): escapados.
- Saída/ajax de provedores: `ia-provedores.php` (`FOLLOWLOCATION=false`, TLS on, timeout), `stripe.php`, `mercadopago.php` (TLS on, timeouts), `oauth.php` (URLs fixas, timeout 20 s, sem redirect).
- `plugins-installer.php:214-220`: TLS padrão, `MAXREDIRS 5`, timeouts; token mascarado no log (`:360`).
- Logs: `log_backtrace` grava só as CHAVES do POST (`log.php:365`); `plataforma_gateways_log` grava ids/eventos, não payload/cabeçalhos; rota `_gateways` passa pela guarda de `..`.
- Mensagens `getMessage()` em JSON: só em endpoints autenticados de admin/CLI (`admin-atualizacoes.php:472`, `admin-plugins.php:638`, `admin-ia.php:768`, `dashboard.php:3670`, `atualizacoes-sistema.php:1760`); webhook público devolve `receiver-error` genérico (`plataforma-gateways.php:1153`).
- Headers base presentes em todo o bootstrap (`gestor.php:3794-3815`), com exceção controlada no iframe distribuído.
- `admin-plugins` upload: extensão `.zip` exigida, nome gerado pelo servidor.

## 5. Arquivos que os patches VERDES tocariam

**Bibliotecas**
- `gestor/bibliotecas/interface.php` (C-XSS-003, escape no histórico)
- `gestor/bibliotecas/arquivo.php` (C-UPL-001, sanitizador SVG)
- `gestor/bibliotecas/plugins-installer.php` (C-UPL-003)
- `gestor/bibliotecas/paypal.php` (C-SSRF-003)
- `gestor/bibliotecas/comunicacao.php` (C-LOG-001; escape de `$erro` em C-XSS-003)
- `gestor/bibliotecas/ia-provedores.php` (parte VERDE de C-SSRF-002: `CONNECTTIMEOUT`/protocolos)

**Controladores**
- `gestor/controladores/arquivo-estatico/arquivo-estatico.php` (CSP para SVG de `contents/` em C-UPL-001)

**`gestor/assets/*`**
- Nenhum arquivo VERDE desta parte. (Marcado à parte, outro dono: `controles.js:175` — revisar chamadores de `opcoes.html`; `controles.php`, `controles.css`, `admin-topbar.*` não tocados.)

**`cli/`**
- `cli/scripts/auth-cookie-generator.php` (C-CRY-001)

**Por módulo**
- `forms-submissions`: `gestor/modulos/forms-submissions/forms-submissions.php` (C-XSS-001)
- `usuarios`: `gestor/modulos/usuarios/usuarios.php` (C-XSS-002)
- `perfil-usuario`: `gestor/modulos/perfil-usuario/perfil-usuario.php` (UA/IP em C-XSS-003)
- `admin-cron`: `gestor/modulos/admin-cron/includes/admin-cron-dispatch.php` (C-EXEC-001)

**AMARELA (só com guarda/configuração e revisão humana)**: `gestor/controladores/atualizacoes/atualizacoes-sistema.php`, `gestor/modulos/admin-plugins/admin-plugins.php`, `cli/src/Support/ProjectApiClient.php`, `gestor/bibliotecas/instalacao-manifesto.php`, `gestor/bibliotecas/atualizacoes-execucao.php` (health_*), `gestor/bibliotecas/gestor.php` (headers), `gestor/controladores/arquivo-estatico/arquivo-estatico.php` (sandbox HTML).

## 6. Sugestões para `SecurityStaticGuardTest`

Varredura de `gestor/` e `cli/` excluindo `vendor/`, `node_modules/`, `PHPMailer/`, `fpdf184/`, `SimpleImage/`, `*.min.js`, `db/data/`, `tests/`.

| # | Padrão (regex, por linha) | Regra | Allowlist inicial (arquivo:padrão) e justificativa |
|---|---|---|---|
| G1 | `CURLOPT_SSL_VERIFYPEER\s*(=>|,)\s*(false|0)` e `CURLOPT_SSL_VERIFYHOST\s*(=>|,)\s*(false|0)` | proibido | Enquanto as AMARELAS não forem decididas: `atualizacoes-sistema.php` (C-TLS-001), `admin-plugins.php` (C-TLS-002), `instalacao-manifesto.php` (C-TLS-004, health check sem credencial), `cli/src/Support/ProjectApiClient.php` (C-TLS-003, Lab com IP fixo). Cada entrada com contagem exata (3/3/1 par/1 par), para que uma nova ocorrência no mesmo arquivo também falhe. |
| G2 | `-k\b|--insecure` em strings de comando PHP | proibido | `cli/src/Commands/ProjectUpdateSystemCommand.php` (flag explícita de dev, documentada). |
| G3 | `\b(shell_exec|exec|passthru|system|popen|proc_open|pcntl_exec)\s*\(` | permitido só em arquivos allowlisted | Os 32 da Tabela 2.2 (com contagem por arquivo). Regra adicional: em `proc_open($x` com `$x` string, a linha que monta `$x` deve conter `escapeshellarg`/`posixQuote` — validar por amostragem fixa nos arquivos `gestor/`. |
| G4 | `\bunserialize\s*\(` sem `allowed_classes` na mesma chamada | proibido | vazia |
| G5 | `\b(eval|assert|create_function)\s*\(` | proibido | vazia |
| G6 | `\b(md5|sha1)\s*\(\s*(uniqid|rand|mt_rand|microtime|time)\b` e `uniqid\(` atribuído a variável cujo nome contém `token|pubid|secret|senha|nonce|state` | proibido | vazia após C-CRY-001 |
| G7 | `\b(md5|sha1)(_file)?\s*\(` | permitido só nos 13 arquivos da Tabela 2.3 | Justificativa por arquivo = coluna "Finalidade" (cache/etag/dedup/identidade). |
| G8 | `curl_init\s*\(` em `gestor/bibliotecas/` e `gestor/modulos/` | o mesmo arquivo deve conter `CURLOPT_TIMEOUT` | `paypal.php` até C-SSRF-003. |
| G9 | `modelo_var_troca(_tudo)?\([^;]*'#(name|nome|nome_conta|email|usuario|primeiro_nome|reply_email|user-agent)#'\s*,\s*\$(?!.*htmlspecialchars)` | proibido (valor de pessoa sem escape) | vazia após C-XSS-001/002/003; em seguida expandir para varredura dos 37 módulos. |
| G10 | `\$_SERVER\['HTTP_(USER_AGENT|REFERER|X_FORWARDED_FOR)'\]` dentro de `modelo_var_troca*(` sem `htmlspecialchars` | proibido | vazia após C-XSS-003 |
| G11 | `SMTPDebug\s*=` sem `Debugoutput` no mesmo arquivo | proibido | vazia após C-LOG-001 |
| G12 | Função `arquivo_svg_sanitizar`: teste de comportamento (não regex) com `<svg/onload=…>`, `<animate … values="javascript:…">` | deve remover | — |
| G13 | `extractTo\(` | permitido só em `api.php`, `atualizacoes-sistema.php`, `plugins-installer.php`, `ProjectRecoverFilesCommand.php` | Novos pontos de extração precisam de revisão de ZIP Slip. |
| G14 | JS: `innerHTML\s*\+?=|insertAdjacentHTML|\.html\(` em `gestor/modulos/**/*.js` | contagem por arquivo congelada (baseline 199) | Crescimento exige revisão; reduz ruído sem bloquear o legado. |
