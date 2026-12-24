---
id: "BATCH-421"
req: "REQ-411"
title: "Segundo fator no login por código de e-mail"
status: "implemented-pending-homologation"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-421 — REQ-411: segundo fator no login por código de e-mail

Executor B da Onda 3 (BATCH-419). Modelo: Opus 5.6. Sem commit, deploy ou Lab. Revisão independente concluída (seção no fim); homologação humana pendente.

## Antes e depois

| Situação | Antes | Depois |
|---|---|---|
| Conta com fator por aplicativo entra por código de e-mail | Entrava só com o e-mail | Depois do e-mail, pede o aplicativo ou um código de recuperação |
| Instalação exige fator e a conta não configurou | Entrava só com o e-mail | Configura o aplicativo antes de entrar |
| Conta cujo fator é o e-mail, ou instalação que só aceita e-mail | Um código | Um código (igual) |
| Sem exigência | Um código | Um código (igual) |
| Código de recuperação no lugar do código de e-mail | Entrava só com ele, em qualquer conta | Só na conta cujo fator é o e-mail; nas demais vale apenas na segunda etapa |
| Pedir o código de e-mail | Zerava o contador de falhas do IP sem provar nada; código errado não contava | Só o código certo zera; o errado conta como senha errada |
| "Cancelar e voltar ao login" | Não encerrava o desafio, e o login seguinte podia ir para a saída | Encerra o desafio e volta ao login |
| Campo da segunda etapa | Limitado a 6 caracteres: o código de recuperação (`XXXX-XXXX`) não cabia | Aceita 9 |

## Como decide

- Senha, social e código de e-mail usam a mesma função, `perfil_usuario_2fa_interceptar()`, agora sobre `two_factor_exigencia()` da REQ-406. Sem conseguir ler a conta, ninguém entra (antes, a falha de leitura liberava).
- Outro código para a mesma caixa não acrescenta prova. Por isso o código de e-mail conclui sozinho só quando o e-mail é o fator da própria conta ou o único método da instalação. Havendo aplicativo disponível, a configuração exigida depois do e-mail oferece só o aplicativo.
- O desafio pendente fica numa variável de sessão só (`pending_2fa`), para conta e etapa mudarem juntas. Em variáveis separadas, dois pedidos simultâneos podiam juntar a conta de um com a etapa já vencida do outro.
- Na segunda etapa vale o fator atual da conta. Se ele foi ligado em outra janela durante a configuração, passa a ser exigido e o segredo não aparece.
- O limite `AUTH_2FA_MAX_ATTEMPTS` soma as duas etapas. A sessão registra `email_code+2fa`.
- `AUTH_2FA_METHOD_EMAIL=false` passa a valer também contra formulário forjado na configuração, inclusive depois da senha.
- Código de e-mail continua abrindo sessão só do navegador. "Permanecer conectado", da senha, só vale depois da última etapa.

## Correções da revisão independente (R2)

| Achado | Antes | Depois |
|---|---|---|
| 411-1 segredo do aplicativo | nascia na conta e era reaproveitado por quem configurasse depois | nasce em cada desafio (login) ou sessão (perfil) e só vai para a conta junto com a ativação, com o código certo |
| Ativar no perfil com um fator já ativo | trocava o fator sem senha | recusado: é preciso desativar antes |
| 411-2 consulta do recibo | não achava tipo `NULL` ou vazio, nem códigos `null` ou `{}` | corrigida abaixo e conferida no MariaDB |
| 411-4 linha duplicada de `pending_2fa` | uma sobrava | todas são apagadas |
| 411-5 primeira etapa provada | valia enquanto a sessão durasse | vale 15 minutos |

- Desafio aberto na versão publicada (variáveis de sessão separadas) recomeça pelo login, sem erro. O gravado por este lote antes da revisão continua: ganha hora e segredo novos e pede outro código.
- 15 minutos, e não os 300 s da API, porque a pessoa pode precisar instalar o aplicativo. Está em `perfil_usuario_2fa_prazo()`.
- O segredo antigo que já estiver numa conta sem fator fica no banco, sem uso, até a próxima ativação.

