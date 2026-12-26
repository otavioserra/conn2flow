---
title: "atualizacoes-choques.php library"
label: "Delivery clashes"
description: "Clash records in the database: list, detail with both versions and resolution (req-199)."
section: reference
order: 365
sources:
  - gestor/bibliotecas/atualizacoes-choques.php
verified_at: f97cabd5c
---

# `atualizacoes-choques.php` library

Connects the pure engine of [`instalacao-manifesto.php`](instalacao-manifesto.md) to the `atualizacoes_choques` table (req-199 / BATCH-205). The panel (`admin-atualizacoes`) and the API (`/_api/project/conflicts` and `/_api/project/resolve`) use the same functions, so a decision is the same whether it comes from the panel, the CLI or the VS Code extension.

## Usage

- `atualizacoes_choques_disponivel()` tells whether the table exists (the migration may not have run).
- `atualizacoes_choques_listar($pendentes, $limite)` lists clashes, most recent first, without the diff, with the possible decisions in `acoes`.
- `atualizacoes_choques_obter($id)` returns one row with the diff.
- `atualizacoes_choques_detalhe($base, $id)` joins the row and both versions (live and new); a binary file comes in base64.
- `atualizacoes_choques_resolver_lote($base, $filtro, $acao, $quem)` applies "keep" or "overwrite" to every pending clash of one delivery (`versao`, `origem`, `camada`) or to all of them. Clashes that do not accept the decision count in `pulados`; failures count in `falhas` and stay pending.
- `atualizacoes_choques_entregas_pendentes()` lists the deliveries with pending clashes, for the bulk decision.
- `atualizacoes_choques_resolver_superados($base)` automatically resolves clashes that no longer apply (the disk already has the delivered version, or the removed file no longer exists).
- `atualizacoes_choques_resolver($base, $id, $acao, $mesclado, $quem)` applies the decision through the engine and records `resolucao`, `resolvido_em` and `resolvido_por` on the row and on the other pending rows of the same file and layer (earlier versions of the same clash). An already resolved clash is refused.
- `atualizacoes_choques_resolver_registro($choque, $acao)` resolves a **record** clash (`db:<table>?<key>`, from declarative data removal, BATCH-207): "overwrite" accepts the removal (`status='D'` or deleted) and "keep" leaves the record.

## Publishing to `dist/`

"Overwrite" on a `.js` or `.css` file that the browser receives from `public_html/dist/` also republishes that folder (REQ-442). `atualizacoes_choques_exige_dist()` decides whether the file qualifies, using the map in `atualizacoes_choques_dist_url()`: module assets and `assets/`, including `.min.js`. PHP, CSS under `resources/`, images and fonts do not trigger publishing.

1. `atualizacoes_choques_aplicar()` writes the new version to disk without marking the clash as resolved.
2. `atualizacoes_choques_publicar_dist()` calls `dist_publicar_completo()`, the same routine as the deploy, without deleting anything. In bulk, it runs once, at the end.
3. `dist_publicacao_divergentes()` checks each clash: the copy in `dist/` and the manifest entry must match the published source.
4. `atualizacoes_choques_registrar_decisao()` resolves the ones that match. The others stay pending, with `dist_falhou` set to true in the result. A failure in a file outside these clashes only goes to the PHP error log.

An installation without `dist/.manifest.json` publishes nothing, because it serves assets straight from the manager tree.

> [!WARNING]
> When publishing fails, the file on disk has already been replaced. Repeat "overwrite" to publish again; "keep" resolves the clash without undoing the replacement.

> [!NOTE]
> "Merge" writes the file but does not republish `dist/`. A merged `.js` or `.css` only reaches the browser on the next publication (deploy or update).

## Functions

<!-- c2f:extract:start -->

Reference generated from `gestor/bibliotecas/atualizacoes-choques.php` by `c2f docs:extract` — 14 functions. Do not edit inside this block.

- `atualizacoes_choques_disponivel(): bool` — [line 15](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L15)
  A tabela existe (a migração pode não ter rodado ainda).
