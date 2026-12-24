---
id: "BATCH-422"
req: "REQ-412"
title: "Ambiente: resumo, autorização e proteção de entrada nas configurações críticas"
status: "implemented-pending-homologation"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-422 — REQ-412: Ambiente e confirmação de mudanças críticas

Executor B da Onda 3 (BATCH-419). Modelo: Opus 5.6. Sem commit, deploy, Lab ou migration. Revisão independente concluída (seção no fim); homologação humana pendente.

## Antes e depois

| Situação | Antes | Depois |
| --- | --- | --- |
| Login, 2FA, acesso restrito, cadastro, `EMAIL_ACTIVE`, remetente, CAPTCHA, limpeza do HTML e parâmetros do PayPal | bastava ter o módulo | operação `gerenciar-segredos-ambiente`, resumo confirmado e senha recente |
| Servidor SMTP, domínios e aplicativos do login social | operação e senha | iguais, agora também com o resumo |
| Lista de perfis que deixa os administradores fora do site | só o perfil de quem salva era conferido | 409 `ENTRADA_RESTRITA`, sem escrita |
| Desligar o último meio de entrada, ou exigir 2FA sem método que funcione | gravava | 409 `ENTRADA_SEM_METODO`, sem escrita |
| Uma aba desliga o envio de e-mails enquanto outra desliga a senha | as duas gravavam | a segunda é recusada com o arquivo travado |
| Atualizador acrescenta chaves ausentes | sem trava; podia sobrepor a gravação do painel | mesma `.env.lock`, cálculo sob a trava, troca atômica |
| `.env` com `CHAVE =` ou recuo | o atualizador a julgava ausente e duplicava com o valor do modelo | reconhecida |

Nome do site, logos, idiomas, nome do remetente, prazos do JWT, robôs, indexação e modo do Turnstile seguem livres para quem tem o módulo.

## Como funciona

- `admin_environment_criticas()` é a lista única, por assunto. Nenhuma operação nova e nenhuma concessão: a vigente já é semeada só para `administradores`.
- Ordem no servidor: operação, proteção de entrada, fila do redirecionamento, resumo (`MUDANCA_CONFIRMAR`), senha, e tudo o que depende do arquivo outra vez sob a trava. A confirmação é um HMAC da pessoa e dos valores antes e depois: não serve para outra mudança. Cancelar é não repetir o pedido.
- O resumo mostra campo, valor anterior, valor novo e efeito. Segredo não entra nele; valor que depende de outra variável do `.env` aparece só como "depende de outra variável".
- Redirecionamento, `APP_ENV` e reabertura do cadastro mantêm a pergunta própria e não repetem no resumo.
- Proteção de entrada: ao menos um administrador efetivo (`autoridade_administradores()`) precisa passar pela restrição e ter um meio que funcione. Código por e-mail conta só com envio ligado e servidor preenchido; Google e Meta, só testados. O segundo fator segue as regras da REQ-411. Só recusa o que piora, para não travar o conserto. Leitura impossível recusa com 503.
- O projeto substitui a decisão pelo filtro `entrada.decidir` (namespace `admin-environment`); resposta fora do formato recusa.
- `ambiente_env_transformar()` é o escritor único do `.env`, usado pelo painel e pelo atualizador. Mantém dono e grupo: rodando como root, o atualizador não deixa o `.env` nem a trava fora do alcance do servidor web.

## Correções da revisão independente (R2)

