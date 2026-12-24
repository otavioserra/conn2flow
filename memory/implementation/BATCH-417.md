---
id: "BATCH-417"
req: "REQ-407"
title: "Ambiente por seção, opções preservadas e redirecionamento de e-mail de teste"
status: "approved-with-notes"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-417 — REQ-407: o Ambiente só grava o que a pessoa mudou

Executor F da Onda 2 (BATCH-412). Modelo: Opus 5.6. Sem commit, deploy, publicação, e-mail externo ou migration. Homologação humana pendente.

## Antes e depois

| Situação | Antes | Depois |
| --- | --- | --- |
| Duas abas em seções diferentes | a segunda desfazia a primeira | as duas mudanças ficam |
| Duas abas na mesma seção | a última vencia | 409 `FORMULARIO_OBSOLETO`, sem escrita; o que foi digitado continua na tela |
| Campo ausente, oculto ou vazio | podia limpar ou desligar | ignorado; só vale o campo declarado em `alteracoes[]` |
| `PAYPAL_MODE` ou outra opção fora da lista | virava a primeira opção no próximo Salvar | aparece como "Valor atual não reconhecido, mantido" e fica igual |
| Redirecionamento com o campo vazio | desligava sem aviso | recusado; só a chave desliga |
| Mudar, desligar ou ligar o redirecionamento | sem aviso | mostra a fila e pede confirmação |
| Lote de teste pendente quando o redirecionamento é desligado, ou `APP_ENV` vira produção | ia para as pessoas reais | continua indo só para a caixa de teste |
| Consumidor que leu "sem redirecionamento" antes de ele ser ligado | entregava à pessoa real | confere o destino outra vez antes de enviar |
| Mensagem antiga sem prova de ser teste | ia para a pessoa real | 409 `REDIRECIONAMENTO_BLOQUEADO`; a mudança espera a fila |

Toda recusa deixa o `.env` byte a byte igual.

## Desenho

- **Conflito por seção** (Site, Usuário, E-mail, Linguagem, PayPal). O pedido leva `alteracoes[]` e a versão das seções que toca. A lista de perfis da API segue com a versão da REQ-404. A versão é conferida de novo com o `.env` travado.
- **Segredos**: protocolo da REQ-378 (vazio mantém; limpar é pedido explícito e com senha), agora com a versão da seção.
- **Marca da fila**: `payload_json.redirecionamento = {teste, destino}`, gravada ao enfileirar, em coluna existente. Mensagem marcada como teste nunca sai para o destinatário real, nem no reenvio. Sem marca, vale a prova da coluna `destinatario_original`; sem prova, a mudança é bloqueada.
- **Confirmação** ligada à mudança mostrada e à quantidade de mensagens reais: se a fila muda, é pedida de novo.
- As mesmas regras valem no Ambiente e na Comunicação, por funções únicas em `comunicacao.php` e `comunicacao-fila.php`.
- `testar-paypal` recusa ambiente desconhecido. `testar-oauth` exige a versão quando recebe credencial digitada.

## Recuperação

- **Formulário obsoleto**: copiar o que foi digitado, recarregar e repetir a alteração.
- **Desligamento bloqueado**: manter o redirecionamento ligado e esperar a fila terminar (tudo vai para a caixa de teste), ou cancelar as mensagens antigas em Comunicação. Depois, salvar de novo.
- **Fila indisponível para consulta**: nada muda; restabelecer o banco e tentar outra vez.
- **Opção não reconhecida**: escolher um valor da lista e salvar, ou corrigir o `.env`.
- Não editar `MAIL_REDIRECT_TO` à mão com mensagens antigas na fila: a tela não protege essa via.

## Arquivos

- Código: `gestor/bibliotecas/{ambiente-env,comunicacao,comunicacao-fila}.php`; `gestor/modulos/admin-environment/admin-environment.{php,js,json}` (1.0.20); `gestor/modulos/admin-comunicacao/admin-comunicacao.{php,js,json}` (1.0.6).
- Testes novos: `tests/Fixtures/{AmbienteFormulario,RedirecionamentoFilaProcesso}.php`, `tests/Integration/{AmbienteSecoesReq407,RedirecionamentoFilaReq407}IntegracaoTest.php`, `tests/Unit/JS/admin-environment-secoes-req407.test.js`.
- Testes ajustados ao contrato novo: Integration `AmbientePublicacaoReq404`, `AmbientePerfisApiReq391`, `AmbienteSegredosReq378`; Unit PHP `CadastroPublicoReq374`, `Req354AdminComunicacaoRbac`, `SiteDomainsReq327`, `AdminEnvironmentLanguagesReq310`, `AdminEnvironmentSeoLogoAmbienteReq355`, `LoginSocialReq322`, `Req369LogoIconeFavicon`; Unit JS `admin-environment-{languages,oauth-test-req322,req355}`.

