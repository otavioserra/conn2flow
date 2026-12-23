---
id: "BATCH-388"
req: "REQ-378"
title: "Proteger segredos no Ambiente"
status: "in-progress"
date: "2026-12-21"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-388 — REQ-378: segredos do Ambiente (dono A, servidor)

- [x] Inventário, leitura sem valor, troca, limpeza, rotação JWT, testes de conexão, auditoria, semente da operação e testes.
- [ ] Tela (dono B): campos vazios com estado, limpeza explícita, reautenticação, textos.
- [ ] Revisão independente, prova nos Labs e homologação humana.

## 1. Inventário (nomes de chaves, nunca valores)

`AE` = `gestor/modulos/admin-environment/admin-environment.php`. `AS` = `gestor/bibliotecas/ambiente-segredos.php`. Números de linha de 21/12/2026.

| Chave | Campo | Classe | Leitura na tela | Gravação | Teste de conexão |
| --- | --- | --- | --- | --- | --- |
| `EMAIL_PASS` | `email_pass` | privada | só estado, AE:1283 | AE:1505 (`salvar`) | AE:1906 |
| `TURNSTILE_SECRET_KEY` | `turnstile_secret_key` | privada | só estado | AE:1505 | AE:1830 |
| `USUARIO_RECAPTCHA_SERVER` | `usuario_recaptcha_server` | privada | só estado | AE:1505 | AE:1850 |
| `USUARIO_RECAPTCHA_V2_SERVER` | `usuario_recaptcha_v2_server` | privada | só estado | AE:1505 | AE:1878 |
| `PAYPAL_SECRET` | `paypal_secret` | privada | só estado | AE:1505 | AE:1962 |
| `OAUTH_GOOGLE_CLIENT_SECRET` | `oauth_google_client_secret` | privada | só estado | AE:1505 e teste aprovado, AE:1771 | AE:1771 |
| `OAUTH_META_APP_SECRET` | `oauth_meta_app_secret` | privada | só estado | AE:1505 e teste aprovado, AE:1771 | AE:1771 |
| chaves JWT (`variaveis`, `sistema/jwt_keys`) | nenhum | privada | nunca lidas pela tela | AE:2023 (`rotacionar-jwt`); devolve só o `key_id`, público | não há |
| `SITE_RESTRICTED_BYPASS_SALT` | nenhum | privada, gerada no servidor | nunca | AE:2126 (`navegador-revogar-todos`) | não há |
| `EMAIL_HOST/PORT/USER/SECURE/FROM...`, `PAYPAL_CLIENT_ID/MODE/WEBHOOK_ID`, `OAUTH_*_CLIENT_ID/APP_ID`, `TURNSTILE_SITE_KEY`, `USUARIO_RECAPTCHA(_V2)_SITE` | idem | identificador ou destino, não é segredo | valor | AE:1505 | identidade comparada |
| `DB_PASSWORD`, `OPENSSL_PASSWORD`, `USUARIO_HASH_PASSWORD`, `MODULO_DISTRIBUIDO_SECRET` | nenhum | privada | o módulo não lê nem mostra | recusadas em `segredos_limpar[]` | não há |
| API / IA | só `AUTH_API_ALLOWED_PROFILES` | não é segredo | valor | AE:1505 | não há; chaves de IA não passam por este módulo |

## 2. Protocolo (contrato com a tela)

Tudo em `POST` com CSRF, respostas do `salvar` com `Cache-Control: no-store`.

