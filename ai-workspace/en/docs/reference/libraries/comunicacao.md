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
verified_at: ea442bea
---

# `comunicacao.php` library

Every e-mail the Gestor sends (sign-up, password recovery, 2FA, forms) goes through `comunicacao_email()`, which uses the **PHPMailer** bundled in `gestor/bibliotecas/PHPMailer/`. The library also has `comunicacao_impressao()`.

## Configuration

From the `.env` ([global variables](../../concepts/global-variables.md)): `EMAIL_ACTIVE`, `EMAIL_HOST`, `EMAIL_USER`, `EMAIL_PASS`, `EMAIL_PORT`, `EMAIL_SECURE`, `EMAIL_FROM(_NAME)` and `EMAIL_REPLY_TO(_NAME)`. With `EMAIL_ACTIVE=false`, `comunicacao_email()` does not send and returns `false`.

> [!WARNING]
> **Only implicit TLS works** (SMTPS, usually port **465**). The code checks whether the `secure` key exists, and it always does: `EMAIL_SECURE=false` does not turn encryption off, and port 587 with STARTTLS fails to connect. Use `EMAIL_PORT=465` and `EMAIL_SECURE=true`, as in the sample `.env`. SMTP authentication is always on too.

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
| `mensagem.anexos[]` | `caminho`, `nome`, `tmpCaminho` (deleted after sending) |
| `mensagem.imagens[]` | `caminho`, `cid`, `nome`, `imagemTmpCaminho`: embedded images, referenced in the HTML with `cid:` |
| `remetente` | `de`, `deNome`, `responderPara`, `responderParaNome`: override the `.env` |
| `servidor` | `hospedeiro`, `usuario`, `senha`, `porta`, `seguro`, `debug`: override the `.env` |
| `EMAIL_TESTS` + `EMAIL_*` | Test send with credentials passed on the spot, even with e-mail turned off (what `admin-environment` uses) |

### The layout

Without `htmlCompleto`, the body goes into the **`layout-emails` layout**: its CSS goes into a `<style>`, and the `<!-- mail#titulo -->`, `<!-- mail#css -->` and `<!-- mail#corpo -->` markers are replaced. Then come the `htmlVariaveis` and the [global variables](gestor.md) (`@[[…]]@`). To change the look of every e-mail of the site, edit that layout. The alternative text (no HTML) is generated from the final HTML; see *Queue and test redirect*.

## Return value and errors

It returns `true` when the message was sent or accepted into the queue for a retry, and `false` when e-mail is off or sending failed for good. The reason for a failure goes to `gestor/logs/email-<date>.log` (or, with `debug`, to the `historico` table).

> [!NOTE]
> The SMTP password does not appear in the log: `comunicacao_texto_sem_segredo()` replaces the password with `***` in the error message, and the server configuration is written with secrets masked. `comunicacao_email_transmitir()` does not delete temporary attachments; the dispatcher decides, because a failure may go back to the queue and need them for the next attempt.

## Queue and test redirect

`comunicacao_email()` does not talk to SMTP directly: `comunicacao_email_preparar()` builds the final e-mail (layout, signature, variables, images) and `comunicacao_email_montar_envio()` separates what can be stored (the content, without credentials) from what only matters at send time. The result goes to `comunicacao_enviar('email', …)`, from the queue in `comunicacao-fila.php`. In the default mode (`COMUNICACAO_MODO=hibrido`), the message goes out right away while the per-minute limit (`COMUNICACAO_RATE_LIMIT`, default 30) is not reached; if SMTP fails, it stays in the queue with retries (`COMUNICACAO_MAX_TENTATIVAS`, default 4). Sends with credentials passed at call time (`EMAIL_TESTS`, `servidor`) are always immediate and never retried, because the password is not stored. The queue is processed by the `comunicacao-fila-processar` routine of the `admin-comunicacao` module.

