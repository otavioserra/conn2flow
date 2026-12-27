---
id: "REPORT-2026-12-27-REQ-444-INVENTARIO-AUDITORIA"
title: "Inventário de auditoria do Core (REQ-444 / BATCH-454, BL-116)"
status: "indexed"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
summary_short: "Eventos de auditoria já emitidos pelo Core, onde vão parar, dados sensíveis e as lacunas L1 a L13."
---

# Inventário de auditoria do Core (REQ-444 / BATCH-454, BL-116)

> Relatório durável do inventário da [REQ-444](../human-requests/req-444.md) / [BATCH-454](../implementation/BATCH-454.md). Não é fonte normativa; a decisão é a [DEC-141](../decisions/DEC-141-registro-consolidado-de-auditoria-administrativa.md), proposta.

Base: worktree `conn2flow-integ437`, branch `feat/req-437-integracao-sistema-temas`, `97bbc4c9a`. Só leitura de código; nada foi executado nem conferido em banco. Caminhos relativos a `gestor/`.

## 1. Conclusão

- Não existe registro consolidado nem tela que reúna eventos administrativos.
- A maior parte dos eventos prioritários **já é emitida**, por três funções, mas vai para **arquivo de texto em `logs/`**, sem instalação, sem canal e sem tela.
- Criar e revogar PAT, encerrar sessão pelo perfil e mudar chaves comuns do `.env` **não deixam evento nenhum**.
- `historico` é um registro de edição de cadastro, não de auditoria. Guarda valores antes e depois, inclusive e-mail.

## 2. Meios de registro que existem

### 2.1 `log_disco()`: arquivo por dia (`bibliotecas/log.php:408`)

Grava `[data hora] texto` em `logs/<nome>-AAAA-MM-DD.log`. Limites vistos no código:

- Lê o arquivo inteiro e regrava sem trava: duas requisições simultâneas podem perder linhas.
- Com `$_GESTOR['debug']` ligado, imprime na tela e **não grava**.
- Data no fuso do PHP, sem indicação de fuso.
- Falha de escrita vai só para o `error_log`.
- `pruneOldUpdateLogs()` (`controladores/atualizacoes/atualizacoes-sistema.php:1041`) só limpa logs de atualização. Não encontrei limpeza dos logs de auditoria: crescem sem prazo.

### 2.2 Tabela `historico` (`db/migrations/20250723165441_create_historico_table.php`)

- **Colunas:** `id_usuarios` (padrão 1), `id_hosts_usuarios`, `id_hosts`, `modulo`, `id`, `versao`, `campo`, `opcao`, `filtro`, `alteracao`, `alteracao_txt`, `valor_antes`, `valor_depois`, `tabela`, `data`, `controlador`.
- **Gravação:** `interface_historico_incluir()` (`bibliotecas/interface.php:629`) e `log_debugar`, `log_controladores`, `log_usuarios`, `log_hosts_usuarios` (`bibliotecas/log.php:60`, `123`, `202`, `281`).
- **Leitura:** lista paginada no rodapé da edição de cada registro, filtrada por módulo e id (`bibliotecas/interface.php`, a partir da linha 745). Não há consulta geral.

Por que não serve como registro de auditoria:

- Não tem resultado, canal nem `INSTALACAO_ID` (`id_hosts` é o hospedeiro, outro conceito). A migration não cria índice.
- `id_usuarios` tem padrão 1: evento gravado sem autor (ex.: `log_controladores`) aparece como da conta 1.
- `two_factor_historico()` grava o titular como autor mesmo quando quem agiu foi o servidor (`bibliotecas/2fa.php:668`).
- Guarda dado pessoal em claro: e-mail antes e depois (`modulos/usuarios/usuarios.php:909`, `modulos/perfil-usuario/perfil-usuario.php:418`), nome e login.
- Não registra recusa.

### 2.3 Tabelas de estado com valor de histórico