1. Campo de segredo **vazio** (ou só espaços) preserva. Ausente também.
2. Campo **preenchido** troca. Vale mesmo que o texto seja igual ao gravado: distinguir revelaria o segredo por tentativa.
3. **Limpar**: `segredos_limpar[]` com a chave do `.env` (ex.: `PAYPAL_SECRET`). Só as sete chaves da tabela.
4. Trocar e limpar a mesma chave: `SEGREDO_CONFLITO`. Caractere de controle, mais de 4096 bytes, formato errado ou chave fora da lista: `SEGREDO_INVALIDO`.
5. Trocar, limpar e rotacionar JWT exigem a operação `gerenciar-segredos-ambiente` e `usuario_reautenticar()` (`reautenticacao_senha`, só quando pedida). Na recusa nada é gravado, nem a parte comum. A tela repete o mesmo pedido com a senha.
6. **Mudar `EMAIL_HOST`, `EMAIL_PORT` ou `EMAIL_SECURE` com senha SMTP gravada pede a mesma autorização** (AE:830). Sem isso, salvar outro host e testar em seguida entregaria a senha a ele. Decisão do executor, a confirmar pelo arquiteto: é a única exceção ao "salvamento comum sem reautenticação".
7. Sucesso do `salvar` traz `secrets`: `{campo: 'configurado'|'nao-configurado'}`, para atualizar a tela.
8. Teste com campo vazio usa o segredo gravado, só se destino e identidade forem iguais aos salvos. Diferente ou ausente: `SEGREDO_OBRIGATORIO`. Teste com valor digitado não o grava, exceto OAuth, que grava ao ser aprovado e por isso pede operação e reautenticação antes de sair da máquina.

Erro: `{status:'error', code, message, fields?}`; `fields` traz ids de campos.

| `code` | HTTP | Quando |
| --- | --- | --- |
| `METHOD_NOT_ALLOWED` | 405 | não é POST (`salvar` por GET é barrado antes, no início do módulo) |
| `FORBIDDEN` | 403 | operação não cadastrada ou não concedida |
| `REAUTH_REQUIRED` / `REAUTH_INVALID` / `REAUTH_BLOCKED` / `REAUTH_UNAVAILABLE` | 403 | o mesmo do convite (REQ-385) |
| `SEGREDO_CONFLITO` / `SEGREDO_INVALIDO` / `SEGREDO_OBRIGATORIO` | 422 | acima |
| `ENV_WRITE_FAILED` | 200 | falha ao gravar; arquivo intacto |

## 3. Lista para o dono B

**Marcadores** (`<campo>` com hífens: `email-pass`, `turnstile-secret-key`, `usuario-recaptcha-server`, `usuario-recaptcha-v2-server`, `paypal-secret`, `oauth-google-client-secret`, `oauth-meta-app-secret`):

- `#<campo>#`: já sai vazio. Pode sair do HTML; manter não quebra.
- `#segredo-<campo>-estado#`: `configurado` ou `nao-configurado`, para `data-estado`.
- `#segredo-<campo>-texto#`: texto do estado, já escapado.

**HTML**: manter os `id` e `name` dos sete campos; `type="password"`, `value=""`, `autocomplete="new-password"` (preenchimento automático do navegador contaria como troca). Controle "Limpar" por campo, só com `configurado`, com confirmação, desfazer antes de salvar e campo desabilitado enquanto marcado.

**JS**:

- `salvar`: enviar os campos como estão e `segredos_limpar` como lista. Depois do sucesso, esvaziar campos e marcas e aplicar `secrets`.
- Tratar 403 e 422 em `error:`, lendo `responseJSON.code`, `message` e `fields` (foco no primeiro). Em `REAUTH_REQUIRED` e `REAUTH_INVALID`, pedir a senha e repetir o pedido com `reautenticacao_senha`, em `salvar`, `testar-oauth` e `rotacionar-jwt`. Em `REAUTH_BLOCKED` a sessão acabou.
- Retirar as travas do cliente que exigem segredo preenchido: Turnstile (~20), reCAPTCHA v3 (~625) e v2 (~753), PayPal e OAuth.
- Enviar a identidade nos testes: `turnstile_site_key` em `testar-turnstile`; `site_key` em `testar-recaptcha` e `testar-recaptcha-v2`. Sem ela, campo vazio dá `SEGREDO_OBRIGATORIO`. E-mail, PayPal e OAuth já enviam o necessário.
- `testar-email` com `email_debug=true` responde texto puro, mas as recusas vêm em JSON com 422.
- OAuth: mudar só o segredo digitado também volta o estado para "não testado", como hoje.

**Variáveis** (módulo `admin-environment`; enquanto faltarem, a mensagem cai em `msg-access-denied` ou `save-error`):