The actual sending is `comunicacao_email_transmitir()`, which uses `comunicacao_email_servidor()` to get the SMTP server and sender (from `.env` or the host customization) and `comunicacao_email_mailer()` to create the PHPMailer (tests swap that factory). The connection timeout comes from `EMAIL_TIMEOUT` (default 15 seconds). The alternative text is generated from the final HTML by `comunicacao_html_para_texto()`, which keeps link addresses; the generic sentence only shows up if the HTML is empty. `comunicacao_email_marca()` fills `#brand_name#`, `#brand_logo#` and `#logo_url#` with the site name and the default logo when the template did not customize them.

To test without bothering anyone, set `MAIL_REDIRECT_TO` in `.env` to a test mailbox. `comunicacao_redirecionamento_destino()` returns that address when the redirect applies, and `comunicacao_redirecionar()` replaces every recipient (copies included) with it, prefixes the subject with `[TESTE → <original recipients>]` and records the originals in the `X-Original-To` header. In production (`APP_ENV=production`, or no `APP_ENV` and no development mode), the redirect is locked unless `MAIL_REDIRECT_ALLOW_PRODUCTION=true`; in that case `comunicacao_redirecionamento_avisar_producao()` logs once per request that the value was ignored. `comunicacao_redirecionamento_status()` returns that full state for the admin panel.

`comunicacao_email_preview_html()` prepares the HTML for the admin panel preview: it swaps each known `cid:` image for a `data:` URI (PNG, JPEG, GIF and WebP up to 2 MB only). The e-mail that is sent does not change.

## Printing

`comunicacao_impressao(['pagina' => $html, 'titulo' => …])` stores the HTML in the session (`impressao`) for the print page to display it ready to print (the `impressao` option, handled in `gestor/modulos/global.php`; without data, it shows the `impressao-sem-dados` component).

## Functions

<!-- c2f:extract:start -->

Reference generated from `gestor/bibliotecas/comunicacao.php` by `c2f docs:extract` — 2 functions. Do not edit inside this block.

- `comunicacao_impressao(array|false $params = false): void` — [line 50](../../../../../gestor/bibliotecas/comunicacao.php#L50)
  Prepara página para impressão armazenando dados na sessão.
  Parameters:
  - `$params`: Parâmetros da função.
  - `$params['pagina']`: Conteúdo HTML da página a ser impressa (obrigatório).
  - `$params['titulo']`: Título da página de impressão (opcional).
- `comunicacao_email(array|false $params = false): bool|string` — [line 137](../../../../../gestor/bibliotecas/comunicacao.php#L137)
  Envia emails via SMTP usando PHPMailer.
  Parameters:
  - `$params`: Parâmetros da função.
  - `$params['hostPersonalizacao']`: Permite configuração via módulo Comunicação (opcional).
  - `$params['id_hosts']`: ID do host para comunicação (opcional).
  - `$params['servidor']`: ['porta'] Porta SMTP (opcional).
  - `$params['remetente']`: ['responderParaNome'] Nome para respostas (opcional).
  - `$params['destinatarios']`: []['tipo'] Tipo: 'cc' ou 'bcc' (opcional, padrão TO).
  - `$params['mensagem']`: ['anexos'] Arquivos anexos (opcional).
  - `$params['EMAIL_TESTS']`: Modo teste com configs em runtime (opcional).
  - `$params['EMAIL_DEBUG']`: Debug em modo teste (opcional).
  - `$params['EMAIL_HOST']`: Host SMTP em modo teste (opcional).
  - `$params['EMAIL_USER']`: Usuário SMTP em modo teste (opcional).
  - `$params['EMAIL_PASS']`: Senha SMTP em modo teste (opcional).
  - `$params['EMAIL_SECURE']`: SSL em modo teste (opcional).
  - `$params['EMAIL_PORT']`: Porta em modo teste (opcional).
  - `$params['EMAIL_FROM']`: Email origem em modo teste (opcional).
  - `$params['EMAIL_FROM_NAME']`: Nome origem em modo teste (opcional).
  - `$params['EMAIL_REPLY_TO']`: Email resposta em modo teste (opcional).
  - `$params['EMAIL_REPLY_TO_NAME']`: Nome resposta em modo teste (opcional).
  Returns: True se enviado com sucesso, string com erro se falhar, false se email desativado.

<!-- c2f:extract:end -->
