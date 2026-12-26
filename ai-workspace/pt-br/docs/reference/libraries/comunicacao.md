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
verified_at: f97cabd5
---

# Biblioteca `comunicacao.php`

Todo e-mail que o Gestor envia (cadastro, recuperação de senha, 2FA, formulários) passa por `comunicacao_email()`, que usa o **PHPMailer** incluído em `gestor/bibliotecas/PHPMailer/`. A biblioteca também tem `comunicacao_impressao()`.

## Configuração

Do `.env` ([variáveis globais](../../concepts/global-variables.md)): `EMAIL_ACTIVE`, `EMAIL_HOST`, `EMAIL_USER`, `EMAIL_PASS`, `EMAIL_PORT`, `EMAIL_SECURE`, `EMAIL_FROM(_NAME)` e `EMAIL_REPLY_TO(_NAME)`. Com `EMAIL_ACTIVE=false`, `comunicacao_email()` não envia e devolve `false`.

### Segurança da conexão

`EMAIL_SECURE` escolhe o modo, e `EMAIL_PORT` a porta. Maiúsculas e espaços nas pontas não importam.

| `EMAIL_SECURE` | Conexão | Porta sem `EMAIL_PORT` |
|---|---|---|
| `ssl`, `smtps`, `true` | SMTPS (TLS implícito) | 465 |
| `tls`, `starttls` | STARTTLS obrigatório: sem ele no servidor, o envio falha | 587 |
| `none` | Sem criptografia, nem se o servidor oferecer STARTTLS. **Só para desenvolvimento** | 25 |
| `false`, `0`, `no`, `off` (legado) | SMTPS na porta 465; nas demais, STARTTLS apenas se o servidor oferecer | 587 |
| vazio ou ausente | SMTPS, como nas versões anteriores | 587 (defina `EMAIL_PORT=465`) |
| qualquer outro valor | SMTPS; nunca cai para texto puro | 465 |

As combinações usuais são `EMAIL_PORT=465` com `EMAIL_SECURE=true` (como no `.env` de exemplo) ou `ssl`, e `EMAIL_PORT=587` com `EMAIL_SECURE=tls`. Com `tls` ou `none` na porta 465, a biblioteca usa SMTPS e registra um aviso no log, porque essa porta exige TLS implícito.

A mesma regra vale para o `.env`, a personalização por host, o parâmetro `servidor.seguro` e o envio de teste. O certificado do servidor é sempre verificado, e a autenticação SMTP é sempre ligada.

> [!WARNING]
> Em produção (`APP_ENV=production`, ou sem `APP_ENV` e sem modo de desenvolvimento), `EMAIL_SECURE=none` é recusado antes de abrir a conexão, para a senha não sair em texto puro. O valor legado `false` não tem essa trava: numa porta diferente de 465, se o servidor não oferecer STARTTLS, a senha segue sem criptografia. Prefira `tls` ou `ssl`.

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
| `mensagem.anexos[]` | `caminho`, `nome`, `tmpCaminho` (arquivo temporário, apagado pela biblioteca; veja *Arquivos temporários*) |
| `mensagem.imagens[]` | `caminho`, `cid`, `nome`, `imagemTmpCaminho`: imagens embutidas, referenciadas no HTML por `cid:` |
| `remetente` | `de`, `deNome`, `responderPara`, `responderParaNome`: sobrescrevem o `.env` |
| `servidor` | `hospedeiro`, `usuario`, `senha`, `porta`, `seguro` (`true`, `ssl`, `tls` ou `none`; falso mantém o modo configurado), `debug`: sobrescrevem o `.env` |
| `EMAIL_TESTS` + `EMAIL_*` | Envio de teste com credenciais passadas na hora, mesmo com o e-mail desligado (é o que o `admin-environment` usa) |

### O layout