| Achado | Depois |
| --- | --- |
| 412-1 Turnstile sem as duas chaves fechava senha e código | recusado com `ENTRADA_SEM_METODO`, ao ligar e ao limpar uma das chaves em uso |
| 412-2 `SITE_RESTRICTED_ACCESS=1`, `on`, `yes` ou `TRUE` escapava | `admin_environment_ligado()` lê cada chave como o runtime; usada na tela, no resumo e nas proteções. A tela também corrige `EMAIL_ACTIVE`, reCAPTCHA, idiomas e robôs |
| 412-3 reCAPTCHA antigo desligado sem a operação | compara com o provedor em vigor; a tela mostra Google |
| 412-4 resumo escondia mudança em lista longa | domínios e perfis mostram o que entra e o que sai; valor longo aparece a partir da diferença |
| 412-5 passe do site restrito e troca do SALT | operação e senha recente, com registro em log. Esquecer só este navegador segue livre |
| 412-6 bytes inválidos | 422, e a confirmação usa os bytes exatos |
| 412-7 confirmação sem prazo | 10 minutos |
| 412-8 `export CHAVE=` e `'CHAVE'=` no atualizador | reconhecidos |
| 412-9 `.env` como link simbólico | continua link |
| 412-10 teste do login social trocava o aplicativo sem resumo | mostra o mesmo resumo antes da senha |
| 412-11 redirecionamento com código por e-mail como único meio | recusado no Ambiente e em Comunicação |
| Campos críticos editáveis para quem não pode mudá-los | aviso junto de cada campo; continuam editáveis e a recusa é do servidor |
| `PADRAO_PUBLICA` (pendência da BATCH-423) | 409 com o texto próprio |

- Turnstile com chave preenchida e errada: só o aviso do resumo. O Ambiente não guarda resultado de teste do Turnstile, então exigir teste aprovado seria mudança maior.
- O reCAPTCHA sem chaves não conta como bloqueio: no login ele só aparece depois de falhas.

### Revalidação

- **R-1:** a tela de Comunicação grava a mesma `MAIL_REDIRECT_TO` e agora passa pela mesma proteção, antes da confirmação e outra vez sob a trava. As funções puras, a lista de chaves críticas e o código de cada recusa saíram do módulo para `gestor/bibliotecas/ambiente-entrada.php`, com os mesmos nomes; não há regra duplicada.
- **R-2:** a recusa e a documentação dizem para trocar antes o fator por e-mail pelo aplicativo autenticador, no perfil. Com a troca, as duas telas aceitam.
- **R-4:** testes para vencimento e teto da confirmação, com assinatura verdadeira. O link simbólico roda no Linux.

| Quem grava o `.env` | Situação |
| --- | --- |
| Ambiente: Salvar e lista de publicação | protegido |
| Comunicação: Salvar | corrigido (R-1) |
| Ambiente: teste do login social | só marca como testado o provedor que passou; não tira meio de entrada |
| Ambiente: trocar o SALT do passe | não mexe em login; pede operação e senha |
| Contas: limite dos PATs (`autoridade_*`) | só a lista e os limites de publicação |
| Atualizador do sistema | só acrescenta chave ausente, com valor igual ao padrão do runtime |
| `EnvSetCommand` (CLI) e `host_manager_distributed_env_write` (Site) | fora do painel desta instalação; sem a proteção. Não alterados |

## Efeito em instalação existente

- Administradores com a operação: ganham o resumo e a senha. Perfil que só tem o módulo: perde as chaves críticas e recebe a lista do que não pode mudar.
- Perfil de administrador renomeado, ou painel em um terceiro idioma, sem a operação semeada: as chaves críticas ficam recusadas até alguém conceder a operação. Conta sem senha local (só Google ou Meta) precisa definir uma antes.

## Arquivos

