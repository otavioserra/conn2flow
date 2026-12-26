---
title: "Biblioteca atualizacoes-choques.php"
label: "Choques das entregas"
description: "Registro de choques no banco: lista, detalhe com as duas versões e resolução (req-199)."
section: reference
order: 365
sources:
  - gestor/bibliotecas/atualizacoes-choques.php
verified_at: f97cabd5c
---

# Biblioteca `atualizacoes-choques.php`

Liga o motor puro de [`instalacao-manifesto.php`](instalacao-manifesto.md) à tabela `atualizacoes_choques` (req-199 / BATCH-205). O painel (`admin-atualizacoes`) e a API (`/_api/project/conflicts` e `/_api/project/resolve`) usam as mesmas funções, então a decisão é a mesma venha do painel, do CLI ou da extensão do VS Code.

## Uso

- `atualizacoes_choques_disponivel()` diz se a tabela existe (a migração pode não ter rodado).
- `atualizacoes_choques_listar($pendentes, $limite)` lista os choques, mais recentes primeiro, sem o diff, com as decisões possíveis em `acoes`.
- `atualizacoes_choques_obter($id)` devolve uma linha com o diff.
- `atualizacoes_choques_detalhe($base, $id)` junta a linha e as duas versões (no ar e nova); arquivo binário vai em base64.
- `atualizacoes_choques_resolver_lote($base, $filtro, $acao, $quem)` aplica "manter" ou "sobrescrever" a todos os choques pendentes de uma entrega (`versao`, `origem`, `camada`) ou a todos. O que não aceita a decisão conta em `pulados`; o que falha conta em `falhas` e continua pendente.
- `atualizacoes_choques_entregas_pendentes()` lista as entregas com choques pendentes, para o lote.
- `atualizacoes_choques_resolver_superados($base)` resolve sozinho os choques que perderam o objeto (o disco já tem a versão entregue ou o arquivo retirado já não existe).
- `atualizacoes_choques_resolver($base, $id, $acao, $mesclado, $quem)` aplica a decisão pelo motor e registra `resolucao`, `resolvido_em` e `resolvido_por` na linha e nas outras pendentes do mesmo arquivo e camada (versões anteriores do mesmo choque). Choque já resolvido é recusado.
- `atualizacoes_choques_resolver_registro($choque, $acao)` resolve um choque de **registro** (`db:<tabela>?<chave>`, da retirada declarativa de dados, BATCH-207): "sobrescrever" aceita a retirada (`status='D'` ou apagado) e "manter" deixa o registro.

## Publicação em `dist/`

"Sobrescrever" num `.js` ou `.css` que o navegador recebe de `public_html/dist/` também republica essa pasta (REQ-442). `atualizacoes_choques_exige_dist()` decide se o arquivo entra, pelo mapa de `atualizacoes_choques_dist_url()`: assets do módulo e de `assets/`, incluindo o `.min.js`. PHP, CSS de `resources/`, imagens e fontes não disparam a publicação.

1. `atualizacoes_choques_aplicar()` grava a versão nova no disco, sem marcar o choque como resolvido.
2. `atualizacoes_choques_publicar_dist()` chama `dist_publicar_completo()`, a mesma rotina do deploy, sem apagar nada. No lote, ela roda uma vez, no fim.
3. `dist_publicacao_divergentes()` confere cada choque: a cópia em `dist/` e a entrada do manifesto precisam ser iguais à fonte publicada.
4. `atualizacoes_choques_registrar_decisao()` resolve os que conferem. Os outros continuam pendentes, com `dist_falhou` verdadeiro no retorno. Falha em arquivo de fora destes choques só vai para o log de erros do PHP.

Instalação sem `dist/.manifest.json` não publica nada, porque entrega os assets direto da árvore do gestor.

> [!WARNING]
> Quando a publicação falha, o arquivo no disco já foi trocado. Repita "sobrescrever" para publicar de novo; "manter" resolve o choque sem desfazer a troca.

> [!NOTE]
> "Mesclar" grava o arquivo, mas não republica `dist/`. O resultado de um `.js` ou `.css` mesclado só chega ao navegador na próxima publicação (deploy ou atualização).

## Funções

<!-- c2f:extract:start -->

Referência gerada a partir de `gestor/bibliotecas/atualizacoes-choques.php` por `c2f docs:extract` — 14 funções. Não edite dentro deste bloco.

- `atualizacoes_choques_disponivel(): bool` — [linha 15](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L15)
  A tabela existe (a migração pode não ter rodado ainda).
