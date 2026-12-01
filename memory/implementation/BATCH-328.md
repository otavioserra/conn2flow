---
id: "BATCH-328"
title: "REQ-319 — Nomes dos grupos do menu na conta assinada"
status: "implemented-pending-review"
date: "2026-12-01"
author: "executor"
target_repo: "conn2flow"
request: "REQ-319"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "O provedor de conta do Central informa os nomes dos grupos do menu, e o cliente os recebe na resposta assinada."
---

# BATCH-328 — REQ-319

Core `conn2flow`, raiz `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, branch `feat/req-319-grupos-na-conta-distribuida` sobre `98e03084` (REQ-318). Sem push. [REQ-319](../human-requests/req-319.md)

## O que mudou na Core

Commit `0e45c1ce`, três arquivos, sem migração, sem HTML, CSS ou JS.

| Arquivo | Mudança |
| --- | --- |
| `gestor/bibliotecas/modulo-distribuido-protocolo.php` | Função nova `modulo_distribuido_grupos()`: aceita até 64 grupos e 16 idiomas, identificador e idioma por formato, nome em UTF-8 até 120 caracteres. `modulo_distribuido_conta()` repassa `grupos` do provedor. `modulo_distribuido_conta_local()` valida de novo e guarda; o padrão é lista vazia. |
| `gestor/controladores/api/api-module-central.php` | A ação `estado` inclui `grupos` no corpo assinado. |
| `tests/Unit/PHP/ModuloDistribuidoContaReq216Test.php` | Dois testes: formato, assinatura forjada, Central antigo e presença no corpo assinado. |

## Compatibilidade

- Projeto que não informa `grupos`: `modulo_distribuido_conta()` devolve o mesmo de antes.
- Cliente novo com Central antigo: `grupos` vazio e nomes do pacote. Cliente antigo com Central novo: ignora a chave.
- Os nomes são texto puro. A tela que os usa faz o escape.

## Notas para o release

- **pt-BR:** Módulos distribuídos: os nomes dos grupos do menu podem ser informados pelo Central e chegam ao site do cliente na atualização da conta, sem novo pacote.
- **en:** Distributed modules: menu group names can be provided by the Central and reach the customer's site with the account refresh, with no new package.
- **Atualização:** Central e clientes podem ser atualizados em qualquer ordem. Sem migração e sem passo manual.
- **O que acompanha:** esta branch empilha REQ-313 a REQ-318. As REQ-315, 316, 317 e 318 ainda aguardam revisão; as REQ-313 e 314 aguardam homologação. Um release a partir dela publica todas.

## Validação

- PHPUnit em Linux, PHP 8.5.12, checkout LF do commit: 2.153 testes, 23.136 asserções, 6 skips, 8 depreciações. `TailwindRecursosTest` isolado: 28 testes e 2.309 asserções.
- Vitest não foi executado: nenhum JavaScript mudou desde a REQ-318.
- `manager:update-all --transport=ssh --skip-css` nos dois destinos do Lab, um por vez. SHA-256 dos dois arquivos PHP igual na origem e nos dois alvos.
- Navegador no Lab: 154/154, roteiro da Site REQ-172 com `AO_VIVO=1`. Grupo renomeado no Central apareceu no menu do cliente; nome original devolvido. Serviu também de regressão da REQ-318.

## Achados, não corrigidos

- `usuarios-perfis.php`: adicionar um perfil zera `padrao` de todos, mesmo sem marcar o novo como padrão.
- Contexto delegado sem `usuario-id`: avisos em `interface.php:5241`, `:5403` e `interface-listar-tailwind.php:46`.
- Operador delegado não exclui, ativa nem clona pela listagem: `modulo_distribuido_operacao_requisicao()` recusa `opcao` diferente da opção da página.
- `./c2f resources:sync --project=…` aceita e ignora a opção, e compila a própria Core.

## Relatório da rodada

1. **Contexto:** Core, REQ-319, fatia da Site REQ-172.
2. **Dificuldades:** o intake da Site dava a Core como concluída; a lacuna apareceu ao ler o contrato.
3. **Lacunas de skill:** nenhuma skill descreve quais chaves do provedor de conta atravessam o canal.
4. **Solução medida:** validação dos dois lados e teste com resposta forjada.
5. **Sugestão:** documentar o provedor de conta em `c2f-hooks-system` ou na referência da biblioteca.
