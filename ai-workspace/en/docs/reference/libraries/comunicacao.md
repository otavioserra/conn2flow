---
title: "comunicacao.php library"
label: "E-mail"
description: "Sending e-mail over SMTP (PHPMailer) with the site's e-mail layout, recipients, attachments and embedded images; and the print page."
section: reference
order: 280
sources:
  - gestor/bibliotecas/comunicacao.php
  - gestor/config.php
  - gestor/autenticacoes.exemplo/dominio/.env
verified_at: f97cabd5
---

# `comunicacao.php` library

Every e-mail the Gestor sends (sign-up, password recovery, 2FA, forms) goes through `comunicacao_email()`, which uses the **PHPMailer** bundled in `gestor/bibliotecas/PHPMailer/`. The library also has `comunicacao_impressao()`.

## Configuration

From the `.env` ([global variables](../../concepts/global-variables.md)): `EMAIL_ACTIVE`, `EMAIL_HOST`, `EMAIL_USER`, `EMAIL_PASS`, `EMAIL_PORT`, `EMAIL_SECURE`, `EMAIL_FROM(_NAME)` and `EMAIL_REPLY_TO(_NAME)`. With `EMAIL_ACTIVE=false`, `comunicacao_email()` does not send and returns `false`.

### Connection security

`EMAIL_SECURE` picks the mode and `EMAIL_PORT` the port. Letter case and surrounding spaces do not matter.

| `EMAIL_SECURE` | Connection | Port without `EMAIL_PORT` |
|---|---|---|
| `ssl`, `smtps`, `true` | SMTPS (implicit TLS) | 465 |
| `tls`, `starttls` | Mandatory STARTTLS: if the server lacks it, sending fails | 587 |
| `none` | No encryption, even if the server offers STARTTLS. **Development only** | 25 |
| `false`, `0`, `no`, `off` (legacy) | SMTPS on port 465; on other ports, STARTTLS only if the server offers it | 587 |
| empty or missing | SMTPS, as in earlier versions | 587 (set `EMAIL_PORT=465`) |
| any other value | SMTPS; it never falls back to plain text | 465 |

The usual combinations are `EMAIL_PORT=465` with `EMAIL_SECURE=true` (as in the sample `.env`) or `ssl`, and `EMAIL_PORT=587` with `EMAIL_SECURE=tls`. With `tls` or `none` on port 465, the library uses SMTPS and logs a warning, because that port requires implicit TLS.

The same rule applies to the `.env`, the per-host customization, the `servidor.seguro` parameter and the test send. The server certificate is always verified, and SMTP authentication is always on.

> [!WARNING]
> In production (`APP_ENV=production`, or no `APP_ENV` and no development mode), `EMAIL_SECURE=none` is refused before the connection opens, so the password never leaves in plain text. The legacy value `false` has no such lock: on a port other than 465, if the server does not offer STARTTLS, the password is sent unencrypted. Prefer `tls` or `ssl`.

## Sending

```php
gestor_incluir_biblioteca('comunicacao');

$ok = comunicacao_email([
    'destinatarios' => [
        ['email' => 'ana@example.com', 'nome' => 'Ana'],
        ['email' => 'archive@example.com', 'tipo' => 'bcc'],
    ],
    'mensagem' => [
        'assunto' => 'Order received',
        'html' => '<p>Hello, #name#!</p>',
        'htmlVariaveis' => [['variavel' => '#name#', 'valor' => htmlspecialchars($name)]],
        'htmlAssinaturaAutomatica' => true,
        'anexos' => [['caminho' => '/tmp/order.pdf', 'nome' => 'order.pdf', 'tmpCaminho' => '/tmp/order.pdf']],
    ],
]);
```

| Parameter | |
|---|---|
| `destinatarios[]` | `email`, `nome` and `tipo` (`cc`, `bcc` or empty for a regular recipient) |
| `mensagem.assunto` / `html` | Subject and HTML body |
| `mensagem.htmlTitulo` | The e-mail `<title>` (default: the subject) |
| `mensagem.htmlVariaveis` | List of `['variavel', 'valor']` replaced in the final HTML (**unescaped**) |
| `mensagem.htmlLayoutID` | Id of a **component** that replaces `html` as the body |
| `mensagem.htmlAssinaturaAutomatica` | Appends the `layout-emails-assinatura` component |
| `mensagem.htmlCompleto` | Ready HTML: skips the layout |
| `mensagem.anexos[]` | `caminho`, `nome`, `tmpCaminho` (temporary file, deleted by the library; see *Temporary files*) |
| `mensagem.imagens[]` | `caminho`, `cid`, `nome`, `imagemTmpCaminho`: embedded images, referenced in the HTML with `cid:` |
| `remetente` | `de`, `deNome`, `responderPara`, `responderParaNome`: override the `.env` |
| `servidor` | `hospedeiro`, `usuario`, `senha`, `porta`, `seguro` (`true`, `ssl`, `tls` or `none`; a false value keeps the configured mode), `debug`: override the `.env` |
| `EMAIL_TESTS` + `EMAIL_*` | Test send with credentials passed on the spot, even with e-mail turned off (what `admin-environment` uses) |