- `atualizacoes_choques_listar(bool $pendentes = true, int $limite = 100): array` — [linha 28](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L28)
  Choques do registro, mais recentes primeiro.
  Parâmetros:
  - `$pendentes`: Só os sem resolução.
  Retorno: Linhas sem o diff (id, data_criacao, origem, camada, versao, caminho, tipo, motivo,
- `atualizacoes_choques_resolver_superados(string $base): int` — [linha 49](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L49)
  REQ-286: resolve sozinhos os choques de arquivo que perderam o objeto (`instalacao_choque_superado`): o disco já tem a versão entregue, ou o arquivo retirado já não existe. Nada muda no disco; só o registro. Chamada depois de gravar os choques de uma entrega (atualização do sistema e deploy de projeto).
  Retorno: Quantos choques foram marcados como `superado`.
- `atualizacoes_choques_resolver_lote(string $base, array $filtro, string $acao, string $quem): array` — [linha 76](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L76)
  REQ-286: decisão em lote, com a confirmação do operador feita na tela. Cada choque passa pelo mesmo motor da decisão individual (`atualizacoes_choques_resolver`); o que não aceita a ação (ex.: `sobrescrever` num `sobreposto`) fica pendente e é contado. Mescla não existe em lote.
  Parâmetros:
  - `$filtro`: `['versao' => ?, 'origem' => ?, 'camada' => ?]` (vazio: todos os pendentes).
  Retorno: ['ok' => bool, 'erro' => string, 'resolvidos' => n, 'pulados' => n, 'falhas' => [id => erro], 'dist_falhou' => bool]
- `atualizacoes_choques_entregas_pendentes(): array` — [linha 119](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L119)
  REQ-286: entregas com choques pendentes, para a decisão em lote: `[['versao','origem','camada','total'], ...]`.
- `atualizacoes_choques_obter(int $id): ?array` — [linha 128](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L128)
  Uma linha do registro (com o diff), ou null.
- `atualizacoes_choques_detalhe(string $base, int $id): ?array` — [linha 143](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L143)
  Detalhe para quem decide: a linha, as duas versões (no ar e nova) e o diff. Binário vai em base64.
  Retorno: ['choque' => linha, 'no_ar' => string|null, 'nova' => string|null, 'binario' => bool, 'codificacao' => 'texto'|'base64']
- `atualizacoes_choques_resolver_registro(array $c, string $acao): array` — [linha 159](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L159)
  req-199 / BATCH-207: choque de **registro** (`db:<tabela>?<chave>`), de uma retirada declarativa em que o registro foi editado online. `sobrescrever` aceita a retirada (`status='D'` quando a tabela tem status, senão sai); `manter` deixa o registro (o manifesto do dono já não o lista, então não volta a chocar).
  Retorno: ['ok' => bool, 'erro' => string, 'acao' => string]
- `atualizacoes_choques_dist_url(string $rel): string` — [linha 190](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L190)
  Caminho em `dist/` de um arquivo do gestor, pelo contrato de `recursos_dist_mapear_fonte()`. O `.min.js` usa o caminho do arquivo de autoria, porque é ele que vai para lá. Devolve '' quando o arquivo não é publicado.
- `atualizacoes_choques_exige_dist(array $c, string $acao): bool` — [linha 196](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L196)
  REQ-442 (BL-181): a decisão sobrescreveu um JS ou CSS que o navegador recebe de `dist/`?
- `atualizacoes_choques_publicar_dist(string $base, array $choques): array` — [linha 212](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L212)
  REQ-442 (BL-181): republica `dist/` pela rotina do deploy, sem remover nada, e confere o arquivo de cada choque (`dist_publicacao_divergentes()`). Falha em arquivo de fora destes choques só vai para o log.
  Parâmetros:
  - `$choques`: Linhas já aplicadas no disco (`id`, `caminho`).
  Retorno: Ids dos choques cujo arquivo não chegou a `dist/`.
- `atualizacoes_choques_aplicar(string $base, int $id, string $acao, ?string $mesclado): array` — [linha 232](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L232)
  Aplica a decisão no disco (ou no registro do banco), sem marcar o choque como resolvido.
  Retorno: ['ok' => bool, 'erro' => string, 'choque' => linha|null]
- `atualizacoes_choques_registrar_decisao(array $c, string $acao, string $quem): int` — [linha 246](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L246)
  Registra a decisão já aplicada: a linha e as outras pendentes do mesmo arquivo e camada (versões anteriores do mesmo choque) recebem a resolução, a data e quem decidiu.
  Retorno: Linhas resolvidas (no mínimo 1).
- `atualizacoes_choques_resolver(string $base, int $id, string $acao, ?string $mesclado, string $quem): array` — [linha 260](../../../../../gestor/bibliotecas/atualizacoes-choques.php#L260)
  Aplica a decisão (motor) e registra. Só `sobrescrever` num JS ou CSS também republica `dist/`: `mesclar` grava o arquivo, mas a cópia em `dist/` espera a próxima publicação. Se o arquivo sobrescrito não chegar a `dist/`, o choque continua pendente: repetir `sobrescrever` grava o mesmo conteúdo e tenta publicar de novo.
  Retorno: ['ok' => bool, 'erro' => string, 'acao' => string, 'resolvidos' => int, 'dist_falhou' => bool]

<!-- c2f:extract:end -->