São fonte de verdade do estado, não registro de eventos: `usuarios_administracao`, `usuarios_passkeys`, `usuarios_api_tokens`, `cadastro_convites`, `usuarios_exclusoes`, `atualizacoes_execucoes`, `atualizacoes_choques`, `api_rate_limits` (contagem de recusas).

## 3. Fontes por classe de evento

Modelo comum: autor (A), instalação (I), canal (C), recurso (R), horário (H), resultado (S), diferença (D).

### 3.1 Concessões

| Evento | Onde é emitido | Destino | Tem | Falta |
| --- | --- | --- | --- | --- |
| Conceder ou revogar vínculo | `bibliotecas/autoridade-administrativa.php:1342`, `1380` | log `autoridade-administrativa` | A, R, H, S | I, C, D |
| Estado do vínculo | tabela `usuarios_administracao`: `uid`, `id_usuarios`, `instalacao_id`, `estado`, `origem`, `id_usuarios_autor`, `motivo`, `criado_em`, `encerrado_em`, `id_usuarios_encerrou`, `motivo_encerramento`, `lacre` | banco | A, I, C parcial (`origem`), R, H | S (não guarda recusa) |
| Vínculo recusado na tela | `modulos/usuarios/usuarios.php:192` | log | A, R, H, S | I, C, D |
| Vínculos lacrados de novo | `autoridade-administrativa.php:1664` | log | H, S, total | A, I, C |
| Publicação pela API: alterada, falhou, **`publicacao-incerta`** | `modulos/admin-environment/admin-environment.php:2551` | log | A, H, S, D (perfis incluídos e retirados) | I, C |
| Publicação recusada | `admin-environment.php:1347`, `2472` | log | A, H, S, D | I, C |
| Conta alterada ou recusada | `modulos/usuarios/usuarios.php:45`, `49` | log | A, R, H, S, D (nomes dos campos) | I, C |
| Perfil alterado ou recusado, padrão alterado | `modulos/usuarios-perfis/usuarios-perfis.php:91`, `92`, `96` | log | A, R, H, S | I, C, D (quais permissões mudaram) |
| Módulos do perfil antes e depois | `usuarios-perfis.php:1395` | `historico` | A, R, H, D | I, C, S |
| Catálogo de módulos e operações | `autoridade-administrativa.php:942` | log | A, R, H, S | I, C, D |
| Pacote de plugin autorizado ou recusado | `bibliotecas/plugins-installer.php:566` | log | A, R, H, S | I, C, D |
| Convite gerado, revogado, recusado, concluído | `admin-environment.php:835`, `889`; `perfil-usuario.php:3825`, `4249`; `perfil-usuario.ajax.public.php:70` | log `cadastro-convite` e tabela `cadastro_convites` | A, R, H, S | I, C |
| Suspender, reativar, editar ou excluir membro de equipe | `bibliotecas/usuario.php`, até a linha 2538 | não encontrei evento | nada | tudo |

`publicacao-incerta` ocorre quando o `.env` foi trocado e o banco não confirmou (`autoridade_publicacao_gravar()`, retorno `incerta`). O resultado é "não se sabe": o modelo comum precisa de um quarto resultado além de feito, recusado e falhou. O mesmo caso aparece em `ambiente_segredos_auditar` com o prefixo `resultado-incerto:`.

### 3.2 Fatores: 2FA e passkeys

| Evento | Onde é emitido | Destino | Tem | Falta |
| --- | --- | --- | --- | --- |
| Segundo fator ativado, trocado, desativado, código usado, códigos refeitos, recuperado; passkey adicionada e revogada | `two_factor_notificar()`, `bibliotecas/2fa.php:662`; as passkeys chegam por `perfil_usuario_passkey_sucesso()` | log, `historico` do titular e e-mail | R, H; A implícito (o titular) | I, C, A explícito |
| Recuperação pelo servidor | `autoridade-administrativa.php:1493` | log | A (0 = servidor), R, H, S | I, C |
| Entrada por passkey recusada | `modulos/perfil-usuario/perfil-usuario.ajax.public.php:131` | log | H, S | I, C, R |
| Política `AUTH_2FA_ADMIN_REQUIRED` | `admin-environment.php:2576` (é chave de controle: `bibliotecas/ambiente-entrada.php:35`) | log `ambiente-segredos` | A, H, R | I, C, D |
| Código errado ou limite atingido | não encontrei evento; só contador em arquivo | nenhum | nada | tudo |