### The layout

Without `htmlCompleto`, the body goes into the **`layout-emails` layout**: its CSS goes into a `<style>`, and the `<!-- mail#titulo -->`, `<!-- mail#css -->` and `<!-- mail#corpo -->` markers are replaced. Then come the `htmlVariaveis` and the [global variables](gestor.md) (`@[[…]]@`). To change the look of every e-mail of the site, edit that layout. The alternative text (no HTML) is generated from the final HTML; see *Queue and test redirect*.

## Return value and errors

It returns `true` when the message was sent or accepted into the queue for a retry, and `false` when e-mail is off or sending failed for good. The reason for a failure goes to `gestor/logs/email-<date>.log` (or, with `debug`, to the `historico` table).

> [!NOTE]
> The SMTP password does not appear in the log: `comunicacao_texto_sem_segredo()` replaces the password with `***` in the error message, and the server configuration is written with secrets masked.

### Temporary files

The `tmpCaminho` and `imagemTmpCaminho` files are deleted when:

- the message is sent;
- the last send attempt fails, including when PHPMailer throws an exception;
- the message cannot be recorded in the queue;
- the pending message is cancelled.

While the message is in the queue they stay on disk, because the next send needs them.

> [!NOTE]
> Known limitation: in three cases the library does not delete the temporary files, and whoever created them must clean them up.
>
> - **E-mail turned off** (`EMAIL_ACTIVE=false`): `comunicacao_email()` returns `false` before handling the attachments.
> - **Repeated `chave_idempotencia`:** the call is recognized as a duplicate and its files are not deleted. If the path is the same as the first message's, that message may still need the file.
> - **Send interrupted on the last attempt:** if the process dies mid-send, the queue routine marks the message as `falhou` once the reservation expires, without deleting the files.

## Queue and test redirect

`comunicacao_email()` does not talk to SMTP directly: `comunicacao_email_preparar()` builds the final e-mail (layout, signature, variables, images) and `comunicacao_email_montar_envio()` separates what can be stored (the content, without credentials) from what only matters at send time. The result goes to `comunicacao_enviar('email', …)`, from the queue in `comunicacao-fila.php`. In the default mode (`COMUNICACAO_MODO=hibrido`), the message goes out right away while the per-minute limit (`COMUNICACAO_RATE_LIMIT`, default 30) is not reached; if SMTP fails, it stays in the queue with retries (`COMUNICACAO_MAX_TENTATIVAS`, default 4). Sends with credentials passed at call time (`EMAIL_TESTS`, `servidor`) are always immediate and never retried, because the password is not stored. The queue is processed by the `comunicacao-fila-processar` routine of the `admin-comunicacao` module.

The actual sending is `comunicacao_email_transmitir()`, which uses `comunicacao_email_servidor()` to get the SMTP server and sender (from `.env` or the host customization) and `comunicacao_email_mailer()` to create the PHPMailer (tests swap that factory). The connection timeout comes from `EMAIL_TIMEOUT` (default 15 seconds). The alternative text is generated from the final HTML by `comunicacao_html_para_texto()`, which keeps link addresses; the generic sentence only shows up if the HTML is empty. `comunicacao_email_marca()` fills `#brand_name#`, `#brand_logo#` and `#logo_url#` with the site name and the default logo when the template did not customize them.

To test without bothering anyone, set `MAIL_REDIRECT_TO` in `.env` to a test mailbox. `comunicacao_redirecionamento_destino()` returns that address when the redirect applies, and `comunicacao_redirecionar()` replaces every recipient (copies included) with it, prefixes the subject with `[TESTE → <original recipients>]` and records the originals in the `X-Original-To` header. In production (`APP_ENV=production`, or no `APP_ENV` and no development mode), the redirect is locked unless `MAIL_REDIRECT_ALLOW_PRODUCTION=true`; in that case `comunicacao_redirecionamento_avisar_producao()` logs once per request that the value was ignored. `comunicacao_redirecionamento_status()` returns that full state for the admin panel.

