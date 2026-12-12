---
title: "Biblioteca comunicacao.php"
label: "E-mail"
description: "Envio de e-mail por SMTP (PHPMailer) com o layout de e-mails do site, destinatários, anexos e imagens embutidas; e a página de impressão."
section: reference
order: 280
sources:
  - gestor/bibliotecas/comunicacao.php
  - gestor/config.php
  - gestor/autenticacoes.exemplo/dominio/.env
verified_at: ea442bea
---

# Biblioteca `comunicacao.php`

Todo e-mail que o Gestor envia (cadastro, recuperação de senha, 2FA, formulários) passa por `comunicacao_email()`, que usa o **PHPMailer** incluído em `gestor/bibliotecas/PHPMailer/`. A biblioteca também tem `comunicacao_impressao()`.

## Configuração

Do `.env` ([variáveis globais](../../concepts/global-variables.md)): `EMAIL_ACTIVE`, `EMAIL_HOST`, `EMAIL_USER`, `EMAIL_PASS`, `EMAIL_PORT`, `EMAIL_SECURE`, `EMAIL_FROM(_NAME)` e `EMAIL_REPLY_TO(_NAME)`. Com `EMAIL_ACTIVE=false`, `comunicacao_email()` não envia e devolve `false`.

> [!WARNING]
> **Só TLS implícito funciona** (SMTPS, normalmente porta **465**). O código testa se a chave `secure` existe, e ela sempre existe: `EMAIL_SECURE=false` não desliga a criptografia, e a porta 587 com STARTTLS falha na conexão. Use `EMAIL_PORT=465` e `EMAIL_SECURE=true`, como no `.env` de exemplo. A autenticação SMTP também é sempre ligada.

## Enviar

```php
gestor_incluir_biblioteca('comunicacao');

$ok = comunicacao_email([
    'destinatarios' => [
        ['email' => 'ana@exemplo.com', 'nome' => 'Ana'],
        ['email' => 'arquivo@exemplo.com', 'tipo' => 'bcc'],
    ],
    'mensagem' => [
        'assunto' => 'Pedido recebido',
        'html' => '<p>Olá, #nome#!</p>',
        'htmlVariaveis' => [['variavel' => '#nome#', 'valor' => htmlspecialchars($nome)]],
        'htmlAssinaturaAutomatica' => true,
        'anexos' => [['caminho' => '/tmp/pedido.pdf', 'nome' => 'pedido.pdf', 'tmpCaminho' => '/tmp/pedido.pdf']],
    ],
]);
```

| Parâmetro | |
|---|---|
| `destinatarios[]` | `email`, `nome` e `tipo` (`cc`, `bcc` ou vazio para o destinatário normal) |
| `mensagem.assunto` / `html` | Assunto e corpo HTML |
| `mensagem.htmlTitulo` | O `<title>` do e-mail (padrão: o assunto) |
| `mensagem.htmlVariaveis` | Lista de `['variavel', 'valor']` trocadas no HTML final (**sem escape**) |
| `mensagem.htmlLayoutID` | Id de um **componente** que substitui o `html` como corpo |
| `mensagem.htmlAssinaturaAutomatica` | Acrescenta o componente `layout-emails-assinatura` |
| `mensagem.htmlCompleto` | HTML pronto: pula o layout |
| `mensagem.anexos[]` | `caminho`, `nome`, `tmpCaminho` (apagado depois do envio) |
| `mensagem.imagens[]` | `caminho`, `cid`, `nome`, `imagemTmpCaminho`: imagens embutidas, referenciadas no HTML por `cid:` |
| `remetente` | `de`, `deNome`, `responderPara`, `responderParaNome`: sobrescrevem o `.env` |
| `servidor` | `hospedeiro`, `usuario`, `senha`, `porta`, `seguro`, `debug`: sobrescrevem o `.env` |
| `EMAIL_TESTS` + `EMAIL_*` | Envio de teste com credenciais passadas na hora, mesmo com o e-mail desligado (é o que o `admin-environment` usa) |

### O layout

Sem `htmlCompleto`, o corpo entra no **layout `layout-emails`**: o CSS dele vai num `<style>`, e os marcadores `<!-- mail#titulo -->`, `<!-- mail#css -->` e `<!-- mail#corpo -->` são trocados. Depois vêm as `htmlVariaveis` e as [variáveis globais](gestor.md) (`@[[…]]@`). Para mudar a cara de todos os e-mails do site, edite esse layout. O texto alternativo (sem HTML) é gerado do HTML final; veja *Fila e redirecionamento de teste*.

## Retorno e erros

