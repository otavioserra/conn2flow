---
id: "BATCH-394"
req: "REQ-384"
title: "Chaves de acesso (passkeys): login WebAuthn sob flag desligada"
status: "implemented-pending-homologation"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Passkeys no Perfil e login sem senha, desligados por padrão; publicados só no dev1, com três defeitos visuais por corrigir."
---

# BATCH-394 — REQ-384: chaves de acesso

**Implementado, revisado e publicado só em `dev1-conn2flow.local`, em 24/12/2026.** O recurso nasce e ficou **desligado**. Falta a homologação humana.

Relatório da onda: `conn2flow/memory/implementation/BATCH-445.md` (REQ-435), que também cobre a trava das tarefas do VS Code.

**Antes de ligar:** corrigir os três defeitos abaixo.

## Commits

| Commit | Conteúdo | Arquivos |
| --- | --- | --- |
| `424135b69` | `web-auth/webauthn-lib` no `vendor` | 1489 |
| `6bb7dd64d` | Código e telas | 27 |
| `f8faec3dc` | `.vscode/tasks.json` e teste (REQ-435) | 2 |
| `ef399c6fe` | Arquivos gerados | 20 |

Sem push, merge, tag nem produção.

## O que foi entregue

- Biblioteca `web-auth/webauthn-lib` 5.3.19 (MIT), com 24 pacotes novos. Escolhida por seguir recebendo versões e correções (última em 04/12/2026); `lbuchs/webauthn` não publica desde 07/2024. Fora do pacote da Demo. Attestation `none`.
- Tabela `usuarios_passkeys` (migração `20261224120000`). Nunca guarda biometria nem chave privada.
- Perfil: cadastrar, listar e revogar, com senha recente e aviso por e-mail. Revogação lógica.
- Entrada: "Usar chave de acesso", sem usuário nem senha. Desafio de 300 s e uso único; `userVerification` obrigatória.

## Defeitos conhecidos, não corrigidos

Achados na demonstração. O mandato era uma única publicação. Só aparecem com o recurso ligado.

1. Datas das chaves 3 h adiantadas (`perfil-usuario.php:1533`).
2. O resumo de segurança não lista a chave de acesso entre as formas de entrar.
3. A 393 px em português, o campo do nome da chave fica estreito demais.

## Compatibilidade

| Item | Exigência | Sem ele |
| --- | --- | --- |
| Flag | `AUTH_METHOD_PASSKEY_ACTIVE=true` (só `true` liga) | nada aparece; endpoints respondem 404 |
| `INSTALACAO_ID` | 32 hex no `.env` | indisponível (403), mesmo com a flag ligada |
| `USUARIO_HASH_PASSWORD` | valor próprio, diferente do modelo | indisponível (403) |
| Tabela `usuarios_passkeys` | migração aplicada | indisponível (403); a senha segue igual |
| Endereço | HTTPS, em domínio da instalação (`autenticacoes/` ou `SITE_PARKED_DOMAINS`) | indisponível |
| PHP | 8.2 ou maior, com `openssl`, `mbstring`, `json` | o Core não sobe |

A documentação e o instalador dizem PHP 8.1+, mas o `vendor` já exigia 8.2 antes desta onda.

Com a flag ligada e algo faltando, o Ambiente salva e mostra o que falta.

| Situação | Resultado |
| --- | --- |
| Navegador atual com digital, rosto, PIN ou chave FIDO2 com verificação | cadastra e entra |
| Aparelho sem verificação da pessoa (U2F antigo) | recusado |
| Navegador sem WebAuthn | o botão não aparece; o Perfil explica |
| Outro domínio da mesma instalação | a chave não vale; cadastrar uma por domínio |
| Iframe distribuído e Demo | não aparece; o endpoint recusa |
| Aplicativo e API | fora desta entrega |

## Regras