## Arquivos

- `gestor/modulos/perfil-usuario/perfil-usuario.php` e `perfil-usuario.json` (1.7.13; página `signin-2fa` 1.11; variáveis `login-2fa-email-confirmed`, `login-2fa-unavailable` e `login-2fa-expired` em pt-br e en).
- `gestor/modulos/perfil-usuario/resources/{pt-br,en}/pages/signin-2fa/signin-2fa.html` (link de cancelar).
- `ai-workspace/{pt-br,en}/docs/reference/modules/perfil-usuario.md` (um parágrafo).
- Testes novos: `tests/Integration/LoginCodigoEmailSegundoFatorReq411Test.php`, `tests/Unit/PHP/InterceptarSegundoFatorReq411Test.php`. Ajustado: `tests/Unit/PHP/SessoesIpMetodoLoginReq326Test.php` (nomes da variável de sessão).
- API do app, `2fa.php`, `usuario.php` e `autenticacao.php` não mudaram. Sem migration.

## Testes

| Execução | Resultado |
|---|---|
| Integração REQ-411, código anterior | 15 testes, 11 falhas (prova negativa; uma delas também por asserção do teste, corrigida depois) |
| Integração REQ-411, depois | 15 testes, 200 asserções, OK |
| Integração REQ-406 (API do app, sessão, perfil) | 21 testes, 232 asserções, OK |
| Unitários vizinhos: perfil, 2FA, social, OAuth, PAT, distribuído, sessões e o novo da REQ-411 | 925 testes, 7909 asserções, OK |
| Integração REQ-391, 385, 375 e 374 | 9, 20, 4 e 3 testes, OK |
| Integração REQ-405, na árvore em uso | Contas: 3 falhas em 16. Autoridade: 1 falha e 18 pulados em 37 |
| Integração REQ-405, este lote sobre a fotografia dos arquivos dos vizinhos | Contas: 16 OK. Autoridade: 37, sem falha, 18 pulados |
| Vitest: 10 arquivos | 141 OK, 1 falha: `usuarios-perfis.js`, em edição pelo lote 410 |

Depois da revisão:

| Execução | Resultado |
|---|---|
| Casos novos contra o código anterior | 3 de 4 reprovam; o desafio antigo passa, é guarda de compatibilidade |
| Integração REQ-411 | 22 OK, 285 asserções |
| Revalidação: conta dona do segredo no perfil e aplicativo desligado no meio, guardas quebradas de propósito | as 2 reprovam |
| Guardas quebradas de propósito (condição da matrícula, limpeza das linhas) | as 2 reprovam |
| Consulta do recibo e matrícula condicional no MariaDB 11.8 | OK |
| Regressão | ver "Regressão integrada" |

As falhas da REQ-405 vinham de arquivos em edição por outros lotes; a regressão integrada passou sem falhas. Os 18 pulados pedem MariaDB.

O login social foi provado pela função de decisão e pelos testes existentes, não por um provedor real. Neste lote o MariaDB cobriu só a consulta e a matrícula; navegador e Lab não foram executados. O envio de e-mail está desligado na instalação de teste; o código é lido do banco descartável.

## Recuperação e risco para o último administrador

Meios de entrada que continuam: senha, social e código de e-mail, cada um seguido do fator exigido, e os códigos de recuperação na segunda etapa.

**Risco:** o código de e-mail era, na prática, a saída de quem perdeu o aplicativo e não tem códigos de recuperação. Essa saída fecha. Redefinir a senha não desliga o fator. Não têm códigos: contas configuradas na própria tela de login (ela não os gera nem mostra) e contas anteriores à REQ-119. Se for o único administrador, só o banco resolve.