A recuperação pelo servidor gera **duas** linhas: `segundo-fator-recuperado` e `segundo-fator evento=recuperado`.

### 3.3 Sessões e bloqueio de conta

| Evento | Onde acontece | Registro |
| --- | --- | --- |
| Encerrar uma sessão | `usuario_sessao_revogar()`, `bibliotecas/usuario.php:843`; tela em `perfil-usuario.php:6031` | nenhum. A função devolve `true` mesmo sem linha apagada |
| Encerrar as outras sessões | `usuario.php:869`; `perfil-usuario.php:6051` | nenhum |
| Encerramento por conta alterada, vínculo revogado ou fator mudado | `usuario_acessos_encerrar()` (`usuario.php:2470`), `autoridade_vinculo_acessos_encerrar()`, `two_factor_encerrar_acessos()` (`2fa.php:613`) | indireto, pelo evento da causa; sem quantidade |
| Abertura de sessão | `usuario.php:257`, tabela `usuarios_tokens` | só enquanto a sessão existe: a linha é apagada ao encerrar |
| Bloqueio por tentativas | tabela `acessos` (`bibliotecas/autenticacao.php:880`, `956`, `1051`) | só o estado atual, por IP; sem conta |
| Modo de autorização (observação ou bloqueio) | `autoridade-administrativa.php:1634` | log, sem autor |
| Recusa em módulo protegido | `admin_recusa_contar()`, `bibliotecas/administracao-vinculo.php:690` | contagem diária em `api_rate_limits` (canal, módulo, motivo e conta) |

### 3.4 PAT

| Evento | Onde acontece | Registro |
| --- | --- | --- |
| Criar | `usuario_api_token_gerar()`, `usuario.php:1354` | só a linha em `usuarios_api_tokens` |
| Revogar pelo titular | `usuario_api_token_revogar()`, `usuario.php:1501` | `status='R'` e `data_modificacao`; sem autor nem motivo |
| Revogar pelo servidor | `autoridade-administrativa.php:1493` (`chaves-revogadas`) | log, com quantidade |
| Revogar junto com o vínculo ou a conta | `autoridade-administrativa.php:1428`; `usuario.php:2481` | só o `status`; o evento da causa não diz quantas |
| Usar em ferramenta MCP | `mcp_auditar()`, `bibliotecas/mcp.php:555` | log `mcp-audit`: conta, id do token, ferramenta, módulo, resultado e duração |

### 3.5 Configuração

| Evento | Onde é emitido | Registro |
| --- | --- | --- |
| Segredo trocado, limpo ou rotacionado; passe do site restrito | `ambiente_segredos_auditar()`, `bibliotecas/ambiente-segredos.php:182`; chamadas em `admin-environment.php:2573`, `2732`, `2893`, `2901`, `2971`, `3003` | log: nome da chave, ação e operador |
| Chave de controle mudou | `admin-environment.php:2576`; `modulos/admin-comunicacao/admin-comunicacao.php:399` | log, só o nome |
| **Demais chaves do Ambiente** | `admin_environment_env_write()` | nenhum |
| Cadastro público ligado ou desligado | `admin-environment.php:659` | log, com o valor `true` ou `false` |
| Redirecionamento de e-mail | `bibliotecas/comunicacao.php:302` | log, sem endereço |
| Modo, limite e retenção da Comunicação | `admin-comunicacao.php`, `admin_comunicacao_ajax_salvar()` | nenhum |
| Variáveis de módulo | `bibliotecas/configuracao.php:395`; recusa na linha 223 | `historico` só diz que as variáveis mudaram, sem dizer quais |
| Variáveis de hospedeiro | `configuracao.php:952`, `1006` | `historico`, com o texto da alteração |
| Rotinas do cron | `modulos/admin-cron/admin-cron.php:373` a `574` | não encontrei evento |

