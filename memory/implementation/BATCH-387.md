---
id: "BATCH-387"
req: "REQ-377"
title: "Segundo fator para administradores e recuperação segura"
status: "implemented-pending-homologation"
date: "2026-12-23"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-387 — REQ-377: segundo fator para administradores

Lote da Onda 5 (REQ-422 / BATCH-432). **Publicado só em `dev1-conn2flow.local`, em 23/12/2026.** A política nasce desligada nas instalações existentes e continua desligada no dev1.

## Muda para todas as contas

O que está nesta seção **vale mesmo com a política desligada** e alcança também consumidores.

**Cada código do aplicativo de autenticação passa a valer uma única vez.**

- Quem entrar em dois lugares no mesmo meio minuto precisa esperar o próximo código no segundo. A mensagem diz isso no navegador e na API, que responde `two_factor_code_used` em vez de `two_factor_code_invalid`.
- Depois de aceito um código, os anteriores a ele também deixam de valer.
- O último código aceito fica em `usuarios.two_factor_ultimo_passo`, criado pela migration `20261223220000`. Antes de ela rodar, vale a conferência antiga.

**Limite por conta.** São 10 códigos errados em 15 minutos, somando navegador e app, de qualquer endereço. A tentativa é contada antes da conferência e devolvida no acerto. `AUTH_2FA_MAX_ATTEMPTS=0` continua desligando esse limite no navegador, menos para administrador alcançado pela política.

**Mudar o segundo fator** (ativar, trocar o aplicativo ou desativar):

- encerra as outras sessões do navegador e todos os acessos do app e do canal distribuído. Só a sessão de quem mudou continua. As chaves de API ficam;
- envia um e-mail ao titular antes de a tela responder. Com SMTP lento, a resposta demora; se o envio falha, a mudança vale e a tela diz que o aviso não saiu;
- toma a trava administrativa da instalação por um instante, também na matrícula feita durante a entrada. Se outra mudança administrativa estiver em curso, espera ou recusa sem gravar nada.

**A entrada comum com segundo fator** não usa essa trava: numa transação, prende só a linha da própria conta, para uma redefinição de senha simultânea não deixar uma sessão nova aberta.

**Matrícula obrigatória** (`AUTH_2FA_REQUIRED=true`) passa a entregar ao consumidor os dez códigos de recuperação, uma vez só.

**Botões novos em Perfil > Segurança**, para quem usa aplicativo: "Trocar aplicativo" e "Gerar códigos de recuperação". Os dois pedem a senha e um código.

**Se a pasta `logs/api` não puder ser gravada**, a conferência do código é recusada, porque não há como contar as tentativas. No navegador isso é novo; a API já recusava com 503. O log do servidor diz qual pasta conferir.

**Também valem para todas as contas:**

- entrar com código de recuperação envia um e-mail ao titular e mostra um aviso;
- senha redefinida durante o desafio encerra o desafio, também para consumidor;
- desafio aberto no momento da publicação recomeça no login;
- entrar com segundo fator apaga a sessão anterior da mesma conta naquele navegador.

## A regra

Com `AUTH_2FA_ADMIN_REQUIRED=true`, quem administra a instalação só tem acesso pleno depois de entrar com **senha e aplicativo**.

- **Quem é alcançado:** conta própria e ativa com perfil administrativo, com ou sem vínculo, e conta com vínculo ativo. Consumidor, membro de equipe e conta de host seguem como antes.
- **O que não serve:** login social, código por e-mail e segundo fator por e-mail. Também não serve ativar o aplicativo numa sessão aberta só com a senha.
- **Valor desconhecido** na variável vale como ligada e vai para o log.
- **Leitura que falha** com a política ligada recusa. Com a política desligada, nada novo é lido.

A sessão limitada é calculada a cada requisição, não gravada. Por isso alcança quem já estava dentro quando a política foi ligada, a conta promovida depois e a sessão antiga sem método de entrada registrado.

## Pontos de decisão

Estas recusas valem nos dois modos da REQ-376, `observacao` e `bloqueio`, e são contadas como `REC:` com o motivo `segundo-fator` ou `canal`.