| id | PT-BR | EN |
| --- | --- | --- |
| `secrets-state-configured` | Configurado | Configured |
| `secrets-state-missing` | Não configurado | Not configured |
| `secrets-error-forbidden` | Você não tem permissão para trocar, limpar ou rotacionar segredos. Nada foi salvo. | You are not allowed to replace, clear or rotate secrets. Nothing was saved. |
| `secrets-error-reauth-required` | Confirme sua senha para continuar. Nada foi salvo ainda. | Confirm your password to continue. Nothing has been saved yet. |
| `secrets-error-reauth-invalid` | Senha incorreta. Tente novamente. | Incorrect password. Try again. |
| `secrets-error-reauth-blocked` | Muitas tentativas incorretas. Sua sessão foi encerrada; entre novamente. | Too many incorrect attempts. Your session has ended; sign in again. |
| `secrets-error-reauth-unavailable` | Sua conta não tem senha local. Defina uma no seu perfil para continuar. | Your account has no local password. Set one in your profile to continue. |
| `secrets-error-conflict` | Escolha entre trocar e limpar o mesmo segredo. Nada foi salvo. | Choose either replacing or clearing the same secret. Nothing was saved. |
| `secrets-error-invalid` | O valor informado para o segredo não é válido. Nada foi salvo. | The secret value provided is not valid. Nothing was saved. |
| `secrets-error-required` | Os dados de conexão são diferentes dos salvos. Digite o segredo para testar. | The connection details differ from the saved ones. Enter the secret to test. |
| `secrets-field-placeholder` | Deixe vazio para manter o atual | Leave blank to keep the current one |
| `secrets-clear-button` | Limpar | Clear |
| `secrets-clear-undo` | Desfazer limpeza | Undo clear |
| `secrets-clear-confirm` | Limpar este segredo ao salvar? O recurso que depende dele deixa de funcionar. | Clear this secret on save? The feature that depends on it will stop working. |

As quatro últimas são sugestão de tela; o servidor só lê `secrets-state-*` e `secrets-error-*`.

**Controles do OAuth antigo (REQ-375, corte confirmado)**: retirar do HTML e do JS (`auth_api_*`, ~474 a 478) os cinco controles `auth_api_method_password_active`, `auth_api_method_email_active`, `auth_api_2fa_required`, `auth_api_2fa_method_app`, `auth_api_2fa_method_email`, seus marcadores `#auth-api-...-checked#` e variáveis sem uso. Manter `#auth-api-profiles#` e `auth_api_allowed_profiles`. O PHP já não lê nem grava essas chaves, funciona com e sem os marcadores e não as apaga do `.env`. Até a tela sair, os controles aparecem desligados e sem efeito.

**Depois do bloco**: regenerar derivados e `cli/demo-wasm.allowlist`, que precisa de `bibliotecas/ambiente-segredos.php` e do novo hash de `admin-environment.php`.

## 4. Outras mudanças no servidor

- `testar-paypal` deixou de usar `paypal_autenticar()`, que gravava o access token do teste em `variaveis` (onde os pagamentos o usariam) e a resposta bruta no log. Agora só consulta o PayPal. Biblioteca e pagamentos intactos.
- `rotacionar-jwt` confere no banco se a chave nova foi gravada antes de anunciar sucesso.
- Auditoria em `logs/ambiente-segredos-*.log`: ação (`trocou`, `limpou`, `rotacionou` ou `falhou-ao-gravar:...`), chave e operador.
- `admin_environment_env_write()` já era atômica (trava, temporário na mesma pasta, `rename`). Mantida.

## 5. Evidências

- `tests/Integration/AmbienteSegredosReq378IntegracaoTest.php`: 12 testes por HTTP no roteador real, com `.env` e SQLite descartáveis, servidor SMTP falso e proxy HTTPS falso (certificado próprio) que gravam o que recebem. Cada teste procura os valores sintéticos em todas as respostas e cabeçalhos, logs e banco (inclusive o histórico de e-mail).
- `tests/Unit/PHP/AmbienteSegredosReq378Test.php`: 4 testes. Campo de senha com valor inicial fora do catálogo reprova.
- Prova negativa em cópia descartável: 19 proteções retiradas uma a uma, 19 reprovações. Duas exigiram ajuste antes: uma alteração não removia a proteção real (aspas no `.env`) e a busca por vazamento não via o valor codificado em JSON.

```bash
php vendor/bin/phpunit tests/Unit/PHP/AmbienteSegredosReq378Test.php tests/Integration/AmbienteSegredosReq378IntegracaoTest.php
```

