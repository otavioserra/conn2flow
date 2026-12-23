---
id: "consolidacao-pre-release-core-2026-12-23"
title: "Consolidação pré-release do Core (REQ-367, 371, 372, 386 e 401)"
status: "homologated-pending-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
summary_short: "Pacote na main desde 2026-12-23 (c8ba63c49), publicado só no Lab v3.1; sem release, aguarda homologação."
summary_medium: "REQ-367, 371, 372, 386 e 401 sobre origin/main a08043556; REQ-390 só investigada.\nDois Labs ficaram de fora para não reverter código não commitado do Sistema."
---

# Consolidação pré-release do Core

Branch `feat/integracao-core-pre-release`, worktree `conn2flow-req373`, base `origin/main` `a08043556`. Push na `main` em 2026-12-23 (`c8ba63c49`, fast-forward), autorizado pelo Engenheiro Chefe antes da homologação; sem tag nem release.

## Escopo

- Integração de REQ-367, 371 e 372 ([377](../implementation/BATCH-377.md), [381](../implementation/BATCH-381.md), [382](../implementation/BATCH-382.md)) e REQ-386 ([396](../implementation/BATCH-396.md)).
- REQ-401 implementada ([411](../implementation/BATCH-411.md)).
- REQ-390 investigada, sem mudança de produto ([400](../implementation/BATCH-400.md)).
- Ajustes de teste no leitor de PDF (REQ-398) e na amostra da REQ-397.

## Commits

| Commit | Conteúdo |
| --- | --- |
| `29f593fe0` | Merge da REQ-386 |
| `3da456e28` | Merge das REQ-367, 371 e 372 |
| `5f822bf0c` | `ai:sync` exige as 50 skills |
| `d716aa988` | Reservas Gravatar + Aparência numa só função e teste do avatar |
| `5e9a7965b` | REQ-398: medição do hover estável no Linux |
| `8fdb1f4b7` | Documentos das REQ-372 e 390 |
| `3ff6dd3b2` | REQ-401 |
| `b6fb233b1` | Derivados e 33 entradas da allowlist do Demo |
| `144cc3bd1` | REQ-398: espera o fim do desenho do PDF.js |
| `5839982ea` | REQ-397: mede só depois que a cobertura de carregamento sai |

Sem migration no intervalo.

## Conflitos e resolução

- REQ-386: conflito só em `BATCH-INDEX.md`.
- REQ-367/371/372: conflitos em derivados (assets e `.min.js`, manifestos, `PaginasData.json`, allowlist, versões em `dashboard.json`, `forms.json`, `forms-search.json` e `cookie-consent.json`), em `usuario-preferencias.php` e em arquivos de memória.
- Os derivados em conflito ficaram na versão da `main` e foram regenerados uma vez, em `b6fb233b1`.
- `ADMIN_APPEARANCE_ENABLED` continua `false` por padrão.

## Defeito do merge

`usuario_preferencia_chave_reservada()` ficou duplicada e só a primeira valia: a reserva da chave do Gravatar se perdeu. Achado pela revisão do Bloco 3, sem exploração no estado revisto, corrigido em `d716aa988`. A mesma revisão apontou o teste do avatar (corrigido no mesmo commit) e a lista de 49 skills (`5f822bf0c`).

## Labs

- Publicado só em `v3.1-conn2flow.local`, um pipeline (`manager:update-all --target=conn2flow-v31-local`, em `b6fb233b1`): código 0, 24 s; páginas ~6, variáveis +36 ~1, 0 órfãos, `css:rebuild` sem erro.
- `conn2flow.local` e `distribuido-conn2flow.local` não foram publicados: o inventário mostrou que a publicação reverteria, em cada um, 29 arquivos de código do Sistema não commitados. O cron da 386 e as 367/371/372 já tinham sido provados neles nos lotes de origem, não nesta composição.
- O `.env` do v3.1 já estava com `ADMIN_APPEARANCE_ENABLED=true` e não foi alterado.
- Evidências: `raw/active/integracao-pre-release/` (`labs-antes/`, `lab-v31/`, `pipeline-v31.log`).