## Provas

| Prova | Resultado |
| --- | --- |
| Ambiente e Comunicação por HTTP no roteador real, SQLite | 10 passam, 158 asserções |
| Fila com processos reais e transporte simulado, MariaDB 11.8.8 e SQLite (Linux, PHP 8.5.12) | 12 passam, 513 asserções |
| Corrida registro, consumo e mudança, repetida no MariaDB | 8 de 8 passam |
| Os testes da fila contra as bibliotecas anteriores | reprovam: 5 de 6 no MariaDB, 5 no SQLite |
| Tela anterior: duas abas, opção desconhecida, campo de e-mail vazio | 3 de 3 reproduzem o defeito |
| Integração vizinha | 107 testes, 4666 asserções, 0 falhas, 14 pulados (MariaDB, cobertos no Lab só os da fila) |
| Unidade PHP completa | 3011 testes, 14 pulados, 5 falhas; 2 eram deste lote, corrigidas e repetidas (28 testes passam) |
| Vitest completo | 130 arquivos, 1475 testes, 0 falhas |

As 3 falhas de unidade restantes não são do código deste lote, salvo o derivado:

- `MinifyDerivadosReq286Test`: faltam os `.min.js` dos dois módulos.
- `SecurityStaticGuardTest`: terceiro `gestor_redirecionar($_REQUEST…)` em `interface.php`. O arquivo não constava como modificado na fotografia da onda.
- `UsuariosPerfisHooksReq316Test`: `interface_alerta()` indefinida no teste isolado de `usuarios-perfis`.

Uma rodada no MariaDB teve 1 erro `server has gone away`: a conexão do próprio teste passava dos 10 s de `wait_timeout` do Lab. O teste passou a pedir prazo maior e a rodada foi repetida inteira.

## Limites

- Publicação em Lab não feita. Os testes HTTP e o navegador usam SQLite; a fila foi provada também no MariaDB.
- Mensagem real já em conexão com o servidor de e-mail quando o redirecionamento é ligado não volta atrás. A tela informa quantas estão em envio.
- Mensagem antiga com falha e sem prova pode chegar a uma pessoa real, mas só por reenvio com confirmação própria.
- Driver de e-mail trocado por hook deve usar `comunicacao_redirecionamento_efetivo`.
- `EMAIL_ACTIVE=1` e outros valores fora de `true`/`false` aparecem desligados, mas são preservados.
- Variável definida no processo, fora do `.env`, continua vencendo o arquivo.
- `MAIL_REDIRECT_TO` editado à mão, sem registro da caixa, retém os testes até o redirecionamento ser ligado pela tela. `MAIL_REDIRECT_TO_LAST` editado à mão passa a ser a caixa usada.
- `.env` ilegível interrompe o processamento da fila sem enviar nem gastar tentativa.
- Processo que começou antes da troca de `APP_ENV` termina a execução com a configuração antiga.
- Conta sem senha local não muda as chaves de controle (`REAUTH_UNAVAILABLE`).
- Mensagem retida é avaliada de novo a cada 15 minutos. Ela ocupa tempo de processamento, não a cota de envio.
- No Windows, a troca do `.env` pode falhar se outro processo o estiver lendo. Nada é escrito e basta salvar de novo.

## Rodada 2 — correção da revisão independente

A revisão reprovou o lote com ressalvas. Cada correção começou por um teste que reprovava no código da rodada 1.