## 4. Dados sensíveis nas fontes atuais

| Dado | Onde está | Pode ir para a auditoria? |
| --- | --- | --- |
| Segredo TOTP e hashes de recuperação | `usuarios.two_factor_secret`, `two_factor_recovery_codes` | Nunca |
| Hash e prefixo do PAT | `usuarios_api_tokens.token_hash`, `token_prefix`. O prefixo traz 8 caracteres reais da chave | Nunca; usar o id numérico |
| Identificador de sessão | `usuarios_tokens.pubID`, `pubIDValidation` | Nunca |
| IP completo e user-agent | `usuarios_tokens`, `oauth2_tokens`; IP também em `acessos` | Não |
| Credencial e chave pública da passkey | `usuarios_passkeys.credencial_hash`, `registro` | Nunca |
| Digest do convite | `cadastro_convites.token_digest` | Nunca; usar a geração |
| Lacre do vínculo | `usuarios_administracao.lacre` | Não; usar o `uid` |
| Motivo em texto livre | `usuarios_administracao.motivo`, `motivo_encerramento` | Não copiar: pode trazer nome de pessoa |
| E-mail, nome e login | `historico.valor_antes`, `valor_depois` | Não copiar |
| Valores do `.env` | nenhum log de segredos os guarda | Nunca |

As funções de auditoria atuais já filtram caracteres e gravam ids e nomes de chave. Não encontrei segredo gravado por elas.

## 5. Como é lido hoje

| Fonte | Leitura |
| --- | --- |
| Logs de auditoria | nenhuma tela; só acesso ao servidor |
| `historico` | rodapé da edição de cada registro |
| `usuarios_administracao` | situação na edição da conta e `c2f admin:inventory` |
| Recusas contadas | `c2f admin:inventory` |
| Sessões, PATs e passkeys | só o titular, no próprio perfil |

## 6. Lacunas

| # | Lacuna | Classe | Nesta onda? |
| --- | --- | --- | --- |
| L1 | Não há registro consolidado consultável | todas | sim |
| L2 | Nenhum evento diz a instalação | todas | sim |
| L3 | Nenhum log diz o canal, exceto o do cadastro público | todas | sim |
| L4 | PAT criado ou revogado pelo titular não gera evento | PAT | sim |
| L5 | Sessão encerrada pelo titular não gera evento | sessões | sim |
| L6 | Chaves comuns do Ambiente mudam sem registro | configuração | sim, só os nomes |
| L7 | Resultado incerto não tem lugar próprio | concessões, configuração | sim |
| L8 | Log pode perder linhas e some no modo debug | todas | sim, com a tabela |
| L9 | Autor errado no `historico` (padrão 1; titular no lugar do servidor) | fatores | na tabela nova, sim; corrigir o `historico`, não |
| L10 | Mudança de perfil não diz quais permissões mudaram | concessões | não |
| L11 | Equipe, cron, Comunicação e variáveis sem evento detalhado | concessões, configuração | não |
| L12 | Falhas de entrada e bloqueio não ligam a conta | sessões, fatores | não |
| L13 | Logs de auditoria sem prazo de guarda | todas | não |

## 7. O que não foi possível conferir

- As requisições REQ-391, 402, 409, 421, 422, 433 e 435 **não têm arquivo** nesta worktree. Existem as REQ-437, 439 e 442, das quais li o começo, e um trecho do `BATCH-452`. Os lotes antigos em `memory/implementation/` não foram lidos: o inventário vem do código e dos comentários com o número da requisição.
- O conteúdo real de logs e tabelas do Lab.