Sem `htmlCompleto`, o corpo entra no **layout `layout-emails`**: o CSS dele vai num `<style>`, e os marcadores `<!-- mail#titulo -->`, `<!-- mail#css -->` e `<!-- mail#corpo -->` são trocados. Depois vêm as `htmlVariaveis` e as [variáveis globais](gestor.md) (`@[[…]]@`). Para mudar a cara de todos os e-mails do site, edite esse layout. O texto alternativo (sem HTML) é gerado do HTML final; veja *Fila e redirecionamento de teste*.

## Retorno e erros

Devolve `true` quando a mensagem foi enviada ou aceita na fila para nova tentativa, e `false` quando o e-mail está desligado ou o envio falhou de forma definitiva. O motivo de uma falha vai para `gestor/logs/email-<data>.log` (ou, com `debug`, para a tabela `historico`).

> [!NOTE]
> A senha SMTP não aparece no log: `comunicacao_texto_sem_segredo()` troca a senha por `***` na mensagem de erro, e a configuração do servidor é gravada com os segredos mascarados.

### Arquivos temporários

Os arquivos de `tmpCaminho` e `imagemTmpCaminho` são apagados quando:

- o envio dá certo;
- a última tentativa de envio falha, também quando o PHPMailer lança exceção;
- a mensagem não pode ser registrada na fila;
- a mensagem pendente é cancelada.

Enquanto a mensagem está na fila, eles ficam no disco, porque o próximo envio precisa deles.

> [!NOTE]
> Limitação conhecida: em três casos a biblioteca não apaga os temporários, e quem os criou precisa limpá-los.
>
> - **E-mail desativado** (`EMAIL_ACTIVE=false`): `comunicacao_email()` devolve `false` antes de tratar os anexos.
> - **`chave_idempotencia` repetida:** a chamada é reconhecida como duplicata e os arquivos dela não são apagados. Se o caminho for o mesmo da primeira mensagem, ela ainda pode precisar do arquivo.
> - **Envio interrompido na última tentativa:** se o processo cai no meio do envio, a rotina da fila marca a mensagem como `falhou` quando a reserva expira, sem apagar os arquivos.

## Fila e redirecionamento de teste

`comunicacao_email()` não fala direto com o SMTP: `comunicacao_email_preparar()` monta o e-mail final (layout, assinatura, variáveis, imagens) e `comunicacao_email_montar_envio()` separa o que pode ser guardado (o conteúdo, sem credenciais) do que só vale no momento do envio. O resultado vai para `comunicacao_enviar('email', …)`, da fila em `comunicacao-fila.php`. No modo padrão (`COMUNICACAO_MODO=hibrido`), a mensagem sai na hora enquanto o limite por minuto (`COMUNICACAO_RATE_LIMIT`, padrão 30) não é atingido; se o SMTP falhar, fica na fila com novas tentativas (`COMUNICACAO_MAX_TENTATIVAS`, padrão 4). Envios com credenciais passadas na hora (`EMAIL_TESTS`, `servidor`) são sempre imediatos e sem nova tentativa, porque a senha não é guardada. Quem processa a fila é a rotina `comunicacao-fila-processar` do módulo `admin-comunicacao`.

O envio propriamente dito é `comunicacao_email_transmitir()`, que usa `comunicacao_email_servidor()` para obter o servidor SMTP e o remetente (do `.env` ou da personalização do host) e `comunicacao_email_mailer()` para criar o PHPMailer (os testes trocam essa fábrica). O tempo limite da conexão vem de `EMAIL_TIMEOUT` (padrão 15 segundos). O texto alternativo é gerado do HTML final por `comunicacao_html_para_texto()`, que mantém o endereço dos links; a frase genérica só aparece se o HTML estiver vazio. `comunicacao_email_marca()` preenche `#brand_name#`, `#brand_logo#` e `#logo_url#` com o nome do site e o logotipo padrão quando o modelo não os personalizou.