## 6. Pendências e riscos

- Nada foi publicado em Lab; MariaDB e navegador não foram provados.
- `paypal-access-token` e `paypal-token-data` continuam em `variaveis` (módulo `admin-environment`), gravados pelo fluxo de pagamento, e podem aparecer em telas que listem variáveis. Fora deste escopo.
- Em instalações existentes, até a semente chegar ao banco, trocar segredo responde `FORBIDDEN`; o salvamento comum segue.

## 7. Tela (dono B, 21/12/2026, Sonnet 5.6)

- [x] Sete campos vazios, `autocomplete="new-password"`, selo, ajuda, **Limpar** com confirmação e desfazer. Um campo só entra no pedido com `input` de `inputType` (digitar, colar, arrastar); preenchimento automático e `insertReplacementText` são ignorados e avisados.
- [x] `salvar`, `testar-oauth` e `rotacionar-jwt` abrem o diálogo de senha e repetem o mesmo pedido; o motivo muda entre segredo, destino SMTP e JWT. Erro preserva o digitado; `fields` marca, abre a aba e leva o foco.
- [x] O diálogo do convite (ids `signup-invite-reauth*`) foi reaproveitado e movido para fora das abas e do cartão, que some sem a operação do convite.
- [x] Testes enviam `turnstile_site_key` e `site_key`; recusas JSON do e-mail em depuração são tratadas.
- [x] Controles do OAuth antigo e suas variáveis de autoria retirados (registros do banco intactos).
- [x] Dica e `aria-label` em todos os botões da tela (inclui os do convite, que reprovavam `Req365`/`Req243`). Limiares do `Req369` ajustados aos cinco controles retirados.
- [ ] Revisão independente, Labs, MariaDB, leitor de tela real e homologação humana.

Ajustes em testes existentes: `admin-environment-oauth-test-req322` (segredo agora digitado), `admin-environment-convite-req385` (diálogo fora da seção), `Req369LogoIconeFaviconTest` (contagens).

```bash
npx vitest run
php vendor/bin/phpunit --filter 'AmbienteSegredosReq378|AdminEnvironment|Req385|Req369|Req243|Req365|TailwindRecursos'
npx playwright test tests/E2E/req378-segredos.spec.js tests/E2E/req385-convite.spec.js --workers=1
```

O E2E de segredos usa `tests/Fixtures/SegredosHttpIsoladoServir.php` (SMTP e provedores falsos). Scripts de CAPTCHA são substituídos no navegador.

## 7. Correções da revisão independente (servidor, 21/12/2026)

As linhas do inventário (seção 1) são de antes destas correções; valem os nomes das funções.

- **A1, segredo pela Comunicação.** `gestor/bibliotecas/ambiente-env.php` é o escritor único do `.env` para `admin-environment` e `admin-comunicacao`: escape de `\` e `$`, trava, `rename` atômico e permissões mantidas. As duas telas recusam `$`, `{` e `}` em `mail_redirect_to`. Isso também resolve B2.
- **`.env` que já tem a interpolação.** O endereço sai vazio nas duas telas, com o aviso de que não é um e-mail válido. Salvar com o campo vazio apaga o valor. Isso vale também para quem escreveu `${CHAVE}` à mão nesse campo. No histórico da Comunicação, os segredos conhecidos com 6 caracteres ou mais saem como `***`.
- **M1, token do PayPal.** Mudar `PAYPAL_CLIENT_ID`, `PAYPAL_SECRET` ou `PAYPAL_MODE` esvazia `paypal-access-token`, `paypal-token-expires-at` e `paypal-token-data` em todos os idiomas, só depois de gravar. Se falhar, a resposta continua `success`, com `code: PAYPAL_TOKEN_NOT_CLEARED`, aviso na mensagem e `falhou-ao-esvaziar PAYPAL_ACCESS_TOKEN` no log. Salvar de novo sem mudar nada não repete a limpeza. `paypal.php` e `gateways_pagamentos` intactos.
- **B1.** `comunicacao_texto_sem_segredo()` mascara também o base64 da senha e do par usuário e senha do `AUTH PLAIN`.
- **B4, documentado e mantido fechado.** Aceitar a operação de outro idioma cairia no acesso comum ao módulo, porque `gestor_acesso()` também procura no idioma do painel. Painel em terceiro idioma precisa semear `gerenciar-segredos-ambiente` nesse idioma; até lá, `FORBIDDEN`.
- **B3, não corrigido: sugestão de backlog.** Uma aba antiga regrava o identificador anterior e mantém o segredo novo (PayPal provado pelo revisor; OAuth e CAPTCHA inferidos). Saída possível: enviar só os campos alterados ou acusar conflito de versão.

**Para o dono da tela:** criar a variável `paypal-token-clear-error` (sem ela, a mensagem usa `paypal-test-error`) e incluir `bibliotecas/ambiente-env.php` no `cli/demo-wasm.allowlist`, junto dos novos hashes.

| id | PT-BR | EN |
| --- | --- | --- |
| `paypal-token-clear-error` | O token de acesso da conta PayPal anterior não pôde ser apagado. Até ele vencer, em algumas horas, os pagamentos podem usar a conta anterior. | The access token of the previous PayPal account could not be removed. Until it expires, in a few hours, payments may still use the previous account. |

**Outros escritores do `.env`**

| Onde | Entrada de usuário | Situação |
| --- | --- | --- |
| `gestor-instalador/src/Installer.php` (`envSetLiteral`) | sim, na instalação | já escapa `\`, `"` e `$`; o domínio também entra por `str_replace` no modelo, sem escape. Não alterado |
| `atualizacoes-sistema.php` (`mergeEnv`) | não, copia o modelo do pacote | acrescenta ao fim sem a trava comum. Não alterado |
| `cli/src/Commands/EnvSetCommand.php` | não, grava `true` ou `false` | não alterado |