| Ponto | Com a política ligada |
|---|---|
| `admin_autorizar()` | Sessão limitada só passa em `perfil-usuario`, sem as operações dele. App e canal distribuído não abrem módulo `S`, porque não provam senha e aplicativo |
| Menus, listas e `perfil_slug` | Mostram só o que a sessão pode abrir. `administradores` fica vazio na sessão limitada, no app e no canal distribuído |
| `gestor_permissao()` | Página vai para `signin-2fa/`. AJAX recebe 403 com `redirect`, `code: SEGUNDO_FATOR_PENDENTE` e o cabeçalho `X-Gestor-Auth-Redirect` |
| Login do app | Sem aplicativo ativo, 403 `two_factor_setup_required`. Com ele, desafio e código |
| Token do app | O que não nasceu de senha e aplicativo para de valer na hora, no uso e na renovação. O comprovado vale enquanto a conta usa o aplicativo |
| Chave de API | A que existe continua valendo, como credencial de integração. Só é criada em sessão de senha e aplicativo; a do painel distribuído nunca cria |
| Par do canal distribuído | Só nasce de sessão de senha e aplicativo e leva a marca `segundo_fator`. Sem a marca, não renova, não é aceito e não abre sessão no Central |
| Sessão do painel distribuído | Só vale com `distributed+2fa`, que vem da marca do par, e dentro do iframe. O mesmo cookie reenviado fora dele é sessão limitada. Módulo `S` continua fora do alcance |

Com a política ligada, o site do cliente que tiver um par antigo volta à tela de entrada do Central. A tela de matrícula não abre dentro do iframe do módulo. O painel aberto segue o 403 `SEGUNDO_FATOR_PENDENTE` e vai sozinho para `signin-2fa/`; os demais 403 não mudaram (`global.js`).

## Recuperação e inventário pela linha de comando

- **`c2f admin:2fa-recover`** é para quem perdeu o aplicativo e os códigos. Só roda no servidor da instalação e exige conta, motivo e `--confirmar`; sem este, só mostra a conta.
- **O que faz:** numa transação, retira o segundo fator e encerra as sessões, o acesso do app e o do canal distribuído. Depois zera o limite de tentativas, avisa a pessoa por e-mail e grava o motivo no histórico da conta.
- **O que não faz:** não muda senha, perfil, vínculo nem política, e não emite código ou link.
- **Chaves de API** continuam valendo, com aviso na saída. `--revogar-pats` revoga todas as ativas da conta. Serve também depois, em conta já sem segundo fator: revoga só as chaves, não mexe nas sessões e não envia e-mail. Sem chave ativa, a resposta é `SEM_FATOR`.
- **Política desligada:** a conta fica só com a senha até configurar o aplicativo, e o comando avisa.
- **`c2f admin:inventory`** mostra o estado da política e, de cada conta que administra, o fator, quantos códigos restam e se há senha local.

## Perfil e entrada

- **Entrada de administrador:** uma etapa por tela em `signin-2fa/`: senha (se a entrada não começou por ela), código do e-mail quando ele é o fator atual, e o aplicativo. A sessão só nasce no fim, com o método `password+2fa`. Vale para entrada social, por código, sessão antiga, instalador e conta promovida.
- **Matrícula:** sem e-mail. O QR Code e a chave só aparecem depois da senha, e o segredo fica cifrado na sessão até ser confirmado. No fim são mostrados dez códigos de recuperação, uma vez só, com botão de copiar.
- **Senha redefinida no meio da entrada ou da matrícula** encerra o desafio. Falha ao gravar não gasta tentativa.
- **Sessão limitada em Perfil:** a página abre, mas só passam a matrícula, a revogação de sessões e de chaves e a leitura. O resto responde 403 `SEGUNDO_FATOR_PENDENTE`.
- **Segurança:** trocar o aplicativo pede a senha, um código do aparelho antigo ou de recuperação, e o código do novo. Gerar códigos novos invalida os anteriores. Administrador alcançado pela política troca o aplicativo, mas não o desativa nem usa o e-mail.
- **Código de recuperação** entra uma vez, avisa o titular e leva a pessoa a Segurança.
- **Aviso por e-mail** no componente `layout-email-segundo-fator`, em pt-br e en, sem código, segredo, IP ou link.

Testes: `PerfilSegundoFatorAdminReq377Test`, por HTTP, e `perfil-usuario.segundo-fator-req377.test.js`.

## Ambiente e instalador

- **Tela Ambiente:** a opção "Exigir aplicativo autenticador de quem administra" pede confirmação com resumo, a senha de quem salva e a operação `gerenciar-segredos-ambiente`. O resumo mostra quantos administradores ainda vão configurar o aplicativo e quantos não têm senha própria, sem citar nomes.
- **Não deixa ligar** sem o método do aplicativo permitido (`POLITICA_SEM_APLICATIVO`); sem ao menos um administrador com vínculo, aplicativo, código de recuperação e senha (`POLITICA_SEM_TOTP`); ou se quem salva não entrou com senha e aplicativo (`POLITICA_OPERADOR`). A conferência se repete sob a trava, na hora de gravar. O filtro do projeto não passa por cima dessas recusas.
- **Desligar** segue o mesmo caminho de confirmação e senha.
- **Instalação nova nasce com a política ligada.** Nova é a instalação limpa ou com banco sem contas. Por cima de dados existentes fica o que já valia; se o banco não puder ser lido, não liga. A página de sucesso avisa que o primeiro acesso pede o aplicativo.
- **Atualização** acrescenta a variável com `false` e não mexe na de quem já ligou.
- `ADMIN_AUTORIZACAO_MODO`, `ADMIN_AUTORIZACAO_CONTAS` e `INSTALACAO_ID` continuam fora do alcance da tela e da API.