Para testar sem incomodar ninguém, defina `MAIL_REDIRECT_TO` no `.env` com uma caixa de teste. `comunicacao_redirecionamento_destino()` devolve esse endereço quando o redirecionamento vale, e `comunicacao_redirecionar()` troca todos os destinatários (inclusive cópias) por ele, acrescenta ao assunto o prefixo `[TESTE → <destinatários originais>]` e registra os originais no cabeçalho `X-Original-To`. Em produção (`APP_ENV=production`, ou sem `APP_ENV` e sem modo de desenvolvimento), o redirecionamento fica travado, a menos que `MAIL_REDIRECT_ALLOW_PRODUCTION=true`; nesse caso, `comunicacao_redirecionamento_avisar_producao()` registra uma vez por requisição que o valor foi ignorado. `comunicacao_redirecionamento_status()` devolve esse estado completo para o painel.

`comunicacao_email_preview_html()` prepara o HTML para a pré-visualização no painel: troca cada imagem `cid:` conhecida por uma URI `data:` (só PNG, JPEG, GIF e WebP de até 2 MB). O e-mail enviado não muda.

## Impressão

`comunicacao_impressao(['pagina' => $html, 'titulo' => …])` guarda o HTML na sessão (`impressao`) para a página de impressão exibi-lo pronto para imprimir (opção `impressao`, tratada em `gestor/modulos/global.php`; sem dados, mostra o componente `impressao-sem-dados`).