- `gestor/modulos/admin-environment/admin-environment.php`, `.js`, `.json` (1.0.24; textos em pt-br e en)
- `gestor/bibliotecas/ambiente-env.php`, `gestor/controladores/atualizacoes/atualizacoes-sistema.php`
- `ai-workspace/{pt-br,en}/docs/reference/modules/admin-environment.md`
- Testes novos: `tests/Integration/AmbienteCriticasReq412IntegracaoTest.php`, `tests/Unit/PHP/AmbienteEntradaReq412Test.php`, `tests/Unit/PHP/MergeEnvReq412Test.php`
- Revalidação: `gestor/bibliotecas/ambiente-entrada.php` (nova), `gestor/modulos/admin-comunicacao/admin-comunicacao.php` e `Req354AdminComunicacaoRbacTest` (bibliotecas da proteção)
- Após a revisão: casos novos em `admin-environment-segredos-req378.test.js` e `AmbientePublicacaoReq404IntegracaoTest`. Ajustados: `AmbientePerfisApiReq391IntegracaoTest`, `AmbienteSegredosReq378IntegracaoTest` (perfil padrão), `SiteAcessoRestritoReq163Test` e `RedirecionamentoFilaReq407IntegracaoTest` (aceita banco `c2f_onda<n>_`)
- Testes ajustados ao novo contrato (resumo e senha): `AmbienteSecoesReq407IntegracaoTest`, `AmbienteSegredosReq378IntegracaoTest`, `AmbienteFormulario`, `admin-environment-secoes-req407.test.js`

## Testes

Código anterior: integração da REQ-412 com 10 falhas em 10; `MergeEnvReq412Test` com 3 falhas em 4. Depois:

| Conjunto | Resultado |
| --- | --- |
| `AmbienteCriticasReq412IntegracaoTest` (HTTP real, SQLite descartável) | 11 OK, 365 asserções |
| `AmbienteEntradaReq412Test` e `MergeEnvReq412Test` | 3 e 4 OK |
| Integração 407, 378, 391 e 404 | 17, 22, 9 e 8 OK |
| `RedirecionamentoFilaReq407IntegracaoTest` | 11 passaram, 11 pulados (sem MariaDB) |
| PHP da área e vizinhos (843, com filtro) | 785 passaram, 50 pulados, 8 falhas esperadas pelo novo contrato; os 3 arquivos de teste foram ajustados e passaram ao repetir |
| Vitest do Ambiente e guarda da UI 3.0 (10 arquivos) | 84 OK; depois, 1 caso novo no arquivo da REQ-407: 7 OK |
| Linux, `.env` de `www-data`: escrita como root e 4 escritores simultâneos | dono e modo mantidos, nenhuma linha perdida |

Depois da revisão:

| Conjunto | Resultado |
| --- | --- |
| 10 casos novos contra o código anterior | 10 reprovam |
| `AmbienteCriticasReq412IntegracaoTest` | 24 OK, 543 asserções |
| Revalidação: 3 casos novos contra o código anterior | 3 reprovam |
| Guardas quebradas de propósito: vencimento, teto, proteção em Comunicação (ausente e só antes da trava), link simbólico (Linux) | as 5 reprovam |
| Revalidação: integração vizinha no Windows | 9 arquivos (378, 391, 404, 406, 407, 411, 412, 414), 154 testes: nenhuma falha, 11 pulados por falta do MariaDB no Windows, que passaram no Linux |
| Revalidação: unitários da área e vizinhos | 351, sem falha, 3 pulados (link simbólico; Lab Linux: 2) |
| Revalidação: Vitest de Comunicação e Ambiente | 90 OK em 10 arquivos |
| Revalidação: fila do redirecionamento no MariaDB 11.8 | 22 OK, 672 asserções, nenhum pulado |
| `AmbienteEntradaReq412Test` | 4 OK |
| `MergeEnvReq412Test` | Linux: 6 OK. Windows: 5 OK e 1 pulado (não cria link simbólico) |
| Confirmação presa à pessoa, guarda quebrada de propósito | reprova |
| Regressão de integração (374 a 414, da área) | 17 arquivos, 262 testes: 224 OK, nenhuma falha e 38 pulados, todos por falta do MariaDB no Windows; os 38 passaram no MariaDB 11.8. Um teste da REQ-378 falhou na primeira passada pelo perfil padrão (REQ-413); ajustado, o arquivo passou inteiro (22) |
| `tests/Unit/PHP` completo | 3034 testes, 3 falhas, 15 pulados. Duas falhas eram testes presos ao texto antigo, ajustados e OK; a outra é derivado `.min.js` a gerar |
| Vitest do Ambiente, do Perfil e afins | 149 OK em 15 arquivos |
| MariaDB 11.8 (Linux): fila do redirecionamento, REQ-404 e REQ-405 | 22, 19 e 37 OK, nenhum pulado |