**Resíduo do A1 no envio, fechado.** `comunicacao_redirecionamento_status()` confere se `MAIL_REDIRECT_TO` depende de outra variável do `.env`. Se depende (ou se o `.env` existe e não pode ser lido), o valor não sai da função:

| Situação | Envio | Estado |
| --- | --- | --- |
| Fora de produção, ou produção com `MAIL_REDIRECT_ALLOW_PRODUCTION=true` | recusado antes do SMTP, com erro genérico; ninguém recebe | `recusado` (chave nova) |
| Produção travada | destinatário real, como antes; o aviso do log sai com `destino: omitido` | `bloqueado` |
| Endereço literal, ou `.env` ausente | igual a antes | igual a antes |

- Vale para envio direto, fila, teste SMTP e "Enviar teste". Variável citada inexistente ou vazia também recusa; antes, o e-mail de teste ia para a pessoa real.
- O `.env` é lido uma vez por requisição (1,3 ms com 121 chaves nesta máquina) e de novo depois de gravar.
- **Atenção:** na fila, a mensagem recusada segue o ciclo normal de tentativas. Salvar com o endereço vazio desliga o redirecionamento, e as pendentes vão então para os destinatários reais, como já acontecia ao desligá-lo.
- `bibliotecas/comunicacao.php` agora depende de `ambiente-env.php`, também no Demo.

**Provas:** `AmbienteSegredosReq378IntegracaoTest` com 21 testes e `AmbienteSegredosReq378Test` com 21. Em cópia descartável, 45 mutações (28 da revisão e 17 do envio), 45 reprovações, inclusive as lacunas apontadas pelo revisor. Sem MariaDB, Linux ou navegador.

## Evidência final (REQ-391 / BATCH-401, 21/12/2026, 20:20–20:32)

Windows, PHP 8.5.8, SQLite, só dados sintéticos. Sem commit, deploy, Lab ou banco real. Conjunto de 6966 arquivos (rastreados e novos não ignorados) com o mesmo SHA-256 antes e depois da rodada: `0ddbbc2347241c5ab05d8384bf40c2c3c7d2e44fded130dc464eee8b4bb56060`. Depois dela só estas seções de evidência foram escritas.

| Rodada (todas com saída 0) | Testes | Falhas | Pulados |
| --- | --- | --- | --- |
| PHPUnit Unit | 2996 (35486 asserções) | 0 | 13 |
| PHPUnit Integration | 134 (13105 asserções) | 0 | 5 |
| `--filter Cli` (Unit) | 105 | 0 | 0 |
| DemoWasmBundle | 10 (4500 asserções) | 0 | 0 |
| Vitest | 1464 em 128 arquivos | 0 | 0 |
| Playwright REQ-385 | 7 | 0 | 0 |
| Playwright REQ-378 | 7 | 0 | 0 |
| Grupo `Api\|Oauth\|ModuloDistribuido\|Usuario\|Mcp\|ProjectUpdateDist`, 3 vezes | 705 cada | 0 | 3 cada |