- `atualizacoes_choques_listar(bool $pendentes = true, int $limite = 100): array` — [line 28](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L28)
  Choques do registro, mais recentes primeiro.
  Parameters:
  - `$pendentes`: Só os sem resolução.
  Returns: Linhas sem o diff (id, data_criacao, origem, camada, versao, caminho, tipo, motivo,
- `atualizacoes_choques_resolver_superados(string $base): int` — [line 49](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L49)
  REQ-286: resolve sozinhos os choques de arquivo que perderam o objeto (`instalacao_choque_superado`): o disco já tem a versão entregue, ou o arquivo retirado já não existe. Nada muda no disco; só o registro. Chamada depois de gravar os choques de uma entrega (atualização do sistema e deploy de projeto).
  Returns: Quantos choques foram marcados como `superado`.
- `atualizacoes_choques_resolver_lote(string $base, array $filtro, string $acao, string $quem): array` — [line 76](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L76)
  REQ-286: decisão em lote, com a confirmação do operador feita na tela. Cada choque passa pelo mesmo motor da decisão individual (`atualizacoes_choques_resolver`); o que não aceita a ação (ex.: `sobrescrever` num `sobreposto`) fica pendente e é contado. Mescla não existe em lote.
  Parameters:
  - `$filtro`: `['versao' => ?, 'origem' => ?, 'camada' => ?]` (vazio: todos os pendentes).
  Returns: ['ok' => bool, 'erro' => string, 'resolvidos' => n, 'pulados' => n, 'falhas' => [id => erro], 'dist_falhou' => bool]
- `atualizacoes_choques_entregas_pendentes(): array` — [line 119](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L119)
  REQ-286: entregas com choques pendentes, para a decisão em lote: `[['versao','origem','camada','total'], ...]`.
- `atualizacoes_choques_obter(int $id): ?array` — [line 128](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L128)
  Uma linha do registro (com o diff), ou null.
- `atualizacoes_choques_detalhe(string $base, int $id): ?array` — [line 143](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L143)
  Detalhe para quem decide: a linha, as duas versões (no ar e nova) e o diff. Binário vai em base64.
  Returns: ['choque' => linha, 'no_ar' => string|null, 'nova' => string|null, 'binario' => bool, 'codificacao' => 'texto'|'base64']
- `atualizacoes_choques_resolver_registro(array $c, string $acao): array` — [line 159](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L159)
  req-199 / BATCH-207: choque de **registro** (`db:<tabela>?<chave>`), de uma retirada declarativa em que o registro foi editado online. `sobrescrever` aceita a retirada (`status='D'` quando a tabela tem status, senão sai); `manter` deixa o registro (o manifesto do dono já não o lista, então não volta a chocar).
  Returns: ['ok' => bool, 'erro' => string, 'acao' => string]
- `atualizacoes_choques_dist_url(string $rel): string` — [line 190](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L190)
  Caminho em `dist/` de um arquivo do gestor, pelo contrato de `recursos_dist_mapear_fonte()`. O `.min.js` usa o caminho do arquivo de autoria, porque é ele que vai para lá. Devolve '' quando o arquivo não é publicado.
- `atualizacoes_choques_exige_dist(array $c, string $acao): bool` — [line 196](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L196)
  REQ-442 (BL-181): a decisão sobrescreveu um JS ou CSS que o navegador recebe de `dist/`?
- `atualizacoes_choques_publicar_dist(string $base, array $choques): array` — [line 212](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L212)
  REQ-442 (BL-181): republica `dist/` pela rotina do deploy, sem remover nada, e confere o arquivo de cada choque (`dist_publicacao_divergentes()`). Falha em arquivo de fora destes choques só vai para o log.
  Parameters:
  - `$choques`: Linhas já aplicadas no disco (`id`, `caminho`).
  Returns: Ids dos choques cujo arquivo não chegou a `dist/`.
- `atualizacoes_choques_aplicar(string $base, int $id, string $acao, ?string $mesclado): array` — [line 232](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L232)
  Aplica a decisão no disco (ou no registro do banco), sem marcar o choque como resolvido.
  Returns: ['ok' => bool, 'erro' => string, 'choque' => linha|null]
- `atualizacoes_choques_registrar_decisao(array $c, string $acao, string $quem): int` — [line 246](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L246)
  Registra a decisão já aplicada: a linha e as outras pendentes do mesmo arquivo e camada (versões anteriores do mesmo choque) recebem a resolução, a data e quem decidiu.
  Returns: Linhas resolvidas (no mínimo 1).
- `atualizacoes_choques_resolver(string $base, int $id, string $acao, ?string $mesclado, string $quem): array` — [line 260](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L260)
  Aplica a decisão (motor) e registra. Só `sobrescrever` num JS ou CSS também republica `dist/`: `mesclar` grava o arquivo, mas a cópia em `dist/` espera a próxima publicação. Se o arquivo sobrescrito não chegar a `dist/`, o choque continua pendente: repetir `sobrescrever` grava o mesmo conteúdo e tenta publicar de novo.
  Returns: ['ok' => bool, 'erro' => string, 'acao' => string, 'resolvidos' => int, 'dist_falhou' => bool]

<!-- c2f:extract:end -->