| Achado | Correção |
| --- | --- |
| A1: teste pendente saía por uma caixa abandonada | vai sempre para a última caixa em vigor, guardada em `MAIL_REDIRECT_TO_LAST` no `.env` junto da mudança. Sem caixa confiável, a mensagem fica retida, sem gastar tentativa, e a tela avisa. A lista mostra o destino verdadeiro |
| A2: falha de consulta parecia fila vazia | só a ausência confirmada da tabela vale zero; erro devolve `REDIRECIONAMENTO_INDISPONIVEL` |
| A3: quem só tinha o módulo desviava e-mails | chaves de controle pedem `gerenciar-segredos-ambiente` e senha recente, no Ambiente e na Comunicação |
| A4: número inválido no `.env` era apagado por outra aba | a tela não declara o que o navegador esvaziou; o servidor recusa vazio e fora da faixa com `NUMERO_INVALIDO` |
| A5: falha antiga sem prova podia chegar a pessoa real | as duas telas avisam ao desligar; o reenvio só vai com confirmação própria (`REENVIO_SEM_PROVA`) |
| A6: valor interpolado tratado de formas diferentes | mesma regra nas duas telas, com confirmação; sem "salvo" falso |
| A7: variável do processo em produção desviava e-mail real | processo em `production` nunca desvia; a tela ignora chaves que o processo define |
| Comunicação sem conseguir ler as permissões | não havia escrita, mas a exceção não era tratada. Agora responde 503 com texto próprio e o `.env` fica igual |
| Ninguém em uso tem a operação de publicação | texto próprio no painel e na recusa; o código continua `FORBIDDEN` |

**Chaves de controle:** `MAIL_REDIRECT_TO`, `MAIL_REDIRECT_TO_PAUSED`, `APP_ENV`, `EMAIL_HOST`, `EMAIL_PORT`, `EMAIL_USER`, `EMAIL_SECURE`, `SITE_PRIMARY_DOMAIN`, `SITE_PARKED_DOMAINS`, `OAUTH_GOOGLE_CLIENT_ID`, `OAUTH_META_APP_ID`.

**Não protegidas:** `CAPTCHA_PROVIDER` e chaves públicas de CAPTCHA, `HTML_SANITIZE*`, `AUTH_2FA_*`, métodos de login, `SIGNUP_PUBLIC_ENABLED`, `SITE_RESTRICTED_*`, `EMAIL_FROM`, `EMAIL_REPLY_TO`, `EMAIL_ACTIVE`, identificador, webhook e modo do PayPal.

Trocar só o servidor SMTP com a senha guardada entregaria a senha ao novo servidor. No salvar, agora exige operação e senha. No teste de envio, a senha guardada só é usada se servidor, porta, usuário e segurança forem os salvos.

### Arquivos da rodada 2

- Além dos da rodada 1: `gestor/modulos/admin-comunicacao/resources/{pt-br,en}/pages/admin-comunicacao/admin-comunicacao.html` (diálogo da senha). Módulos: Ambiente 1.0.21 (versão da REQ-408) e Comunicação 1.0.7.
- Teste novo: `tests/Fixtures/OperadorComSenha.php`. Ajustados ao contrato novo: `Req354AdminComunicacaoRbacTest`, `SiteDomainsReq327Test`, `AmbienteSegredosReq378IntegracaoTest`, `AmbientePublicacaoReq404IntegracaoTest`, `req352-core-a-comunicacao.test.js` e `tests/E2E/req378-segredos.spec.js` (o motivo da senha ao mudar o SMTP tem outro texto).

### Provas da rodada 2

| Prova | Resultado |
| --- | --- |
| Fila em MariaDB 11.8.8 e SQLite (Linux) | 20 passam, 692 asserções; corrida repetida 8 de 8 |
| Os mesmos testes contra o código da rodada 1 | os 4 novos reprovam no MariaDB e no SQLite |
| Ambiente e Comunicação por HTTP, SQLite | 16 passam, 329 asserções |
| Publicação REQ-404 por HTTP, com o texto novo | 8 passam, 132 asserções |
| Ataques da revisão contra o código novo (cópia, SQLite) | desvio, promoção, interpolação, número e reenvio recusados. 1 asserção antiga reprova: aquele teste define `APP_ENV` no processo, que agora vence o arquivo; a entrega foi só à caixa de teste |
| Vitest completo | 130 arquivos, 1480 testes, 0 falhas |
| Unidade PHP completa | 3013 testes, 13 pulados, 1 erro e 1 falha. O erro era `SiteDomainsReq327Test` (domínio agora pede senha), corrigido e repetido com os vizinhos: 195 passam. A falha é `MinifyDerivadosReq286Test`, pelos `.min.js` a gerar |
| E2E 378 e 385, Chromium real, composição descartável com derivados | 15 passam |
| Navegador: número inválido e diálogo da Comunicação (pt-br 1280, en 393) | 3 passam, roteiro temporário fora do repositório |

## Fechamento — ressalvas da segunda revisão

**Parecer independente (R5): aprovada com ressalvas menores.** As ressalvas abaixo foram corrigidas depois do parecer e não passaram por nova revisão.

