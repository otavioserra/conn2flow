---
id: "BATCH-424"
req: "REQ-414"
title: "Resumo de segurança no Perfil do Usuário"
status: "implemented-pending-homologation"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-424 — REQ-414: resumo de segurança no Perfil do Usuário

Executor E da Onda 3 (BATCH-419). Modelo: Sonnet 5.6. Sem commit, deploy ou Lab. Revisão independente concluída (seção no fim); homologação humana pendente.

## Antes e depois

Antes, o titular percorria as abas para saber como a conta está protegida. Depois, um cartão no topo da aba Segurança mostra, só para leitura:

| Linha | Fonte | Leva a |
|---|---|---|
| Meios de entrada da instalação | `.env` (senha, código de e-mail, Google/Meta validados) | — |
| Cadastrados na sua conta | `usuarios` (senha e e-mail preenchidos) e `usuarios_provedores` | contas conectadas |
| Segundo fator e códigos de recuperação restantes | `usuarios` | cartão do segundo fator |
| Sessão atual (navegador, sistema, método) | `usuarios_tokens` do `pubID` corrente | — |
| Sessões ativas (mesma validade do porteiro) | `usuarios_tokens` | aba Sessões |
| Chaves de API ativas | `usuarios_api_tokens` | aba Chaves de API, se a conta a tiver |

Consulta que falha, coluna ausente ou conteúdo ilegível aparece como "Não foi possível conferir", nunca como zero ou proteção. A conta é sempre a da sessão no servidor. Nenhum segredo, hash, código, QR, IP ou identificador sai no cartão; nenhuma escrita.

## Arquivos

- `gestor/modulos/perfil-usuario/perfil-usuario.php`: `perfil_usuario_resumo_ler`, `_dados`, `_seguranca` e uma linha em `perfil_usuario_editar_seguranca()`.
- `perfil-usuario.json`: módulo 1.7.12, componente `perfil-usuario-seguranca` 1.9, variáveis `resumo-*` em pt-br e en.
- `resources/{pt-br,en}/components/perfil-usuario-seguranca`: blocos `resumo` e `resumo-linha`; âncoras `seg-2fa` e `seg-contas`. Só classes já usadas na tela; sem JS novo.
- Testes: `tests/Integration/ResumoSegurancaPerfilReq414IntegracaoTest.php`, `tests/Unit/PHP/ResumoSegurancaPerfilReq414Test.php`.
- Nada da REQ-411 foi alterado; `autenticacao.php`, `usuario.php` e `2fa.php` não mudaram.

## Testes

| Execução | Resultado |
|---|---|
| Novos, sobre o módulo anterior | 7 testes, 7 falhas (prova negativa) |
| Novos, depois | 7 testes, 68 asserções, OK |
| Integração REQ-411 e REQ-406 | 36 testes, 432 asserções, OK |
| `tests/Unit/PHP` filtrado (perfil, 2FA, sessões, social, OAuth, tokens, escopos, recursos, idiomas, exclusão, Tailwind, docs) | 993 testes, 20656 asserções, OK, 6 avisos de depreciação do PHPUnit |
| Vitest `tests/Unit/JS/perfil-usuario*` | 6 arquivos, 71 OK |
| Navegador (instalação descartável, 390 px e 1470 px, pt-br e en, teclado) | sem rolagem horizontal nem erro no console |

Não executados: MariaDB, Lab, suíte completa. O navegador usou o CSS compilado anterior. A suíte completa e o MariaDB vieram no fechamento.

## Correções da revisão independente (R2), pelo executor B

- 414-1: "Código por e-mail" só aparece como meio da instalação com o envio ligado e servidor preenchido.
- Testes para as guardas que sobreviviam: escape do valor e validade da sessão de navegador na contagem. Quebradas de propósito, as duas agora reprovam.
- `ResumoSegurancaPerfilReq414IntegracaoTest`: 8 testes, 79 asserções, OK. Módulo na versão 1.7.13.

- Revalidação: aprovado, sem mudança de código.

## Roteiro visual para o operador

1. Entrar, abrir Perfil do Usuário > Segurança & 2FA: o "Resumo de segurança" é o primeiro cartão.
2. Conferir que instalação e conta aparecem em linhas separadas e que o segundo fator bate com o cartão abaixo.
3. Com segundo fator ligado, conferir a contagem de códigos de recuperação.
4. Só com o teclado: Tab até "Ver segundo fator", Enter e Tab (cai no formulário do segundo fator); "Ver sessões" abre a aba.
5. Repetir em 390 px e em `/en/perfil-usuario/`. Conta sem API não vê o link de chaves.

Evidência: `C:/Users/otavi/c2f-onda3/E/resumo-390-pt.png` e `resumo-390-en.png` (conta fictícia).

## Limites e pendências

- Derivados: gerados no fechamento (ver abaixo).
- Componente `perfil-usuario-seguranca` personalizado numa instalação não ganha o cartão.
- "Senha" cadastrada significa hash válido gravado; conta criada por login social pode ter senha que a pessoa não conhece.
- Sessões de navegador contam enquanto o porteiro as aceitaria (`SESSION_GARBAGETIME`), mesmo com o navegador já fechado. A aba Sessões pode listar linhas vencidas ainda não limpas e, então, mais itens que a contagem.
- Referência do módulo em `ai-workspace` sem parágrafo novo.
- Fora do escopo: política da REQ-377 e REQ-379 seguem abertas.

## Revisão independente

R2 (Opus 5.6). Primeiro veredito: aprovado com ressalvas menores (414-1). O executor B corrigiu. Veredito final: **aprovado** para o dev1, sem mudança de código na revalidação.

Nenhum achado próprio do lote ficou aberto; o CSS compilado novo ainda não foi visto no navegador.

## Regressão integrada

Operador T (Claude Sonnet 5.6), 22/12, sobre a composição `main` (26ba1b11e) + Sistema, sem Temas, em Linux (PHP 8.5.12): PHPUnit 3445 testes, 3386 passam, 59 pulados, 0 falhas; MariaDB 68/68 e mais 9/9 do instalador de plugin (REQ-413); Vitest 1500/1500; E2E em Chromium, depois do ajuste das especificações, `req378-segredos` 9/9 e `req385-convite` 7/7. Dos pulados, 54 pedem MariaDB e passaram nas rodadas próprias, exceto 3 de `PublisherIndexWidget` (pedem o banco `conn2flow_test`); os outros 5 são antigos. Os números são do conjunto, não só deste lote.

## Derivados gerados

CSS pré-compilado do componente `perfil-usuario-seguranca` (pt-br e en), `ComponentesData.json`, `VariaveisData.json`, `perfil-usuario.json` e allowlist do Demo. O CSS da página `perfil-usuario` não mudou. Nenhum registro removido (DEC-136). Sem commit nem publicação; homologação humana pendente.

## Publicação no dev1 (22/12/2026)

Publicado só em `dev1-conn2flow.local`, às 19:37–19:38, sem reversão; os demais Labs seguem na Onda 2. Provado no dev1; seletor de abas no celular não conferido. Homologação humana pendente. Consolidado: BATCH-419, na árvore de governança.
