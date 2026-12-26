---
id: "BATCH-453"
req: "REQ-443"
title: "Medidor de força de senha nas telas públicas"
status: "implemented-pending-homologation"
date: "2026-12-26"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "triade"
autonomy: "autonomo_monitorado"
summary_short: "Medidor iniciado sem o painel do perfil e textos entregues às três telas públicas no idioma da página."
---

# BATCH-453: medidor de força de senha nas telas públicas

[REQ-443](../human-requests/req-443.md). Base: `63c23f6ab`.

## 1. Causa e correção

| Defeito | Correção |
| --- | --- |
| O JS saía antes de iniciar o medidor quando não havia `#perfil-usuario-painel` | O medidor é iniciado antes dessa saída; o resto do painel continua exclusivo do perfil |
| Os textos do medidor só iam para a edição do perfil | `perfil_usuario_medidor_textos()` atende perfil, cadastro (`signup`), convite (`cadastro-convite`) e redefinição (`redefine-password`); as telas públicas recebem só os cinco rótulos |
| Senha curta só com minúsculas (`abc`) pontuava 0 e mantinha "digite uma senha" (achado pelo teste novo) | Senha não vazia vale no mínimo 1, "fraca"; também vale no perfil |

## 2. Arquivos

- `gestor/modulos/perfil-usuario/`: `perfil-usuario.js`, `.php`, `.json` (1.9.0 para 1.9.1) e `.min.js`.
- `gestor/assets/minify-manifest.json`: gravado pelo `./c2f assets:minify`, que gerou o `.min.js`.
- `cli/demo-wasm.allowlist`: hash de `assets/minify-manifest.json` atualizado, porque o `.min.js` novo muda o manifesto e o Demo só publica conteúdo com hash aprovado. Ampliação de escopo autorizada pelo Arquiteto de Execução.
- `tests/Unit/JS/perfil-usuario.painel.test.js` e `tests/Integration/PerfilUsuarioMedidorSenhaReq443Test.php` (novo).

## 3. Validação

Windows, PHP 8.5.8, em 2026-12-26.

| Teste | Resultado |
| --- | --- |
| Vitest do módulo | 89 de 89 |
| Vitest completo | 2.126 testes: 2.124 passam, 2 pulados |
| HTTP no Core real (SQLite descartável), três telas em pt-br e en | 1 teste, 36 asserções, passa |
| Os testes novos com o JS e o PHP anteriores | Falham: 4 no Vitest e 1 no PHPUnit |
| PHPUnit filtrado (perfil, cadastro, convite, login, aparência, Demo) | 939 testes: 1 erro, 3 falhas, 11 pulados |

Das quatro ocorrências, três são do ambiente (`Req373*`, sem `openssl.cnf` no PHP do Windows) e passam com `OPENSSL_CONF` apontando para `gestor/demo-wasm/openssl.cnf`. A quarta era deste lote (`DemoWasmBundleTest`) e foi corrigida: 10 de 10 na repetição. O PHPUnit completo e o MariaDB não rodaram.

### Regressão no Linux

MariaDB 11.8.10, PHP 8.5.14, na rodada da onda (junto com o Site), 0 falhas e 0 erros:

| Suíte | Resultado |
| --- | --- |
| Core PHPUnit | 4.616 testes (162 pulados) |
| Core MariaDB | 325 |
| Core Vitest | 2.126 testes (2 pulados) |

## Commit e publicação

- Commit local `df1fd0e15` (`fix(req-443): medidor de força de senha nas telas públicas`, 10 arquivos), sem push.
- Publicado em 26/12/2026 somente no Lab `https://dev1-conn2flow.local/`, no deploy único da Site REQ-297: `publicar.sh core` saída 0 (28 s); `css:rebuild` final `CSS_OK`, 0 erros. `perfil-usuario` 1.9.1 conferida no Lab.
- Sem merge na `main`, tag ou release; produção intocada.

## 4. Pendências

- Espanhol: não há recursos `es` no Core. O Site já tem as cinco variáveis, mas não tem a página `cadastro-convite` em espanhol.
- Revisão independente: a revisão da onda (`c2f-persona-reviewer`, aprovado com ressalvas) cobriu o medidor de senha do Core junto com o bloco do Site.
- E2E no Lab dev1: medidor simulado, 6 provas e 0 falhas, com o JS publicado; a página real não foi provada (exige token por e-mail).
- Homologação humana: digitar uma senha no cadastro, no convite e na redefinição e ver a barra e o texto mudarem.