Pulados: ferramentas ou serviços ausentes nesta máquina (bash com jq e rsync do Lab, extensão `posix`, GD sem PNG, MariaDB descartável e `CONN2FLOW_RUN_DB_TESTS=1`).

Deste lote: 42 testes PHP `Req378` (3164 asserções), 18 Vitest `req378` e os 7 cenários Playwright, sem falhas.

- Variável `paypal-token-clear-error` criada em PT-BR e EN. `PAYPAL_TOKEN_NOT_CLEARED` mostra nota de alerta que não some sozinha.
- Rótulo de `MAIL_REDIRECT_TO` em linha própria (o defeito já existia no HEAD). Medido em 1280 e 393 px, PT-BR e EN: rótulo 6 px abaixo da chave e 6 px acima do campo.
- Foco do diálogo de senha ao reabrir corrigido em `pedirSenha()`; o `.min.js` contém a correção.
- **Corrigido depois da rodada completa (já existia no HEAD):** o aviso "Esta instalação está em produção" aparecia em qualquer ambiente. Ver a subseção abaixo.

Não provado: MariaDB, Linux, leitor de tela, CAPTCHA e SMTP reais, Labs e homologação humana.

### Correção do aviso de produção (21/12/2026, 20:33–20:41)

Causa: o comentário HTML da paleta Tailwind citava `#mail-redirect-shortcut-class#` antes do elemento, e `modelo_var_troca()` troca só a primeira ocorrência. O nome saiu dos dois comentários (PT-BR e EN); não havia outro marcador em comentário nessa página.

- Teste novo `testAvisoDeProducaoSoApareceEmProducaoENenhumMarcadorSobra` (PT-BR e EN, `development` e `production`, por HTTP): reprovou antes da correção e dos derivados; passa depois.
- Derivados: `resources:sync` (páginas admin-environment 70 → 71 em PT-BR e 54 → 55 em EN), `assets:minify --verificar` com 0 desatualizados, allowlist.
- `AdminEnvironment*` e `AmbienteSegredosReq378*`: 72 testes, 3594 asserções. DemoWasmBundle: 10. Recursos e CSS (`Tailwind|Css|Recursos|Resource|Req203`): 357 testes, 18700 asserções. Vitest `admin-environment*`: 49. Todos sem falhas e sem pulados.
- Playwright 378: falhou em 4 execuções seguidas antes do ajuste do seletor (`[data-c2fc-ok]` achava também o diálogo anterior, ainda saindo com `.c2fc-overlay-saindo`). Com `:not(.c2fc-overlay-saindo)` no spec, 3 execuções seguidas com 7 de 7.
- A suíte completa não foi repetida depois desta correção.

## 8. Perfis autorizados na API: salvar em outro idioma bloqueava todos os PATs (21/12/2026)

**Achado (já existia no HEAD, provado no Lab dev1).** A aba API listava só os perfis do idioma do painel, e o Salvar regravava a lista inteira com o que estava marcado. O valor `1` é o perfil Administrators em inglês; em PT-BR o mesmo perfil é o `#3` e saía desmarcado. Um Salvar comum em PT-BR gravava `AUTH_API_ALLOWED_PROFILES` vazio, e `/_api/project/*` e `/_api/system/*` passavam a recusar qualquer PAT. Com o OAuth antigo encerrado, isso para toda publicação.

**Como o servidor decide (não mudou).** `usuarios.id_usuarios_perfis` guarda o número de um perfil em um idioma. `usuario_api_rota_privilegiada_autorizada()` compara esse número com a lista, sem olhar o idioma nem o identificador textual. Chave ausente vale `1`; chave presente e vazia recusa todos.

**Semântica da tela**

