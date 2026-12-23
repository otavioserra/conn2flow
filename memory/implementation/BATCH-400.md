---
id: "BATCH-400"
req: "REQ-390"
title: "Recuperação segura das quatro tabelas sem idioma"
status: "investigated-pending-human-decision"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
branch: "feat/integracao-core-pre-release"
topology: "dupla"
autonomy: "supervisionado"
summary_short: "Divergência entre raiz e pt-br confirmada por reprodução; gravar direto na raiz não é seguro. Proposta entregue, sem mudança de produto."
---

# BATCH-400: REQ-390

Raiz: worktree `conn2flow-req373`. Categoria B: investigação, sem mudança de produto, semente, banco ou Lab.

## Resultado

O achado do BL-117 foi confirmado com o código real e dados fictícios. No Core, o compilador lê as quatro tabelas na raiz e o recuperador as grava em `pt-br/`: o que é recuperado não volta a ser compilado. O desvio é intencional e protege as sementes. Trocar só o destino levaria usuários, hashes de senha e segredos de 2FA para arquivo versionável.

Proposta completa, com a comparação por tabela: [proposta.md](../raw/active/req390/proposta.md).

## Achados

- **Projeto:** sem declarar a tabela com `sync_resources`, o recuperador a ignora. Declarando uma tabela que já está no contrato do Core, a semente é lida duas vezes e o banco vazio recebe tudo em dobro.
- **`usuarios`:** só `insert_only` protege de fato; `preserve_on_user_modified` não tem efeito, porque a coluna `user_modified` não existe. O dump padrão da API já leva hash de senha e 2FA.
- **Permissões:** sem proteção de autoria e sem índice único. Permissão retirada pelo administrador volta quando o Data.json da tabela muda, com `--force-all` ou sem histórico de atualização.
- **`categorias`:** `admin-categorias.json` troca `natural_key` por `pk`; a semente não traz `id_categorias` e não é inserida.
- **Dump residual:** falha no cliente depois do download deixa ZIP e extração em `temp/`. No servidor, queda durante o download pode deixar resíduo (inferido por leitura).

## Cenários

| Cenário | Resultado |
| --- | --- |
| A: dados iguais, duas voltas | Data.json idêntico; segunda volta igual à primeira |
| B: raiz ausente | `pt-br/` é preenchido e ignorado; o Data.json antigo permanece sem aviso |
| C: raiz e `pt-br` divergentes | A autoria em `pt-br/` é sobrescrita sem cópia |
| D: banco personalizado | Dados não chegam ao Data.json; `user_modified` e `project` (colunas hipotéticas) são descartados |
| F: recuperado copiado para a raiz (contrafactual) | 3 usuários na semente, 3 com senha e 1 com segredo 2FA; chaves repetidas |
| G: modo projeto | Sem declaração, ignora; com declaração, duplica |
| H: hash | Ordem das colunas ou uma coluna nula a mais sobe a versão; datas não testadas |

## Revisão independente

Aprovada com ressalvas de texto, corrigidas na proposta. O revisor reexecutou os sete cenários com o mesmo resultado: [revisao.md](../raw/active/req390/revisao.md).

## Decisões humanas pendentes

1. Tirar `usuarios` da recuperação. Recomendado, em lote próprio e primeiro.
2. Permitir as outras três na raiz, só com prévia e opção explícita.
3. Incluir `plugin` na chave das permissões, após medir repetições reais.
4. Usar `natural_key` por `id` em `categorias`, após checar repetições.
5. Impedir a volta de permissão retirada, em requisição separada.
6. Criar `user_modified` e `project` só se a decisão 5 pedir.
7. Manter `usuarios` em `executarBackup()`, com acesso e retenção definidos.

## Limites e não provado

- Banco SQLite com `SHOW COLUMNS` traduzido e esquema transcrito das migrations. MySQL, MariaDB, API por HTTP e ZIP não foram exercitados.
- A etapa de banco foi chamada por `comparacaoDados()`, sem `main()` e sem o filtro de checksum.
- Nenhum banco ou dump real foi lido. PHPUnit não foi executado neste lote.

## Modelos

Executor Opus 5.6; revisor Opus 5.6.

**Responsável (2026-12-23):** a REQ-390 passou à frente do Sistema por decisão do Engenheiro Chefe; segue aguardando decisão humana.