| Ressalva | Correção |
| --- | --- |
| R1: 500 mensagens retidas seguravam o e-mail real por 16 minutos | a retida devolve a reserva e não conta na cota; o lote seguinte é buscado na mesma execução |
| R2: falha ao ler as operações dizia "seu perfil não pode" | 503 `AUTORIDADE_INDISPONIVEL` com texto próprio, também para segredos e rotação |
| R3: nome da chave e limites deste recibo | corrigidos |
| Textos | "1 e-mails antigos" reescrito nos dois idiomas; dica da rotação JWT no BATCH-418 |
| Testes | o E2E 378 espera a resposta da rotação; o teste da fila espera o sinal enquanto o processo viver, sem limite fixo de 10 s |

Rodada única final, com os 2 testes novos reprovando antes da correção:

| Prova | Resultado |
| --- | --- |
| Fila, MariaDB 11.8.8 e SQLite (Linux) | 22 passam, 741 asserções; corrida 8 de 8. 500 retidas e 40 reais, limite 30: 30 reais saem na primeira execução |
| HTTP: seções, 404, 378, 391 | 17, 8, 22 e 9 passam |
| Unidade PHP filtrada (Ambiente, Comunicação, cadastro, domínios) | 198 testes, 1 pulado, 0 falhas |
| Vitest completo | na rodada única, 1479 passam e 1 falha: `admin-environment-perfis-api-req391` passou do limite de 5 s, com outros testes pesados rodando na mesma máquina. Repetido 5 vezes seguidas, sob carga: 1480 passam em todas |
| E2E 378 e 385, Chromium, composição descartável | 15 passam |

### E2E 378, falha intermitente ao salvar sem a operação

Causa no teste e em um defeito do produto (D1, abaixo). No teste, o clique em rotacionar as chaves JWT não esperava a resposta, porque a mensagem de sucesso anterior ainda estava na tela. A operação era retirada com a rotação no caminho, e a recusa da rotação, correta, chegava por último e tomava o lugar da mensagem de sucesso do salvar. Por isso esperar 40 s não resolvia.

- Reproduzido com a rotação atrasada em 3 s: sem a espera, falha com a mesma mensagem (o salvar respondeu 200 antes da recusa); com a espera, passa.
- 10 repetições seguidas nos dois idiomas, com Vitest e PHPUnit rodando ao mesmo tempo: 20 de 20 passam.

`CadastroHttpIsolado` agora também limpa ao sair por erro. O que um processo derrubado à força deixar é removido pela execução seguinte, só quando a trava prova que o dono morreu. `SegredosHttpIsoladoServir` fechava tarde a conexão com o banco e deixava arquivos temporários. Depois dessas mudanças, 78 testes HTTP e o E2E 378/385 passam.

### D1: salvar e rotacionar JWT ao mesmo tempo

Achado do revisor, gravidade baixa. Com a rotação no caminho, a pessoa salvava, via "Configurações salvas" e em seguida a recusa da rotação escrevia "Nada foi salvo" por cima, embora tivesse salvado.

Correção em `admin-environment.js`: a trava que já existia no Salvar passou a valer para os dois botões, nos dois sentidos, com mouse ou teclado. Ela é solta na primeira linha de toda resposta (sucesso, recusa, erro de rede, resposta que não é JSON ou vazia). Os botões recebem `aria-disabled`, não `disabled`: o foco fica onde estava e nada digitado se perde. Sem mudança visual. A versão do módulo já tinha subido nesta onda e não subiu de novo.

| Prova | Antes | Depois |
| --- | --- | --- |
| Vitest `admin-environment-segredos-req378`, 13 testes novos | 12 falham (saem dois pedidos) | passam |
| E2E `req378-segredos`, rotação atrasada em 2,5 s, só teclado | falha | passa |
| Vitest `admin-environment*` | | 74 passam |
| Vitest completo | | 1490 passam e 3 falham pelo limite de 5 s, com a máquina ocupada: `admin-environment-perfis-api-req391`, `dashboard.toolbar` e `html-editor`. Repetidos só com os arquivos do módulo e esses dois: 297 passam |
| E2E 378 e 385, composição descartável | | 16 passam. As duas rodadas anteriores falharam no encerramento: o Chromium demorou mais que os 30 s do limite para fechar (vazio, levou 10 s). Uma delas também esgotou 15 s no login. Os dois testes agora encerram a instalação antes do navegador e dão 120 s ao encerramento |