`comunicacao_email_preview_html()` prepares the HTML for the admin panel preview: it swaps each known `cid:` image for a `data:` URI (PNG, JPEG, GIF and WebP up to 2 MB only). The e-mail that is sent does not change.

## Printing

`comunicacao_impressao(['pagina' => $html, 'titulo' => …])` stores the HTML in the session (`impressao`) for the print page to display it ready to print (the `impressao` option, handled in `gestor/modulos/global.php`; without data, it shows the `impressao-sem-dados` component).

## Functions

<!-- c2f:extract:start -->

Reference generated from `gestor/bibliotecas/comunicacao.php` by `c2f docs:extract` — 33 functions. Do not edit inside this block.

- `comunicacao_redirecionamento_destino(bool $avisar = true): string` — [line 58](../../../../../gestor/bibliotecas/comunicacao.php#L58)
  Endereço de redirecionamento de teste em vigor, ou '' quando inativo.
  Parameters:
  - `$avisar`: Registrar o aviso de produção (uma vez por requisição).
- `comunicacao_redirecionamento_status(): array{configurado:string,valido:bool,ativo:bool,bloqueado:bool,recusado:bool,travado:bool,ambiente:string}` — [line 80](../../../../../gestor/bibliotecas/comunicacao.php#L80)
  Estado do redirecionamento para o painel e para o envio.
- `comunicacao_redirecionamento_disco()` — [line 94](../../../../../gestor/bibliotecas/comunicacao.php#L94)
  O `.env` em disco com o que o processo define por fora dele, que vence o arquivo como no Dotenv.
- `comunicacao_redirecionamento_variaveis()` — [line 105](../../../../../gestor/bibliotecas/comunicacao.php#L105)
  Chaves do redirecionamento definidas no servidor. O Dotenv do Core não usa `putenv`, então `getenv()` só vê as de fora.
- `comunicacao_redirecionamento_ultima(array|null $marca = null): string` — [line 121](../../../../../gestor/bibliotecas/comunicacao.php#L121)
  Última caixa de teste que esteve em vigor, para as mensagens de teste que ficaram na fila com o redirecionamento desligado. As telas a guardam em `MAIL_REDIRECT_TO_LAST` a cada mudança.
  Parameters:
  - `$marca`: Marca da mensagem. Se ela foi registrada com outra caixa que o registro já não conhecia, o
  Returns: '' quando não há caixa confiável: a mensagem fica retida.
- `comunicacao_redirecionamento_caixa()` — [line 136](../../../../../gestor/bibliotecas/comunicacao.php#L136)
  Caixa que recebe agora as mensagens de teste da fila; '' quando elas ficam retidas.
- `comunicacao_redirecionamento_calcular($destino, $ambiente, $permitirProducao, $interpola)` — [line 143](../../../../../gestor/bibliotecas/comunicacao.php#L143)
  Regra única do redirecionamento. Função PURA.
- `comunicacao_redirecionamento_do_env($env, $interpola = false)` — [line 164](../../../../../gestor/bibliotecas/comunicacao.php#L164)
  O mesmo estado a partir de valores do `.env`, com o ambiente resolvido como em `config.php`. Função PURA.
- `comunicacao_redirecionamento_protege($status)` — [line 173](../../../../../gestor/bibliotecas/comunicacao.php#L173)
  Neste estado nenhum e-mail chega ao destinatário real? Função PURA.
- `comunicacao_redirecionamento_marcar(array $payload)` — [line 186](../../../../../gestor/bibliotecas/comunicacao.php#L186)
  Marca gravada no `payload_json` ao registrar cada e-mail (REQ-407).
  Parameters:
  - `$payload`: Uma marca de teste já presente (reenvio) é mantida.
- `comunicacao_redirecionamento_marca($payload)` — [line 202](../../../../../gestor/bibliotecas/comunicacao.php#L202)
  Marca do payload, ou null quando a mensagem é anterior a ela.
- `comunicacao_redirecionamento_efetivo($payload): string|null|false` — [line 212](../../../../../gestor/bibliotecas/comunicacao.php#L212)
  Para onde este e-mail vai agora.
  Returns: Caixa de teste; '' = destinatários reais; null = recusar (é teste e não há caixa confiável).
- `comunicacao_redirecionamento_avaliar(array $data, string $confirmacao = ''): array{ok:bool,tipo:string,gravar:array,code?:string,de?:string,para?:string,caixa?:string,impacto?:array,confirmacao?:string}` — [line 237](../../../../../gestor/bibliotecas/comunicacao.php#L237)
  A mudança pedida no `.env` mexe no redirecionamento? Diz o tipo, o impacto na fila e se pode seguir (REQ-407).
  Parameters:
  - `$data`: Chaves que o salvamento vai gravar.
  - `$confirmacao`: Valor devolvido em `confirmacao` na recusa anterior.
- `comunicacao_redirecionamento_texto($avaliacao)` — [line 278](../../../../../gestor/bibliotecas/comunicacao.php#L278)
  Texto da pergunta ou da recusa de `comunicacao_redirecionamento_avaliar()`, das variáveis do Ambiente.
- `comunicacao_redirecionamento_auditar($avaliacao, $operador)` — [line 302](../../../../../gestor/bibliotecas/comunicacao.php#L302)
  Registra a mudança sem endereço de e-mail.
- `comunicacao_redirecionamento_avisar_producao($destino)` — [line 311](../../../../../gestor/bibliotecas/comunicacao.php#L311)
  Aviso único por requisição: MAIL_REDIRECT_TO preenchido em produção foi ignorado.
- `comunicacao_redirecionar(array $recipients, string $subject, string $destino): array{recipients:array,subject:string,originais:array,destinatario_original:string}` — [line 329](../../../../../gestor/bibliotecas/comunicacao.php#L329)
  Troca TO/CC/BCC por um único destinatário de teste.
  Parameters:
  - `$recipients`: Destinatários no formato de comunicacao_email().
  - `$subject`: Assunto original.
  - `$destino`: Caixa de teste.
- `comunicacao_html_para_texto($html)` — [line 364](../../../../../gestor/bibliotecas/comunicacao.php#L364)
  Texto puro legível a partir do HTML final do e-mail (AltBody).
- `comunicacao_email_preview_html(string $html, array $embeddedImgs = Array()): string` — [line 406](../../../../../gestor/bibliotecas/comunicacao.php#L406)
  HTML do e-mail pronto para preview em iframe (admin-comunicacao).
  Parameters:
  - `$html`: Corpo do e-mail como enviado.
  - `$embeddedImgs`: Lista de imagens (`cid`, `caminho`, `imagemTmpCaminho`).
- `comunicacao_texto_sem_segredo($texto, $server)` — [line 443](../../../../../gestor/bibliotecas/comunicacao.php#L443)
  Remove a senha SMTP de qualquer texto (mensagens de erro do PHPMailer, por exemplo), também no base64 do AUTH LOGIN e PLAIN.
- `comunicacao_smtp_debug_mascarar(mixed $linha, array $server = Array()): string` — [line 463](../../../../../gestor/bibliotecas/comunicacao.php#L463)
  REQ-353 C-LOG-001: mascara uma linha do debug SMTP antes de gravá-la. Função PURA.
  Parameters:
  - `$linha`: Linha emitida pelo PHPMailer.
  - `$server`: Configuração do servidor (para a senha).
- `comunicacao_email_mailer()` — [line 471](../../../../../gestor/bibliotecas/comunicacao.php#L471)
  Instância do PHPMailer. Os testes injetam uma fábrica em `$_GESTOR['comunicacao-mailer-factory']`.
- `comunicacao_impressao(array|false $params = false): void` — [line 496](../../../../../gestor/bibliotecas/comunicacao.php#L496)
  Prepara página para impressão armazenando dados na sessão.
  Parameters:
  - `$params`: Parâmetros da função.
  - `$params['pagina']`: Conteúdo HTML da página a ser impressa (obrigatório).
  - `$params['titulo']`: Título da página de impressão (opcional).
- `comunicacao_email_marca($html)` — [line 519](../../../../../gestor/bibliotecas/comunicacao.php#L519)
  Fallback corporativo antes de resolver imagens, preservando valores já personalizados.
- `comunicacao_email_servidor(int|null $id_hosts = null, bool $hostPersonalizacao = false): array{server:array,sender:array,htmlAssinatura:?string}` — [line 541](../../../../../gestor/bibliotecas/comunicacao.php#L541)
  Servidor SMTP e remetente padrão: `.env` e, quando pedido, a personalização do host.
- `comunicacao_email_seguranca_resolver(mixed $valor, int|string|null $porta = null): array{modo:string,secure:string,autoTLS:bool,port:int,aviso:string}` — [line 649](../../../../../gestor/bibliotecas/comunicacao.php#L649)
  BL-020: traduz EMAIL_SECURE (e a porta, quando informada) em modo de transporte do PHPMailer.
  Parameters:
  - `$valor`: Valor bruto de EMAIL_SECURE (string, bool ou null).
  - `$porta`: Porta explícita; null/'' usa a padrão do modo.
- `comunicacao_email_seguranca_aplicar(array $server): array` — [line 700](../../../../../gestor/bibliotecas/comunicacao.php#L700)
  BL-020: recalcula secure/autoTLS/port a partir de `secure_modo` e `port_explicita` do servidor. Sem `secure_modo`, mantém o comportamento anterior (SMTPS).
- `comunicacao_email_ambiente_producao()` — [line 721](../../../../../gestor/bibliotecas/comunicacao.php#L721)
  A instalação está em produção (mesma regra do redirecionamento de teste, REQ-304)?
- `comunicacao_email_seguranca_log($mensagem)` — [line 727](../../../../../gestor/bibliotecas/comunicacao.php#L727)
  Aviso de transporte SMTP no log de e-mail, uma vez por mensagem distinta na requisição.
- `comunicacao_email(array|false $params = false): bool` — [line 807](../../../../../gestor/bibliotecas/comunicacao.php#L807)
  Envia emails via SMTP usando PHPMailer.
  Parameters:
  - `$params`: Parâmetros da função.
  - `$params['hostPersonalizacao']`: Permite configuração via módulo Comunicação (opcional).
  - `$params['id_hosts']`: ID do host para comunicação (opcional).
  - `$params['servidor']`: ['porta'] Porta SMTP (opcional).
  - `$params['remetente']`: ['responderParaNome'] Nome para respostas (opcional).
  - `$params['destinatarios']`: []['tipo'] Tipo: 'cc' ou 'bcc' (opcional, padrão TO).
  - `$params['mensagem']`: ['anexos'] Arquivos anexos (opcional).
  - `$params['fila']`: Enfileirar sem tentar agora (opcional).
  - `$params['prioridade']`: 'alta', 'normal' ou 'baixa' (opcional).
  - `$params['chave_idempotencia']`: Evita envio duplicado com a mesma chave (opcional).
  - `$params['EMAIL_TESTS']`: Modo teste com configs em runtime (opcional; envio imediato, sem fila).
  - `$params['EMAIL_DEBUG']`: Debug em modo teste (opcional).
  - `$params['EMAIL_HOST']`: Host SMTP em modo teste (opcional).
  - `$params['EMAIL_USER']`: Usuário SMTP em modo teste (opcional).
  - `$params['EMAIL_PASS']`: Senha SMTP em modo teste (opcional).
  - `$params['EMAIL_SECURE']`: Modo em teste: 'ssl', 'tls', 'none' ou booleano (opcional; BL-020).
  - `$params['EMAIL_PORT']`: Porta em modo teste (opcional).
  - `$params['EMAIL_FROM']`: Email origem em modo teste (opcional).
  - `$params['EMAIL_FROM_NAME']`: Nome origem em modo teste (opcional).
  - `$params['EMAIL_REPLY_TO']`: Email resposta em modo teste (opcional).
  - `$params['EMAIL_REPLY_TO_NAME']`: Nome resposta em modo teste (opcional).
  Returns: True quando enviado ou aceito na fila para nova tentativa; false se o e-mail
- `comunicacao_email_preparar(array|false $params = false): array{payload:array,opcoes:array}|false` — [line 826](../../../../../gestor/bibliotecas/comunicacao.php#L826)
  Monta o e-mail final (layout, assinatura, variáveis, imagens) e as opções de despacho.
  Parameters:
  - `$params`: Os mesmos de comunicacao_email().
  Returns: false quando o e-mail está desativado.
- `comunicacao_email_montar_envio(array $dados): array{payload:array,opcoes:array}` — [line 1065](../../../../../gestor/bibliotecas/comunicacao.php#L1065)
  Separa o que é persistível (payload, sem credenciais) do contexto efêmero de envio.
  Parameters:
  - `$dados`: Saída intermediária de comunicacao_email_preparar().
- `comunicacao_email_transmitir(array $payload, array $server): array{ok:bool,erro:string,destinatario:string,destinatario_original:?string}` — [line 1118](../../../../../gestor/bibliotecas/comunicacao.php#L1118)
  Transmite um e-mail já montado pelo SMTP.
  Parameters:
  - `$payload`: Payload de comunicacao_email_montar_envio().
  - `$server`: Servidor SMTP (com a senha, nunca persistido).

<!-- c2f:extract:end -->