Antes de publicar em cada instalação, conferir (só leitura):

```sql
SELECT id_usuarios, id_usuarios_perfis FROM usuarios
WHERE status='A' AND two_factor_enabled=1 AND COALESCE(two_factor_type,'')<>'email'
  AND (two_factor_recovery_codes IS NULL OR two_factor_recovery_codes IN ('','[]','null','{}'));
```

Sem a coluna de códigos (migration pendente), toda conta com aplicativo está em risco. A consulta não separa quem administra: conferir pelo perfil.

Conta listada que administra deve confirmar que tem o aplicativo ou refazer o segundo fator no perfil, que gera os códigos. Até essa conferência, manter só em teste isolado.

## Pendências

- Publicar junto os derivados gerados (ver abaixo): sem as variáveis novas, os dois avisos não aparecem.
- Página `signin-2fa` personalizada num projeto mantém o link antigo de cancelar (`signout/`).
- Quem estiver no meio do segundo fator na hora da publicação recomeça pelo login.
- **Decisão humana (R-3, anterior ao lote):** o código de recuperação permite entrar, mas não desativar o fator: `seguranca-2fa-desativar` só aceita o código do aplicativo. Quem perdeu o aparelho entra e não consegue trocá-lo sozinho. Não implementado.
- Fora do escopo: a configuração na tela de login não entrega códigos de recuperação; no celular, o teclado numérico do campo não tem letras para digitá-los; o reenvio do código de e-mail não tem limite; um TOTP aceito pode ser repetido na janela dele.
- **Decisão humana (411-3):** com 2FA exigido e conta sem fator, quem só tem a caixa de e-mail cadastra o próprio aplicativo e entra. O titular, com a senha certa, fica preso na segunda etapa e sem códigos de recuperação. Sugestão da revisão: com senha local e login por senha ligado, pedir a senha antes da primeira matrícula. Em qualquer caso, entregar os códigos de recuperação nessa tela. Não implementado.
- Decisão humana: conta cujo fator é o e-mail entra por código de e-mail com uma prova só. Exigir também a senha seria política nova.

## Revisão independente

R2 (Opus 5.6). Primeiro veredito: aprovado com ressalvas (411-1 e a consulta do recibo, 411-2, antes de publicar). O executor B corrigiu. Veredito final: **aprovado** para o dev1, com a conferência prévia da consulta de administradores em risco (seção de recuperação).

O que ficou: 411-3 (quem só provou o e-mail consegue matricular o aplicativo) é decisão humana; R-3 (código de recuperação deixa entrar, mas não desativa o fator) é anterior ao lote.

## Regressão integrada

Operador T (Claude Sonnet 5.6), 22/12, sobre a composição `main` (26ba1b11e) + Sistema, sem Temas, em Linux (PHP 8.5.12): PHPUnit 3445 testes, 3386 passam, 59 pulados, 0 falhas; MariaDB 68/68 e mais 9/9 do instalador de plugin (REQ-413); Vitest 1500/1500; E2E em Chromium, depois do ajuste das especificações, `req378-segredos` 9/9 e `req385-convite` 7/7. Dos pulados, 54 pedem MariaDB e passaram nas rodadas próprias, exceto 3 de `PublisherIndexWidget` (pedem o banco `conn2flow_test`); os outros 5 são antigos. Os números são do conjunto, não só deste lote.

## Derivados gerados

`PaginasData.json` (`signin-2fa`), `VariaveisData.json`, `perfil-usuario.json` e allowlist do Demo. Nenhum registro removido (DEC-136). Sem commit nem publicação; homologação humana pendente.

## Publicação no dev1 (22/12/2026)

Publicado só em `dev1-conn2flow.local`, às 19:37–19:38, sem reversão; os demais Labs seguem na Onda 2. Parcial no dev1: login abre; tela do segundo fator não vista. Homologação humana pendente. Consolidado: BATCH-419, na árvore de governança.