### Decisão humana: chaves que continuam só com o módulo

A lista foi definida pela coordenação após a revisão. Os cenários foram escritos por F e revistos com os apontamentos do revisor, conferidos no código. Só documentação: nenhuma chave mudou de proteção nesta onda. Em todos, basta ter o módulo Ambiente, sem `gerenciar-segredos-ambiente` e sem senha.

| Chaves | O que alguém só com o módulo consegue |
| --- | --- |
| `AUTH_2FA_*` | desligar a exigência de segundo fator para as contas que não o ativaram por conta própria |
| Métodos de login | ligar o código por e-mail: quem recebe o e-mail da conta entra sem senha e sem o aplicativo de 2FA da própria conta, porque esse caminho só confere o código (`perfil-usuario.php:2253-2268`). Desligar a senha com o e-mail inoperante: ninguém novo entra, salvo por Google ou Meta já ativos |
| `SITE_RESTRICTED_*` | abrir um site fechado, ou deixar na lista só o próprio perfil e barrar os administradores: a trava só confere o perfil de quem salva (`admin-environment.php:2029`) e a entrada não abre exceção para administrador (`gestor.php:3007`) |
| `SIGNUP_PUBLIC_ENABLED` | abrir o cadastro público |
| `EMAIL_FROM`, `EMAIL_REPLY_TO` | fazer as respostas das pessoas irem para outro endereço |
| PayPal (identificador, webhook, modo e `PAYPAL_DEFAULT`) | interromper a cobrança. Não desvia para outra conta: o segredo continua protegido, e `PAYPAL_DEFAULT` só alterna entre a credencial do `.env` e a conta já cadastrada em gateways de pagamento |
| `CAPTCHA_PROVIDER` e chaves públicas de CAPTCHA | uma chave pública errada trava login e formulários. Com Turnstile, sempre; com reCAPTCHA, quando o acesso está limitado por tentativas ou o formulário o exige |
| `EMAIL_ACTIVE` | com `false`, os e-mails do sistema param, inclusive códigos de acesso e recuperação de senha |
| `HTML_SANITIZE*` | só tira comentários e espaços do código entregue ao visitante. Não é proteção contra XSS; desligar expõe comentários internos |

### Resíduos conhecidos

- Cada mensagem retida custa cerca de 7 ms por execução (medida do revisor). Com dezenas de milhares retidas, a rotina da fila passa de 1 minuto.
- A recusa por permissão lê a autoridade uma segunda vez para escolher o texto (`admin-environment.php:895`). Se o banco falhar só na primeira leitura, a resposta é "sem permissão" em vez de "indisponível". Continua recusando nos dois casos.

### Parecer final

Aprovada. Revisor independente: Opus 5.6. Executor F: Opus 5.6. D1 foi aprovado depois pelo revisor da 403 (Opus 5.6). Esta tabela é posterior ao parecer e não teve nova revisão. Homologação humana pendente.

## Pendências

- [x] Revisão independente da rodada 2 (R5): aprovada com ressalvas menores, corrigidas no fechamento.
- [x] Derivados gerados e gravados no fechamento (BATCH-413, 22/12): 13 arquivos, conferidos contra os testados. `schema-metadata` e `ModulosData` não mudam.
- [ ] Decisão humana sobre as chaves que continuam só com o módulo (tabela do fechamento).
- [ ] Fora deste lote: `gestor/controladores/atualizacoes/atualizacoes-sistema.php:752` acrescenta chaves ao `.env` sem a trava; uma gravação simultânea do painel pode se perder.
- [ ] Homologação humana.

## Correção de teste no fechamento (22/12)

`tests/Integration/AmbienteSecoesReq407IntegracaoTest.php`, `testMudancaEntreAConferenciaEATravaERecusada`: falhava sempre no Linux. O processo filho herdava o descritor da trava e `fclose` no pai não a soltava; o pedido expirava em 60 s. Passou a soltar com `flock($trava, LOCK_UN)` antes do `fclose`. Só o teste mudou.

Produção conferida: `ambiente-env.php:86-122` (escrita) e `:206-213` (leitura) soltam a trava só pelo `fclose`, mas nenhum processo é criado com ela presa. O filtro `publicacao.decidir` (`autoridade-administrativa.php:429`) roda sob a trava: um hook de projeto que crie processo duradouro a manteria presa. `LOCK_UN` antes do `fclose` nesses dois pontos fica como endurecimento opcional, não aplicado.