| Situação | Efeito |
| --- | --- |
| Salvar sem mexer nos perfis, em qualquer idioma | A tela não envia nada de perfis e a chave do `.env` não é tocada |
| Exibição | Uma chave por perfil, juntando os idiomas pelo identificador textual, que também é a chave das permissões. Marcada se algum idioma está autorizado; os números mostram quais |
| Marcar | Autoriza o perfil em todos os idiomas |
| Desmarcar | Retira o perfil em todos os idiomas |
| Só parte dos idiomas autorizada (`1`) | Aparece uma segunda chave, "Autorizar também o equivalente de…". De `1` para `1,3` só por ela, ou desmarcando, salvando e marcando de novo |
| Id de outro idioma, de equipe, removido ou inexistente | Aparece marcado, é preservado e pode ser retirado pelo operador |
| Resultado sem nenhum perfil existente | `api-profiles-lockout`; nada é gravado, nem o restante da tela |
| Id inexistente, removido, de equipe ou malformado | `api-profiles-invalid`; nada é gravado |
| Tela aberta antes da atualização (`auth_api_allowed_profiles`) | Lista igual à atual não muda nada; diferente é recusada, pedindo para recarregar |

O servidor não passou a comparar pelo identificador textual: isso daria acesso na hora a quem está no `#3`.

- **Contrato do `salvar`:** `auth_api_profiles_add` e `auth_api_profiles_remove`, ids separados por vírgula. Com mudança, a resposta traz `apiProfiles` (o HTML da lista).
- **Variáveis novas (PT-BR e EN):** `api-profiles-equivalent`, `env-switch-api-profile-equivalent-tip`, `api-profiles-lockout`, `api-profiles-invalid`. `api-profiles-help` foi reescrita.
- **Mesma tela:** o Acesso Restrito ao Site já preservava os ids; faltava o nome do perfil de outro idioma, que agora aparece. Nos demais campos lidos, nenhum depende do idioma. `PAYPAL_MODE` e `PAYPAL_DEFAULT` com valor fora das opções viram a primeira opção ao salvar (lido no código, não alterado).

**Achado fora do lote, não corrigido.** Em `usuarios/editar`, o seletor de perfil também lista só o idioma do painel. Um administrador `#3` aberto em inglês aparece sem perfil selecionado (visto por HTTP). Pelo código (`usuarios.php`, `usuarios_editar()`), salvar grava o perfil vazio, ou o número do outro idioma se a pessoa escolher um, o que muda o acesso dela à API. O salvamento não foi executado.

**Evidência** (Windows, PHP 8.5.8, SQLite, dados sintéticos; sem commit, deploy, Lab ou banco real)

- Antes, com o código anterior numa cópia: salvar em PT-BR sem mexer levou os perfis aceitos em `/_api/project/conflicts` de `[1]` para `[]`. Reprovaram 8 dos 9 testes de integração (o nono só confere a semente), o cenário Playwright e o arquivo Vitest (este por não achar as funções novas).
- Depois: `AmbientePerfisApiReq391Test` (4 testes, 40 asserções), `AmbientePerfisApiReq391IntegracaoTest` (9, 249), Vitest `perfis-api-req391` (4) e um cenário Playwright no spec da REQ-378, todos aprovados.
- 22 mutações em cópia, 22 reprovadas. A da conferência de formato sobreviveu na primeira rodada; um caso novo no teste unitário a pega.
- O Vitest pegou um defeito da própria correção: a rotina geral das chaves trocava o valor da segunda chave por `true`/`false`. Corrigido.

Suíte completa, 21:16–21:24, 6969 arquivos com o mesmo SHA-256 antes e depois (`62e4b22e83468a821a9e84cd0d92be56bebe498531b8553d8236ccec2d4aa244`). Depois dela só esta seção foi escrita.

| Rodada (todas com saída 0) | Testes | Falhas | Pulados |
| --- | --- | --- | --- |
| PHPUnit Unit | 3000 (35534 asserções) | 0 | 13 |
| PHPUnit Integration | 144 (13491 asserções) | 0 | 5 |
| Vitest | 1468 em 129 arquivos | 0 | 0 |
| Playwright REQ-385 | 7 | 0 | 0 |
| Playwright REQ-378 | 8 | 0 | 0 |

Não provado: MariaDB, Labs, Linux, leitor de tela e homologação humana. Nos testes HTTP da API, só o `ON DUPLICATE KEY` do limite de requisições é traduzido para o SQLite.