## Funções

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/comunicacao.php` por `c2f docs:extract` — 33 funções. Não edite dentro deste bloco.

- `comunicacao_redirecionamento_destino(bool $avisar = true): string` — [linha 58](../../../../../gestor/bibliotecas/comunicacao.php#L58)
  Endereço de redirecionamento de teste em vigor, ou '' quando inativo.
  Parâmetros:
  - `$avisar`: Registrar o aviso de produção (uma vez por requisição).
- `comunicacao_redirecionamento_status(): array{configurado:string,valido:bool,ativo:bool,bloqueado:bool,recusado:bool,travado:bool,ambiente:string}` — [linha 80](../../../../../gestor/bibliotecas/comunicacao.php#L80)
  Estado do redirecionamento para o painel e para o envio.
- `comunicacao_redirecionamento_disco()` — [linha 94](../../../../../gestor/bibliotecas/comunicacao.php#L94)
  O `.env` em disco com o que o processo define por fora dele, que vence o arquivo como no Dotenv.
- `comunicacao_redirecionamento_variaveis()` — [linha 105](../../../../../gestor/bibliotecas/comunicacao.php#L105)
  Chaves do redirecionamento definidas no servidor. O Dotenv do Core não usa `putenv`, então `getenv()` só vê as de fora.
- `comunicacao_redirecionamento_ultima(array|null $marca = null): string` — [linha 121](../../../../../gestor/bibliotecas/comunicacao.php#L121)
  Última caixa de teste que esteve em vigor, para as mensagens de teste que ficaram na fila com o redirecionamento desligado. As telas a guardam em `MAIL_REDIRECT_TO_LAST` a cada mudança.
  Parâmetros:
  - `$marca`: Marca da mensagem. Se ela foi registrada com outra caixa que o registro já não conhecia, o
  Retorno: '' quando não há caixa confiável: a mensagem fica retida.
- `comunicacao_redirecionamento_caixa()` — [linha 136](../../../../../gestor/bibliotecas/comunicacao.php#L136)
  Caixa que recebe agora as mensagens de teste da fila; '' quando elas ficam retidas.
- `comunicacao_redirecionamento_calcular($destino, $ambiente, $permitirProducao, $interpola)` — [linha 143](../../../../../gestor/bibliotecas/comunicacao.php#L143)
  Regra única do redirecionamento. Função PURA.
- `comunicacao_redirecionamento_do_env($env, $interpola = false)` — [linha 164](../../../../../gestor/bibliotecas/comunicacao.php#L164)
  O mesmo estado a partir de valores do `.env`, com o ambiente resolvido como em `config.php`. Função PURA.
- `comunicacao_redirecionamento_protege($status)` — [linha 173](../../../../../gestor/bibliotecas/comunicacao.php#L173)
  Neste estado nenhum e-mail chega ao destinatário real? Função PURA.
- `comunicacao_redirecionamento_marcar(array $payload)` — [linha 186](../../../../../gestor/bibliotecas/comunicacao.php#L186)
  Marca gravada no `payload_json` ao registrar cada e-mail (REQ-407).
  Parâmetros:
  - `$payload`: Uma marca de teste já presente (reenvio) é mantida.
- `comunicacao_redirecionamento_marca($payload)` — [linha 202](../../../../../gestor/bibliotecas/comunicacao.php#L202)
  Marca do payload, ou null quando a mensagem é anterior a ela.
- `comunicacao_redirecionamento_efetivo($payload): string|null|false` — [linha 212](../../../../../gestor/bibliotecas/comunicacao.php#L212)
  Para onde este e-mail vai agora.
  Retorno: Caixa de teste; '' = destinatários reais; null = recusar (é teste e não há caixa confiável).
- `comunicacao_redirecionamento_avaliar(array $data, string $confirmacao = ''): array{ok:bool,tipo:string,gravar:array,code?:string,de?:string,para?:string,caixa?:string,impacto?:array,confirmacao?:string}` — [linha 237](../../../../../gestor/bibliotecas/comunicacao.php#L237)
  A mudança pedida no `.env` mexe no redirecionamento? Diz o tipo, o impacto na fila e se pode seguir (REQ-407).
  Parâmetros:
  - `$data`: Chaves que o salvamento vai gravar.
  - `$confirmacao`: Valor devolvido em `confirmacao` na recusa anterior.
- `comunicacao_redirecionamento_texto($avaliacao)` — [linha 278](../../../../../gestor/bibliotecas/comunicacao.php#L278)
  Texto da pergunta ou da recusa de `comunicacao_redirecionamento_avaliar()`, das variáveis do Ambiente.
- `comunicacao_redirecionamento_auditar($avaliacao, $operador)` — [linha 302](../../../../../gestor/bibliotecas/comunicacao.php#L302)
  Registra a mudança sem endereço de e-mail.
- `comunicacao_redirecionamento_avisar_producao($destino)` — [linha 311](../../../../../gestor/bibliotecas/comunicacao.php#L311)
  Aviso único por requisição: MAIL_REDIRECT_TO preenchido em produção foi ignorado.
- `comunicacao_redirecionar(array $recipients, string $subject, string $destino): array{recipients:array,subject:string,originais:array,destinatario_original:string}` — [linha 329](../../../../../gestor/bibliotecas/comunicacao.php#L329)
  Troca TO/CC/BCC por um único destinatário de teste.
  Parâmetros:
  - `$recipients`: Destinatários no formato de comunicacao_email().
  - `$subject`: Assunto original.
  - `$destino`: Caixa de teste.
- `comunicacao_html_para_texto($html)` — [linha 364](../../../../../gestor/bibliotecas/comunicacao.php#L364)
  Texto puro legível a partir do HTML final do e-mail (AltBody).
- `comunicacao_email_preview_html(string $html, array $embeddedImgs = Array()): string` — [linha 406](../../../../../gestor/bibliotecas/comunicacao.php#L406)
  HTML do e-mail pronto para preview em iframe (admin-comunicacao).
  Parâmetros:
  - `$html`: Corpo do e-mail como enviado.
  - `$embeddedImgs`: Lista de imagens (`cid`, `caminho`, `imagemTmpCaminho`).
- `comunicacao_texto_sem_segredo($texto, $server)` — [linha 443](../../../../../gestor/bibliotecas/comunicacao.php#L443)
  Remove a senha SMTP de qualquer texto (mensagens de erro do PHPMailer, por exemplo), também no base64 do AUTH LOGIN e PLAIN.
- `comunicacao_smtp_debug_mascarar(mixed $linha, array $server = Array()): string` — [linha 463](../../../../../gestor/bibliotecas/comunicacao.php#L463)
  REQ-353 C-LOG-001: mascara uma linha do debug SMTP antes de gravá-la. Função PURA.
  Parâmetros:
  - `$linha`: Linha emitida pelo PHPMailer.
  - `$server`: Configuração do servidor (para a senha).
- `comunicacao_email_mailer()` — [linha 471](../../../../../gestor/bibliotecas/comunicacao.php#L471)
  Instância do PHPMailer. Os testes injetam uma fábrica em `$_GESTOR['comunicacao-mailer-factory']`.
- `comunicacao_impressao(array|false $params = false): void` — [linha 496](../../../../../gestor/bibliotecas/comunicacao.php#L496)
  Prepara página para impressão armazenando dados na sessão.
  Parâmetros:
  - `$params`: Parâmetros da função.
  - `$params['pagina']`: Conteúdo HTML da página a ser impressa (obrigatório).
  - `$params['titulo']`: Título da página de impressão (opcional).
- `comunicacao_email_marca($html)` — [linha 519](../../../../../gestor/bibliotecas/comunicacao.php#L519)
  Fallback corporativo antes de resolver imagens, preservando valores já personalizados.
- `comunicacao_email_servidor(int|null $id_hosts = null, bool $hostPersonalizacao = false): array{server:array,sender:array,htmlAssinatura:?string}` — [linha 541](../../../../../gestor/bibliotecas/comunicacao.php#L541)
  Servidor SMTP e remetente padrão: `.env` e, quando pedido, a personalização do host.
- `comunicacao_email_seguranca_resolver(mixed $valor, int|string|null $porta = null): array{modo:string,secure:string,autoTLS:bool,port:int,aviso:string}` — [linha 649](../../../../../gestor/bibliotecas/comunicacao.php#L649)
  BL-020: traduz EMAIL_SECURE (e a porta, quando informada) em modo de transporte do PHPMailer.
  Parâmetros:
  - `$valor`: Valor bruto de EMAIL_SECURE (string, bool ou null).
  - `$porta`: Porta explícita; null/'' usa a padrão do modo.
- `comunicacao_email_seguranca_aplicar(array $server): array` — [linha 700](../../../../../gestor/bibliotecas/comunicacao.php#L700)
  BL-020: recalcula secure/autoTLS/port a partir de `secure_modo` e `port_explicita` do servidor. Sem `secure_modo`, mantém o comportamento anterior (SMTPS).
- `comunicacao_email_ambiente_producao()` — [linha 721](../../../../../gestor/bibliotecas/comunicacao.php#L721)
  A instalação está em produção (mesma regra do redirecionamento de teste, REQ-304)?
- `comunicacao_email_seguranca_log($mensagem)` — [linha 727](../../../../../gestor/bibliotecas/comunicacao.php#L727)
  Aviso de transporte SMTP no log de e-mail, uma vez por mensagem distinta na requisição.
- `comunicacao_email(array|false $params = false): bool` — [linha 807](../../../../../gestor/bibliotecas/comunicacao.php#L807)
  Envia emails via SMTP usando PHPMailer.
  Parâmetros:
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
  Retorno: True quando enviado ou aceito na fila para nova tentativa; false se o e-mail
- `comunicacao_email_preparar(array|false $params = false): array{payload:array,opcoes:array}|false` — [linha 826](../../../../../gestor/bibliotecas/comunicacao.php#L826)
  Monta o e-mail final (layout, assinatura, variáveis, imagens) e as opções de despacho.
  Parâmetros:
  - `$params`: Os mesmos de comunicacao_email().
  Retorno: false quando o e-mail está desativado.
- `comunicacao_email_montar_envio(array $dados): array{payload:array,opcoes:array}` — [linha 1065](../../../../../gestor/bibliotecas/comunicacao.php#L1065)
  Separa o que é persistível (payload, sem credenciais) do contexto efêmero de envio.
  Parâmetros:
  - `$dados`: Saída intermediária de comunicacao_email_preparar().
- `comunicacao_email_transmitir(array $payload, array $server): array{ok:bool,erro:string,destinatario:string,destinatario_original:?string}` — [linha 1118](../../../../../gestor/bibliotecas/comunicacao.php#L1118)
  Transmite um e-mail já montado pelo SMTP.
  Parâmetros:
  - `$payload`: Payload de comunicacao_email_montar_envio().
  - `$server`: Servidor SMTP (com a senha, nunca persistido).

<!-- c2f:extract:end -->