Motivos dos pulados na suíte unitária: falta de `bash`/`jq` no PHP do Windows (8), ferramentas do Lab Linux (3), sem `posix` (1), GD sem PNG (1), há `.env` em `autenticacoes/` (1) e link simbólico (1).

Cobertos: sem a operação, resumo e confirmação de outra mudança, senha errada e vencida, restrição incompatível, último meio de entrada, 2FA sem método, instalação já quebrada, administradores ilegíveis, valor que depende de segredo, mudança simultânea em outra seção, filtro do projeto, atualizador concorrente e falha de trava.

Nos testes do executor não houve navegador, E2E, Lab nem suíte completa; o E2E e a regressão vieram no fechamento.

- **E2E no fechamento (operador T, Claude Sonnet 5.6, 22/12):** `req378-segredos.spec.js` passou a verificar o resumo da porta SMTP (conteúdo, cancelar não grava) e, em "perfis da API", a recusa do perfil padrão e a concessão a um perfil comum (`parceiros`, semeado em `SegredosHttpIsoladoServir.php`): 9/9; `req385-convite`: 7/7, no Chromium.

## Limites e pendências

- A proteção não confirma que o Google ou a Meta têm conta com o e-mail do administrador, nem que o servidor SMTP entrega. O resumo avisa.
- Mudar perfis ou contas depois, em outra tela, pode deixar a restrição sem administrador: a proteção vale no Salvar do Ambiente e de Comunicação.
- `cli/src/Commands/EnvSetCommand.php` ainda grava o `.env` sem a trava. Fora do escopo.
- O aviso junto do campo não foi visto em navegador. Deixar o campo só para leitura exigiria redesenhar os controles.

## Revisão independente

R2 (Opus 5.6). Primeiro veredito: **reprovado** (412-1: Turnstile sem chave secreta fechava o login; 412-2: acesso restrito com `1`, `on`, `yes` ou `TRUE` escapava; 412-3: reCAPTCHA antigo desligado sem a operação). O executor B corrigiu e, na revalidação, fechou R-1 (Comunicação gravava `MAIL_REDIRECT_TO` sem a proteção), R-2 e R-4. Veredito final: **aprovado** para o dev1, com a conferência prévia do `.env` e da operação `gerenciar-segredos-ambiente` dos administradores.

O que ficou: `EnvSetCommand` grava o `.env` sem a trava; o aviso na tela não foi visto no navegador pelo executor.

## Regressão integrada

Operador T (Claude Sonnet 5.6), 22/12, sobre a composição `main` (26ba1b11e) + Sistema, sem Temas, em Linux (PHP 8.5.12): PHPUnit 3445 testes, 3386 passam, 59 pulados, 0 falhas; MariaDB 68/68 e mais 9/9 do instalador de plugin (REQ-413); Vitest 1500/1500; E2E em Chromium, depois do ajuste das especificações, `req378-segredos` 9/9 e `req385-convite` 7/7. Dos pulados, 54 pedem MariaDB e passaram nas rodadas próprias, exceto 3 de `PublisherIndexWidget` (pedem o banco `conn2flow_test`); os outros 5 são antigos. Os números são do conjunto, não só deste lote.

## Derivados gerados

`admin-environment.json` e `.min.js`, manifesto de minificação, `VariaveisData.json` e allowlist do Demo (incluída `bibliotecas/ambiente-entrada.php`). Nenhum registro removido (DEC-136). Sem commit nem publicação; homologação humana pendente.

## Publicação no dev1 (22/12/2026)

Publicado só em `dev1-conn2flow.local`, às 19:37–19:38, sem reversão; os demais Labs seguem na Onda 2. Provado no dev1 o resumo e o cancelar; confirmação e aviso de campo restrito não testados. Homologação humana pendente. Consolidado: BATCH-419, na árvore de governança.
