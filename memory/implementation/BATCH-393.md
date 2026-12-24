---
id: "BATCH-393"
req: "REQ-383"
title: "Ambiente com busca e revisão antes de salvar"
status: "implemented-pending-homologation"
date: "2026-12-23"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-393 — REQ-383

- [x] Parte 1: `env:set` pela trava, validação e troca segura do painel; higiene dos restos de teste.
- [x] Parte 2: busca, origem efetiva, alterações não salvas.
- [x] Teclado, 1280/393 px e PT-BR/EN em instalação descartável.
- [x] Revisão independente (R2): aprovada com ressalvas; M1, B1–B4, B6 e documentação corrigidos.
- [ ] Homologação humana.

## Parte 1

- **Antes:** `env:set` lia e regravava o `.env` sem trava; gravação do painel no intervalo se perdia; a linha perdia o comentário e o CRLF; `env:toggle` lia `"true"` entre aspas com comentário como falso.
- **Depois:** `ambiente_env_gravar()` de `bibliotecas/ambiente-env.php`, sem cópia da lógica; alternância decidida sob a trava.
- **Mudanças de comportamento:** `.env` inválido agora é recusado sem gravar; surge `.env.lock` ao lado do `.env`; a linha alvo sai sem aspas, como no painel.
- **Arquivos:** `cli/src/Commands/EnvSetCommand.php`, `tests/Unit/PHP/CliEnvCommandsTest.php`.
- **Testes:** `CliEnvCommandsTest` 11 testes, 31 asserções (os 2 novos falhavam no código anterior); `AmbienteSegredosReq378Test` 21/103; `MergeEnvReq412Test` 6 testes, 1 pulado.

## Parte 2

- **Antes:** sem busca; só o cadastro público dizia a origem; nada mostrava o que estava digitado e não salvo.
- **Busca:** índice tirado da tela na hora (abas, seções, rótulos, dica, ajuda, id), sem acento; campo que a conta não pode mudar ou que a tela não tem fica de fora; Enter e Tab levam ao campo, Escape limpa; campo de bloco fechado foca quem o abre.
- **Origem:** `admin_environment_origens()` sobre `ambiente_env_disco()` e o ambiente do processo: `.env`, padrão, servidor ou referência. Só o rótulo.
- **Não salvos:** lista por nome junto do Salvar e anexada às confirmações do Salvar (inclusive o resumo da REQ-412). Segredo só pelo nome. O teste de login social não recebe a lista.
- **Versões:** módulo `1.0.26`; páginas `en` 1.77 e `pt-br` 1.79. `ambiente-env.php` sem mudança.
- **Testes:** Vitest `admin-environment*` 82/82 (5 novos); PHPUnit unit do bloco 180 testes, 1.652 asserções, 1 pulado; inclui `AmbienteOrigemReq383Test` (2 testes, 3 asserções); integrações das REQs 378 e 407 39/39 e 391, 404 e 412 42/42.
- **Navegador (Chromium, instalação descartável):** 1280 px pt-br e 393 px en, sem transbordo nem erro de script; nada pendente ao abrir; segredo digitado ausente do DOM. `.min.js` servido da fonte no teste.
- **Limites:** sem leitor de tela real; CSS precompilado e `.min.js` não regenerados; Lab não usado.
- **Arquivos:** `admin-environment.{php,js,json}`, páginas `admin-environment.html` pt-br e en, `tests/Unit/JS/admin-environment-busca-req383.test.js`, `tests/Unit/PHP/AmbienteOrigemReq383Test.php`.

## Ressalvas da revisão (`C:/Users/otavi/c2f-onda4/R2/parecer-383.md`)

- **M1:** `env:set` recusa, antes de criar a trava ou gravar, quando a conta não é a dona do `.env` nem root (`EnvSetCommand::donoPermite`). Windows sem mudança. Prova na distro `Conn2Flow-Lab`, em pasta descartável de `/tmp` já removida: outro usuário saiu 1, sem `.lock` e sem alterar; dono e root gravaram mantendo `www-data:www-data:644`.
- **B1:** nota de origem dos perfis de API fora do bloco redesenhado. **B2:** "Mostrando 10 de N", em região `status`. **B3:** origem pela chave que fornece o endereço (`MAIL_REDIRECT_TO_PAUSED`). **B4:** texto da origem "servidor". **B6:** mensagens por causa.
- **B5 (registrado, sem mudança):** aba oculta entraria na busca; hoje nenhum código oculta aba.
- **Limite de B4:** com o mesmo valor no servidor e no arquivo, a tela diz `.env`.
- **Docs:** `reference/cli/env.md` e `reference/modules/admin-environment.md`, pt-br e en.
- **Versões:** módulo `1.0.27`; páginas `en` 1.78 e `pt-br` 1.80.
- **Testes:** Vitest `admin-environment*` 84/84; PHPUnit unit 182, 1 pulado; integrações 378+407 39/39 e 391+404+412 42/42.

## Higiene

- Movidos para `C:/Users/otavi/c2f-onda4/removidos/conn2flow-req374/`: `gestor/assets/robots.txt` e `gestor/autenticacoes/cadastro-79035389e297.invalid/`.
- Origem: fixture `tests/Fixtures/CadastroHttpIsolado.php`. A pasta ficou de `ContasPerfisReq405IntegracaoTest` interrompido (operador e perfil do log do workspace).
- `robots.txt` e `sitemap.xml` são gravados em `gestor/assets/` real e `encerrar()` não os remove.

## Pendências

- `gestor/assets/sitemap.xml` (mesmo host de teste) continua na árvore: fora da lista do lote.
- Workspace `c2f-cadastro-79035389e297` continua no temporário do sistema.
- Fechamento: regenerar `admin-environment.min.js`, CSS precompilado, `PaginasData`, `VariaveisData`, `asset-version*` e o manifesto de minificação.
- Variáveis invertidas do cadastro público (BATCH-384): já corretas em `admin-environment.json` e `VariaveisData.json`.

## Fechamento (23/12/2026)

- **Parecer final:** R2 aprovou na reconferência das correções.
- **Publicação:** só em `dev1-conn2flow.local`, em 23/12/2026 (Core 09:10, Site 09:11), sem reversão. Os derivados citados acima como pendentes foram gerados no fechamento.
- Regressão, provas e volta em `conn2flow/memory/implementation/BATCH-431.md`. Homologação humana pendente; sem commit.