## Bateria Linux

Rodada completa final em `5839982ea` no `ssh lab`, 353 s, **código 1** ([resumo](../raw/active/integracao-pre-release/bateria/resultados/5839982ea/resumo-completa.txt)).

| Suíte | Testes | Falhas | Erros | Pulados |
| --- | ---: | ---: | ---: | ---: |
| PHPUnit | 3214 | 0 | 0 | 12 |
| Playwright | 376 | 0 | 0 | 5 |
| Vitest | 1813 | 1 | 0 | 2 |

- A falha é o limite de 5 s em `req373-ponte-utilities`, que compila Tailwind (0,34 s com a máquina folgada), por disputa de CPU com as outras 10 partes.
- Vitest completo sozinho no mesmo commit: 1813 testes, 0 falhas, 2 pulados, 29 s, código 0 ([resumo](../raw/active/integracao-pre-release/bateria/resultados/5839982ea/resumo-vitest-isolado.txt)).
- Em `144cc3bd1` a rodada completa teve 2 falhas de Vitest da mesma natureza e 1 de `req397-amostra`. Na repetição do mesmo commit, 2 rodadas completas do Vitest passaram 1811 de 1811 (2 pulados) e os dois arquivos, 10 de 10.
- **Risco:** `req373-ponte-utilities` pode estourar o limite em máquina de CI lenta. A CI não foi executada.

## Teste da amostra (REQ-397)

`req397-amostra` media com a cobertura de carregamento da pré-visualização ainda visível; desligado contra desligado também diferia, logo não era tema nem produto. O teste passou a medir só depois que a cobertura sai (`5839982ea`). Só o teste mudou.

## Leitor de PDF (Bloco 4)

- O teste de hover lia a coluna de pixel fora do contorno: o `x` da caixa é fracionário (muda com a fonte do sistema) e era arredondado para cima. Passou a arredondar para o pixel mais próximo (`5e9a7965b`).
- Havia corrida com o PDF.js: os quadros eram comparados antes do fim do desenho. O teste espera a promessa de cada `page.render()` (`144cc3bd1`).
- Só o teste mudou.

## Revisões

- Opus: [Bloco 3](../raw/active/integracao-pre-release/revisao-bloco3.md) (reprovado, corrigido, aprovado), [REQ-401](../raw/active/req401/revisao.md) e [REQ-390](../raw/active/req390/revisao.md).
- `144cc3bd1` e `5839982ea` tiveram revisão independente Opus: aprovadas.

## Limites

- Flag da Editbar (REQ-372): sem rota que a ligue no v3.1; não provada lá.
- Forms: a tela não foi aberta no v3.1 (conta de ensaio sem permissão).
- Lousa: a gravação foi interceptada no navegador, pelo mesmo motivo.
- Duas URLs de ensaio foram retiradas direto do `sitemap.xml` do Lab v3.1.
- A rodada completa da bateria não terminou com código 0; o `req373-ponte-utilities` depende de folga de CPU.
- Os limites de cada lote de origem continuam valendo.

## Pendências humanas

1. Conferir na tela pelo roteiro [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md) (pacote `homologated-pending-human-check` em 2026-12-23; REQ-367/371 `homologated` em 2026-12-17).
2. Autorizar a release, depois da homologação (push na `main` já feito).
3. REQ-390: passou à frente do Sistema por decisão de 2026-12-23; decisões no [BATCH-400](../implementation/BATCH-400.md).
4. Publicar em `conn2flow.local` e `distribuido-conn2flow.local` só junto com a composição do Sistema.

## Reversão

Reverter os commits (merges com `git revert -m 1`) e regenerar os derivados. No Lab v3.1, republicar a partir da `main`; registros inseridos não são apagados pela atualização (DEC-136).
