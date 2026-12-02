---
id: "req324-auditoria-pareamento-paginas-multilingues"
title: "REQ-324 / BATCH-333 — Auditoria de pareamento de páginas multilíngues"
status: "phase-1-complete-pending-gate"
date: "2026-12-02"
author: "executor"
target_repo: "conn2flow"
summary_short: "Os 561 pares PT-BR/EN compartilham ID. Em 79 pares, o caminho é traduzido."
summary_medium: "A auditoria conferiu os dados compilados e os manifestos de autoria em três repositórios. Uma chave de sistema é ambígua.\nFase 2 pendente do gate do Arquiteto/Humano e da conclusão da REQ-323."
---

# REQ-324 / BATCH-333 — Auditoria de pareamento de páginas multilíngues

**Fase 1 concluída em 2026-12-02.** Os **561 pares PT-BR/EN observados compartilham o mesmo `id`**. Em 482 pares, o `caminho` é igual. Os 79 pares com caminho traduzido pertencem ao `conn2flow-site`. A medição supera o limiar de 80% da [REQ-324](../human-requests/req-324.md).

## Páginas ativas e pares por ID

| Repositório / origem | PT-BR | EN | Outros | Total ativo | Mesmo ID, caminho igual | Mesmo ID, caminho traduzido | Apenas PT-BR | Apenas EN |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `conn2flow` | 139 | 139 | 0 | 278 | 139 | 0 | 0 | 0 |
| **`conn2flow-site` (total)** | **960** | **422** | **0** | **1.382** | **343** | **79** | **538** | **0** |
| ↳ `gestor` | 935 | 397 | 0 | 1.332 | 318 | 79 | 538 | 0 |
| ↳ `gestor-distribuido` | 25 | 25 | 0 | 50 | 25 | 0 | 0 | 0 |
| `transformamp` | 1.120 | 0 | 0 | 1.120 | 0 | 0 | 1.120 | 0 |
| **Total dos três repositórios** | **2.219** | **561** | **0** | **2.780** | **482** | **79** | **1.658** | **0** |

- **IDs traduzidos ou divergentes confirmados: 0.** Todos os IDs em EN já têm par pelo mesmo ID dentro da própria origem. A comparação por caminho literal e por caminho normalizado (sem barras nas pontas e em minúsculas) encontrou zero pares com IDs diferentes. Também foram encontrados zero pares com IDs diferentes em links `hreflang` do campo `html_extra_head` ou por chave de sistema 1:1.
- **Site, caminhos traduzidos:** 70 na seção Novidades, seis de hospedagem, uma apresentação, uma política de privacidade e uma página de termos de uso. A página de Novidades tem ID `news` tanto em `novidades/` quanto em `news/`. Exemplos adicionais são `privacy-policy` (`privacidade/` e `privacy/`) e `host-manager-cliente-dashboard` (`minha-hospedagem/` e `my-hosting/`). Os caminhos `exclusao-de-dados/` e `data-deletion/` citados na REQ estavam ausentes do acervo de páginas ativas auditado.
- **Site, 538 IDs apenas em PT-BR:** todos sob `docs/mdd/`. Exemplos incluem `docs-sdd`, `docs-sdd-human-requests-CURRENT` e `docs-sdd-implementation-BATCH-INDEX`.
- **Transforma MP, 1.120 IDs apenas em PT-BR:** o mapa de recursos declara apenas `pt-br`. Exemplos incluem `quem-somos`, `noticias` e `notas`. A taxa de pareamento bilíngue desse repositório é inaplicável.

## Pareamento de páginas de sistema

| Repositório / origem | Pares de sistema por ID | Chaves bilíngues `(modulo, opcao)` | Pares 1:1 pela chave | Chaves ambíguas | Pares sem chave elegível | Pares adicionais com IDs diferentes |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| `conn2flow` | 134 | 132 | 132 | 0 | 2 | 0 |
| **`conn2flow-site` (total)** | **180** | **153** | **152** | **1** | **0** | **0** |
| ↳ `gestor` | 155 | 128 | 127 | 1 | 0 | 0 |
| ↳ `gestor-distribuido` | 25 | 25 | 25 | 0 | 0 | 0 |
| `transformamp` | 0 | 0 | 0 | 0 | 0 | 0 |
| **Total** | **314** | **285** | **284** | **1** | **2** | **0** |

No Core, `pagina-de-impressao` e `emissao-teste` têm chave incompleta e pareiam por ID. No Site, a chave `(documentation, module)` contém **28 registros por idioma**. Cada documento tem seu próprio ID estável, como `documentation-module-orders` e `documentation-module-products`. Usar essa chave sozinha deixaria 28 destinos elegíveis no idioma alvo. Na avaliação da Fase 2, esse caso exige priorizar o ID e exigir um destino único por idioma para o fallback por chave.

## Escopo e conferências

- Python executado via entrada padrão no PowerShell, com leitura das árvores de trabalho em `C:/Users/otavi/OneDrive/Documentos/GIT/`. Referências de captura em `conn2flow` (`feat/req-322-login-social-ux-teste-e-usuarios-email`, `e0fc527c`), `conn2flow-site` (`feat/req-175-refinamentos-homologacao-r1`, `31e8fb29`) e `transformamp` (`main`, `3796b74`). A medição inclui o conteúdo local dos arquivos, inclusive alterações em curso no Core e no Site.
- O inventário cobre os recursos próprios de `gestor/` nos três repositórios e de `gestor-distribuido/` no Site. Espelhos, backups, plugins de teste e fixtures em `dev-environment/`, `dev-plugins/` e `temp/` ficam fora da base. A medição retrata os recursos locais. Páginas criadas somente no banco ou servidas por outra instalação ficam fora dessa evidência.
- Os registros de `db/data/PaginasData*.json` com `status = 'A'` formam o universo contado. Os arquivos de órfãos estavam vazios. O manifesto particionado do Site conferiu em contagem, tamanho e SHA-256 para as duas partes, com 945 e 387 registros.
- Conferi o multiconjunto `(language, id, caminho, tipo, modulo, opcao, status)` com `resources.map.php`, `resources/<idioma>/pages.json` e `resources.<idioma>.pages` dos manifestos dos módulos. Houve paridade exata nas quatro origens, a partir de 39, 46, 10 e 1 arquivos de declaração, respectivamente. A conferência de `resources/<idioma>/pages/` encontrou 274, 1.333, 50 e 1.118 diretórios de páginas, respectivamente. O status e a identidade vêm dos registros declarados e compilados. O recorte de diretórios físicos serve como evidência de inventário.
- Os pares foram agrupados por ID dentro de cada origem. A comparação de `caminho` usa o valor armazenado, antes de acrescentar o prefixo de idioma na URL. Não houve duplicata de `(id, idioma)`. O pareamento de sistema aceita as grafias `system` e `sistema`, exige módulo e opção preenchidos e trata como 1:1 apenas chaves com um registro por idioma.

## Gate da Fase 2

O CA-1 está atendido. **561/561 pares observados (100%)** são resolvíveis pelo mesmo ID. Os 284 pares 1:1 por chave de sistema já estão nesse conjunto. O denominador abrange os pares identificados nos recursos locais, e todos os 561 registros em EN estão cobertos.

Entrega ao Macro-Arquiteto e ao Engenheiro Chefe Humano em topologia `dupla` e autonomia `autonomo_monitorado`. A Fase 2 aguarda aprovação do gate e conclusão da REQ-323. A única gravação desta fase foi este relatório.