Devolve `true` quando a mensagem foi enviada ou aceita na fila para nova tentativa, e `false` quando o e-mail está desligado ou o envio falhou de forma definitiva. O motivo de uma falha vai para `gestor/logs/email-<data>.log` (ou, com `debug`, para a tabela `historico`).

> [!NOTE]
> A senha SMTP não aparece no log: `comunicacao_texto_sem_segredo()` troca a senha por `***` na mensagem de erro, e a configuração do servidor é gravada com os segredos mascarados. `comunicacao_email_transmitir()` não apaga os anexos temporários; quem decide é o despacho, porque uma falha pode voltar para a fila e precisar deles na próxima tentativa.

## Fila e redirecionamento de teste

`comunicacao_email()` não fala direto com o SMTP: `comunicacao_email_preparar()` monta o e-mail final (layout, assinatura, variáveis, imagens) e `comunicacao_email_montar_envio()` separa o que pode ser guardado (o conteúdo, sem credenciais) do que só vale no momento do envio. O resultado vai para `comunicacao_enviar('email', …)`, da fila em `comunicacao-fila.php`. No modo padrão (`COMUNICACAO_MODO=hibrido`), a mensagem sai na hora enquanto o limite por minuto (`COMUNICACAO_RATE_LIMIT`, padrão 30) não é atingido; se o SMTP falhar, fica na fila com novas tentativas (`COMUNICACAO_MAX_TENTATIVAS`, padrão 4). Envios com credenciais passadas na hora (`EMAIL_TESTS`, `servidor`) são sempre imediatos e sem nova tentativa, porque a senha não é guardada. Quem processa a fila é a rotina `comunicacao-fila-processar` do módulo `admin-comunicacao`.

O envio propriamente dito é `comunicacao_email_transmitir()`, que usa `comunicacao_email_servidor()` para obter o servidor SMTP e o remetente (do `.env` ou da personalização do host) e `comunicacao_email_mailer()` para criar o PHPMailer (os testes trocam essa fábrica). O tempo limite da conexão vem de `EMAIL_TIMEOUT` (padrão 15 segundos). O texto alternativo é gerado do HTML final por `comunicacao_html_para_texto()`, que mantém o endereço dos links; a frase genérica só aparece se o HTML estiver vazio. `comunicacao_email_marca()` preenche `#brand_name#`, `#brand_logo#` e `#logo_url#` com o nome do site e o logotipo padrão quando o modelo não os personalizou.

Para testar sem incomodar ninguém, defina `MAIL_REDIRECT_TO` no `.env` com uma caixa de teste. `comunicacao_redirecionamento_destino()` devolve esse endereço quando o redirecionamento vale, e `comunicacao_redirecionar()` troca todos os destinatários (inclusive cópias) por ele, acrescenta ao assunto o prefixo `[TESTE → <destinatários originais>]` e registra os originais no cabeçalho `X-Original-To`. Em produção (`APP_ENV=production`, ou sem `APP_ENV` e sem modo de desenvolvimento), o redirecionamento fica travado, a menos que `MAIL_REDIRECT_ALLOW_PRODUCTION=true`; nesse caso, `comunicacao_redirecionamento_avisar_producao()` registra uma vez por requisição que o valor foi ignorado. `comunicacao_redirecionamento_status()` devolve esse estado completo para o painel.

`comunicacao_email_preview_html()` prepara o HTML para a pré-visualização no painel: troca cada imagem `cid:` conhecida por uma URI `data:` (só PNG, JPEG, GIF e WebP de até 2 MB). O e-mail enviado não muda.

## Impressão

`comunicacao_impressao(['pagina' => $html, 'titulo' => …])` guarda o HTML na sessão (`impressao`) para a página de impressão exibi-lo pronto para imprimir (opção `impressao`, tratada em `gestor/modulos/global.php`; sem dados, mostra o componente `impressao-sem-dados`).

## Funções

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/comunicacao.php` por `c2f docs:extract` — 2 funções. Não edite dentro deste bloco.

- `comunicacao_impressao(array|false $params = false): void` — [linha 50](../../../../../gestor/bibliotecas/comunicacao.php#L50)
  Prepara página para impressão armazenando dados na sessão.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['pagina']`: Conteúdo HTML da página a ser impressa (obrigatório).
  - `$params['titulo']`: Título da página de impressão (opcional).
- `comunicacao_email(array|false $params = false): bool|string` — [linha 137](../../../../../gestor/bibliotecas/comunicacao.php#L137)
  Envia emails via SMTP usando PHPMailer.
  Parâmetros:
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
  Retorno: True se enviado com sucesso, string com erro se falhar, false se email desativado.

<!-- c2f:extract:end -->
