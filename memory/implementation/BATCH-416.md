---
id: "BATCH-416"
req: "REQ-406"
title: "Sessão de conta inativa, perfil inativo, segundo fator no app e limite da equipe"
status: "approved-with-notes"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-416 — REQ-406: sessão, perfil, segundo fator e equipe

V7, V8, V5 e V9 implementados. A primeira revisão independente pediu correções, feitas na rodada 2 e aprovadas na nova conferência. O ajuste da rodada 3 veio depois desse parecer; o lote está aprovado com essa observação. Sem commit, deploy ou Lab. Modelo: Opus 5.6.

## Antes e depois

| Item | Antes | Depois |
|---|---|---|
| V7 | A sessão web aberta seguia valendo após inativar a conta por outro canal; o refresh OAuth de conta inativa renovava | `gestor_conta_ativa()` confere no banco a cada requisição, antes de renovar a sessão; emissão e renovação OAuth também |
| V8 | Perfil inativo ou removido continuava concedendo módulo, operação, menu, API e canal distribuído | `gestor_perfil_vigente()` decide em todos esses caminhos, pelo número do perfil da conta, não pelo homônimo de outro idioma |
| V8 | No canal distribuído, o membro da equipe não era limitado ao titular (faltava ler `id_usuarios`) | Limitado, como no acesso direto |
| V5 | O login do app emitia token só com a senha, mesmo com segundo fator exigido | Desafio antes de qualquer token; a renovação não contorna |

- As respostas ficam só na memória da requisição, nunca na sessão. Com o banco apontado para outra instalação (módulo distribuído), nada é lido nem guardado nela: o mesmo número é outra conta lá.
- Extensão: filtros `gestor`/`conta.ativa` e `gestor`/`perfil.vigente`. Só `true` libera; excluído (`D`) nunca passa pelo filtro.
- Preservados: operador delegado (perfil 0), conta sem perfil, perfil de gestor do host legado, recuperação de senha, ativação e páginas públicas. Sair exige só sessão válida (rodada 2).
- Sem migration e sem política nova (REQ-377).

## Contrato do app

`POST /_api/auth/login` em conta que exige segundo fator responde 401, sem token, com `details`: `code: two_factor_required`, `challenge`, `method` (`app` ou `email`), `expires_in` (300), `attempts_left` e, no e-mail, `code_sent`.

`POST /_api/auth/login-2fa` com `{"challenge","code"}` responde 200 com o mesmo corpo do login. O código pode ser do aplicativo, do e-mail ou de recuperação.

| HTTP | `details.code` | Quando |
|---|---|---|
| 400 | `two_factor_fields_required` | falta desafio ou código, ou `code` não é texto |
| 401 | `two_factor_code_invalid` | código errado; traz `attempts_left` |
| 401 | `two_factor_challenge_invalid` | desafio desconhecido, vencido, usado, substituído, esgotado ou conta alterada (sem distinguir) |
| 403 | `two_factor_setup_required` | a instalação exige e a conta não configurou: entrar pelo navegador |
| 429 | `two_factor_throttled` | 10 falhas em 15 minutos por conta, de qualquer IP |
| 503 | `two_factor_unavailable` | não foi possível abrir o desafio |
| 503 | `session_unavailable` | conta ou segundo fator ilegível na emissão, ou tentativas que não puderam ser contadas |

O desafio vale 5 minutos, é de uso único, um por conta, preso à senha e ao segredo atuais, e aceita `AUTH_2FA_MAX_ATTEMPTS` tentativas (padrão 5). Fica em `oauth2_tokens`, só o hash. Conta sem exigência recebe a mesma resposta de antes.

**Cliente:** `conn2flow-app` só tem documentação, sem código do app nem tratamento do desafio. Até implementar o contrato, contas com segundo fator veem a mensagem e não entram. Sessões do app dessas contas abertas só com senha pedem novo login na próxima renovação.

## Arquivos

- Código: `gestor/gestor.php`, `gestor/bibliotecas/{autenticacao,2fa,oauth2}.php`, `gestor/controladores/api/api-auth.php`, `gestor/resources/{pt-br,en}/variables.json` (7 variáveis `api-auth-2fa-*` e `api-auth-session-unavailable`), `ai-workspace/{pt-br,en}/docs/reference/api/auth.md`. `2fa.php` e `oauth2.php` não tinham dono na divisão da onda.
- Testes novos: `tests/Integration/SessaoPerfilSegundoFatorReq406Test.php`, `tests/Unit/PHP/PerfilVigenteReq406Test.php`, `tests/Fixtures/PerfilVigenteReq406Cenarios.php`.
- Testes ajustados às funções novas: `ApiCrudHarness`, `UsuarioHierarquiaHarness`, `OauthApiReq375Router`, `ApiCrudReq283Test`, `ModuloDistribuidoTest`, `CoreHardeningReq327Test`.

## Rodada 2 — correções da revisão independente

| Achado | Correção |
|---|---|
| Alto: `signout/` dava 403 a quem perdeu o perfil, e o token ficava no banco | Sair exige só sessão válida. A página é reconhecida por módulo e opção gravados, não pelo caminho. AJAX e `opcao` da requisição continuam exigindo permissão |
| Médio: o limite de tentativas perdia falhas simultâneas | Leitura e gravação sob a mesma trava de arquivo. Sem conseguir contar, recusa (resposta ajustada na rodada 3) |
| Baixo: falha dupla de leitura liberava sem segundo fator | Só a lista de colunas lida, e sem `two_factor_enabled`, prova migração pendente |
| Baixo: falha de leitura respondia "limite de sessões" | 503 `session_unavailable` |
| Baixo: `code` numérico | Documentado: é texto; número é recusado com 400 |
| Acesso Restrito ao Site aceitava perfil inativo | Usa `gestor_perfil_vigente()`, também com a lista vazia; sem a função ligada, nada muda |
| Falha momentânea ao ler a conta apagava o cookie | Recusa só a requisição; o mesmo navegador segue logado |
| Dois logins simultâneos podiam deixar dois desafios | Só o mais novo da conta vale, sem depender de transação; usar ou esgotar o novo não devolve o antigo |