Testes: `AmbientePoliticaAdminReq377IntegracaoTest`, por HTTP, `InstaladorVinculoReq376Test`, `MergeEnvReq412Test` e `admin-environment-secoes-req407.test.js`.

## Revisão independente

| Revisor | Resultado |
|---|---|
| R3 (Opus 5.6) | Aprovado com correções; na 1ª conferência, reprovado por deadlock na entrada com 2FA; na conferência final, aprovado |
| R4 (Opus 5.6) | Aprovado com correções; na conferência final, aprovado para o dev1 com a política desligada |

| Conferência final | Resultado |
|---|---|
| R3, concorrência em MariaDB | 7 passaram |
| R3, Core | 246 executados, 13 pulados, 2 falhas do `DemoWasmBundleTest` à espera da allowlist |
| R4, Windows | 155 executados, 13 pulados, 0 falhas |
| R4, MariaDB | 77 executados, 0 falhas |
| R4, Vitest | 42 passaram |

## Achados das revisões

A numeração é a do pedido de correção e das provas dos revisores. Os relatórios completos ficaram com o coordenador da onda; aqui estão os achados que chegaram a este lote.

| Achado | Destino |
|---|---|
| R3-1: redefinir a senha não encerrava o desafio aberto | Corrigido em Perfil: o desafio guarda a marca da senha e termina quando ela muda |
| R3-3: falha ao gravar a matrícula aparecia como código inválido | Corrigido em Perfil: mensagem própria e nenhuma tentativa gasta |
| R3-4: códigos de recuperação na matrícula obrigatória de consumidor | O consumidor recebe os dez códigos, mostrados uma vez só |
| R3: o retorno à instalação distribuída conferia a sessão anterior do navegador | Corrigido: a sessão recém-criada passa a ser a da requisição |
| R3-7: o limite por conta consultava e registrava em passos separados | Corrigido: a tentativa é reservada sob a trava do arquivo e devolvida no acerto |
| R3: exceção de `md5` valia para `autenticacao.php` inteiro no teste estático | Corrigido: vale só para `autenticacao_limite_arquivo()` |
| R4-1: o canal distribuído escapava da política (renovação, sessão no Central e chave de API) | Corrigido: marca no par, conferida na emissão, no uso, na renovação e na sessão |
| R4-2: o token de acesso do app anterior à política valia por até uma hora | Corrigido: a mesma marca é conferida no uso, sem consulta a mais com a política desligada |
| R4-5: `--revogar-pats` recusava conta já sem fator | Corrigido: revoga só as chaves |
| R4-6: este recibo dizia que a sessão limitada era recusada nas páginas públicas do site restrito | Corrigido em "Limites conhecidos" |
| R4-7: código repetido no app respondia como inválido | Corrigido: `two_factor_code_used` e texto novo, em pt-br e en |
| `AUTH_2FA_MAX_ATTEMPTS=0` para consumidor parava na décima falha | Corrigido em Perfil: sem limite para quem a política não alcança |
| R3, segunda conferência: duas entradas simultâneas podiam travar uma à outra no banco (deadlock) | Provado e corrigido em Perfil: a transação termina no INSERT da sessão, a sessão anterior sai depois do COMMIT e os cookies só são enviados após o COMMIT |
| Renovação do cookie persistente apagava a sessão antiga mesmo sem gravar a nova | Corrigido em `gestor.php`: a antiga só sai quando a nova foi gravada |
| `CoreHardeningReq327Test` falhava porque `oauth2.php` carregava `2fa.php` sempre | Corrigido em `oauth2.php`: a carga só acontece quando o segundo fator precisa ser avaliado |
| Membro de equipe com perfil administrativo vai para `/signin` | Registrado, sem mudança neste lote |

## Evidências