- Conta comum com segundo fator (próprio ou `AUTH_2FA_REQUIRED`) entra sem segundo desafio.
- Administrador alcançado por `AUTH_2FA_ADMIN_REQUIRED` ainda prova senha e aplicativo.
- Até 20 chaves ativas por conta. Pedidos simultâneos podem passar por poucas unidades.
- A chave não conta como única entrada nem libera desvincular o login social.
- "Permanecer logado" só aparece com o login por senha ligado.

## Recuperação e suporte

| Caso | O que fazer |
| --- | --- |
| Perdeu o aparelho | entrar por senha, código, login social ou outra chave; revogar em Perfil > Segurança |
| Perdeu tudo | redefinir a senha. Isso **não** revoga chaves; a confirmação avisa |
| Já tem 20 chaves | revogar uma que não usa |
| "Única forma de entrar" ao revogar | criar senha ou reativar outro meio |
| Conta só com login social | criar senha por "Esqueci minha senha" antes de cadastrar |
| Entrada recusada | a mensagem é sempre a mesma; o motivo está no log `autoridade-administrativa` |
| Domínio ou `INSTALACAO_ID` mudou | cadastrar de novo |
| Várias falhas | vale o bloqueio por IP da entrada por senha |

O administrador não revoga chave de outra pessoa.

## Reversão

1. `AUTH_METHOD_PASSKEY_ACTIVE=false`: o recurso some na requisição seguinte. Nenhuma chave é apagada e as sessões continuam.
2. Voltar o código: a tabela pode ficar; versões anteriores não a leem.
3. Religar: as chaves não revogadas voltam a valer.

No dev1, o comando que volta código e banco está na seção 6 do BATCH-445. Nunca foi executado.

## Testes e publicação

| Suíte | Resultado |
| --- | --- |
| PHPUnit Core | 3821: 3684 passaram, 136 pulados, 1 falha |
| PHPUnit Site (contrato) | 302: 283 passaram, 19 pulados |
| MariaDB Core e Site | 279 de 279 e 49 de 49 |
| Vitest Core e Site | 1545 de 1545 e 897 de 897 |

- A falha é `ChoquesUtf8mb4Req358Test`, defeito antigo do teste, igual em `c40b5c234`.
- 20 pulados só de Windows foram rodados no Windows: 12 de 12 e 46 de 46.
- Revisão independente aprovada em duas passadas, sem achado grave; seis correções pequenas entre elas.
- Publicação só do Core em 24/12, 08:35:35 a 08:36:05. Backup `/root/req435-dev1/pre-20261224-083135`, restauração ensaiada (191 tabelas, 0 diferenças). Migrations 277 para 278. `db/data` do Site guardado e reposto.
- 44 arquivos do Core são sobrepostos pelo projeto do Site. Dois deles mudaram ou são novos e não chegam ao dev1: o `.env` de exemplo e o manifesto Tailwind.
- Demonstração 51/51, com autenticador virtual, na terceira execução (as duas primeiras caíram por erro do roteiro).
- Estado final: flag `false`, `observacao`, 2FA obrigatório desligado, administradores reais iguais. Resta a conta sintética 26, inativa, com 6 chaves revogadas.

## Incidente

Às 07:20 de 24/12, a sonda do revisor abriu a janela real de passkey do Windows (Firefox automatizado, `localhost`, pessoa fictícia "Ana"). O operador aceitou às 08:11, com o teste já encerrado; o Windows registrou cancelamento, então nada deve ter sido gravado. Regra desde então: só Chromium invisível com autenticador virtual.

## Não provado e fora do escopo

- Aparelhos e navegadores reais, Safari, iframe distribuído em navegador, provedor social real junto, painel como administrador no dev1.
- Avisos de segurança antigos em `cakephp/database`, `symfony/config`, `symfony/filesystem` e `phpdotenv`.

## Decisões do humano

- Redefinir a senha deve revogar as chaves? Sugestão: oferecer a revogação na redefinição.
- O administrador deve revogar chave de outra pessoa?
- Corrigir os três defeitos antes de ligar? Sugestão: sim.

[ ] Homologado por: _____