**Aceito na revisão:** com perfil inativo, `perfil-usuario/` responde 403. A recuperação pública de senha continua disponível.

## Nova conferência independente

Parecer **aprovado**, informado pelo coordenador. No MariaDB 11.8.8, em 8 rodadas de 16 logins simultâneos, sempre 1 desafio aceito.

## Rodada 3 — não conseguir contar não é limite atingido

- `login` e `login-2fa` respondem 503 `session_unavailable` quando a tentativa não pode ser consultada ou registrada. O 429 fica só para o limite real. O log do servidor cita a pasta.
- Disco cheio: o registro é escrito por cima do anterior e só depois cortado. Se faltar espaço, fica como estava ou ilegível, nunca zerado; ilegível, recusa por até 15 minutos.
- Prova: 2 testes falhavam antes. Depois, integração REQ-406 com 21 testes e 232 asserções, OK; unitário REQ-406 com 4 testes e 23 asserções, OK; oito suítes vizinhas de OAuth, API, hierarquia e distribuído com 156 testes, OK; `R1/throttle.php` com 30 de 30 nas 12 rodadas.

## Testes da rodada 2

| Execução | Resultado |
|---|---|
| Integração REQ-406 | 20 testes, 215 asserções, OK |
| Os 6 testes da rodada 2 antes da correção | 6 falhas (prova negativa) |
| Os 14 da rodada 1 na versão anterior ao lote | 1 erro e 11 falhas (prova negativa) |
| Unitário REQ-406 | 4 testes, 23 asserções, OK |
| Reprodução do revisor (`R1/ataque.php`, `R1/throttle.php`) | logout 302 com token apagado; 30 de 30 falhas contadas em 12 rodadas; 10 conferências até o bloqueio |
| 65 arquivos unitários vizinhos, em dois grupos | 702 OK; 438 com 1 erro, 3 falhas e 1 pulado |
| Integrações vizinhas | 6 de 9 suítes sem falha nem pulo; REQ-378 e publicação da REQ-404 falham; autoridade da REQ-404 com 8 pulados em 17 |

- Preexistente: o erro de `LoginSocialReq322Test` (`modelo_var_troca_tudo`) ocorre igual na fotografia anterior.
- Atribuídas a edições em curso de outros lotes: falhas em `AmbienteSegredosReq378` (14 de 22 na última execução), `AmbientePublicacaoReq404` (6 de 8), `LoginSocialReq322`, `SecurityStaticGuard` e `UsuariosPerfisHooksReq316` (1 cada). Na fotografia com só o código deste lote por cima, as suítes de Segredos, `SecurityStaticGuard`, `UsuariosPerfisHooks` e a falha extra de `LoginSocial` passam. A de publicação não existe na fotografia; as falhas dela vistas dão `FORMULARIO_OBSOLETO`, da REQ-407. Repetir no fechamento.
- Pulado: `UsuarioAvatarPreferenciasReq364Test`, porque o PHP local não tem GD com PNG.
- Não executados pelo executor: suíte completa, MariaDB, Lab, navegador e app real.

## V9 — limite da equipe

- `usuario_equipe_delegavel_sql()` usa a lista única `autoridade_itens_sensiveis()` da REQ-404.
- Concessão: o item sensível sai das opções, e `usuario_equipe_perfil_salvar()` recusa o pedido inteiro.
- Uso: o item também deixa de valer em perfis de equipe já gravados, sem alterar o banco.
- Perfil inativo do titular fecha a equipe.

## Limites e pendências

- Gerar `VariaveisData.json` e metadados: sem isso a API devolve o identificador da mensagem.
- PAT com perfil inativo já é recusado pela REQ-404 (`usuario_api_perfil_ativo()`); o filtro `perfil.vigente` não vale nesse caminho.
- `perfil-usuario.php` (B), opcional: reutilizar `two_factor_exigencia()` e `two_factor_recuperacao_consumir()`, para não manter dois critérios.
- O mesmo TOTP em outro desafio dentro da janela dele continua aceito, como na web.
- Token do app ou PAT antigo em rota de módulo atendida por hook continua sem checagem de permissão no roteador (comportamento anterior).
- O Site tem consultas próprias de perfil (`host-manager-domain.php`, `ai-admin.lib.php`) a conferir. `host-manager` só sai da equipe se o Site o incluir no filtro `itens-sensiveis`.
- Pasta de logs sem escrita ou disco cheio: o login do app responde 503 até o servidor ser corrigido (rodada 3).

## V9 aplicado

Preparado pelo executor D, conferido e aplicado pelo executor B em 2026-12-22, na REQ-405.

- `aplicar.py` e `aplicar_testes.py` casaram todos os trechos. A lista de itens que não se delegam é a do contrato da REQ-404, sem cópia.
- `php vendor/bin/phpunit -c phpunit.xml --filter 'Hierarquia|PerfilVigenteReq406|SessaoPerfilSegundoFatorReq406'`: 89 testes, 224 asserções, sem falha.