| Verificação | Resultado |
|---|---|
| Política desligada e modo `observacao`, comparado com `75797f90a`: 586 pedidos em 4 situações, mais 10 autoexclusões, em SQLite e MariaDB 11.8 | 0 diferenças nos dois bancos |
| Dashboard por HTTP com a política desligada | Nenhuma consulta a `two_factor` nem a `usuarios_administracao` |
| `SegundoFatorAdminReq377IntegracaoTest`, SQLite e MariaDB 11.8 | 24 passaram |
| `AdministracaoVinculoReq376IntegracaoTest`, com os pontos de decisão da REQ-377, SQLite e MariaDB 11.8 | 41 passaram |
| `AdministracaoCliReq376Test`, com a recuperação, e `InstaladorVinculoReq376Test`, SQLite e MariaDB 11.8 | 19 passaram |
| Canal distribuído, com o Central e o cliente reais por HTTP, SQLite (`DistribuidoRecuperacaoReq375Test`) | Par antigo recusado no uso e na renovação; par de senha e aplicativo atravessa emissão, ticket e renovação; consumidor e política desligada gravam `distributed`, como antes |
| `global.js`, Vitest (3 arquivos) | 56 passaram |
| Vizinhos no Windows (OAuth, canal distribuído, sessão, perfil, API, CLI, documentação, instalador) | 1298 executados: 1208 passaram, 88 pulados, 2 falhas |
| As falhas dos vizinhos | `InterceptarSegundoFatorReq411Test` esperava o desafio sem a marca da senha; ajustado em Perfil e repetido, passou. `DemoWasmBundleTest` espera a `demo-wasm.allowlist` do fechamento |
| Depois dos ajustes em `oauth2.php` e na renovação do cookie, no Windows com SQLite: REQ-327, REQ-406, OAuth, canal distribuído, segundo fator, e sessão persistente (convites da REQ-385) | 269 executados: 253 passaram, 16 pulados, nenhuma falha. MariaDB não repetido |
| Abertura da sessão no iframe e no portal (`_distributed/embed` e `portal`) por HTTP | Não executada: a rota usa conexão MySQL própria e outra instalação. O método gravado, a sessão resultante e a volta ao site do cliente foram testados em separado |
| Suíte completa, `main` mais Sistema, no Linux | PHPUnit 3646: 3526 passaram, 109 pulados, 11 erros antigos de teste. MariaDB 265 e Vitest 1537, sem falha |
| Prova no dev1, política desligada, contas sintéticas | 34 verificações, 0 falhas: ativação, entrada, código repetido, recuperação, troca de aparelho e `admin:2fa-recover` |
| Navegador no dev1 | `signin-2fa/` e a opção em Ambiente, em pt-br e en, a 1280 e 393 px. Perfil › Segurança com fator ativo só foi visto em ambiente isolado, a 393 px |

Os testes por HTTP estão em `SessaoPerfilSegundoFatorReq406Test`: política ligada com a pessoa já dentro, sessão sem método gravado, destino que abre sem laço, 403 em AJAX, saída, login, uso e renovação do token do app, e código repetido.

## Limites conhecidos

- **Política ligada em instalação real não foi provada.** No dev1 ela fica desligada: `AUTH_2FA_ADMIN_REQUIRED` não está no `.env`, e a ausência vale como desligada.
- **Botões novos sem dica**, achado da regressão, corrigidos em `f96b8fc2b`. O coordenador conferiu o diff, sem parecer independente.
- **`two_factor_code_used` é um valor novo de `details.code`.** Status, texto e `attempts_left` são os mesmos de `two_factor_code_invalid`. O login em duas etapas do app ainda não saiu em versão publicada.
- **Redefinir a senha não encerra as sessões do app** (`oauth2_tokens`). Já era assim. Registrado, sem mudança neste lote.
- **Variável no ambiente do servidor web** (PHP-FPM, Apache, contêiner) prevalece sobre o `.env`, e a linha de comando não a enxerga.
- **Site com acesso restrito por perfil:** a sessão limitada abre as páginas públicas do site. Só as protegidas levam a `signin-2fa/`.
- **Sessão anterior:** se o DELETE dela falhar depois do COMMIT, ela segue válida até vencer.
- **`perfil_usuario_sessao_abrir()`** ainda dispara `login.sucesso` e `login.distribuido` se a sessão não for gravada, como antes deste lote.
- **Abertura real de `_distributed/embed` e do portal com a política ligada** não foi testada. Testar antes de ligar a política onde houver site distribuído.

## Pergunta ao operador

- Administrador com login social, ou código por e-mail, mais o aplicativo deve dispensar a senha? Hoje a senha é sempre exigida.

## Pendências de fechamento

- Testar `_distributed/embed` e o portal reais antes de ligar a política onde houver site distribuído.
- `global.js` também mudou na frente de Temas: gerar de novo o `global.min.js` na integração.
- Homologação humana.
