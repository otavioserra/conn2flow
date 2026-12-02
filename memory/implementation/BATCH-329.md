---
id: "BATCH-329"
title: "REQ-320 — Grupos de módulos, perfis e select em modais"
status: "implemented-pending-review"
date: "2026-12-02"
author: "executor"
target_repo: "conn2flow"
request: "REQ-320"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Taxonomia bilíngue do Core, filtro e hooks em perfis e ajuste do select em modais com scroll e transformações."
---

# BATCH-329 — REQ-320

Core `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-320-grupos-perfis-hooks-e-select-modal` criada de `feat/req-319-grupos-na-conta-distribuida` em `e63fd507`. Topologia dupla, autonomia `autonomo_monitorado`. [REQ-320](../human-requests/req-320.md)

## Entrega

- O catálogo tem sete grupos visíveis, ordenados em Área de Trabalho, Conteúdo e Páginas, Publicação e Mídia, Formulários e Interação, Usuários e Permissões, Inteligência Artificial e Sistema e Infraestrutura. As duas traduções compartilham os vínculos e a ordem. O grupo novo `publicacao-midia` recebe arquivos, galerias e publicadores. Comunicação e consentimento passam a Formulários e Interação. Os IDs dos grupos legados e dos módulos foram preservados. Em cada grupo, os módulos continuam ordenados alfabeticamente no idioma ativo.
- A aba Módulos filtra por nome de grupo ou módulo, sem distinção de caixa e acentos. As permissões fora da busca continuam habilitadas e presentes no formulário. A seleção em massa se aplica às permissões visíveis do grupo e preserva os campos injetados por extensões.
- O select abre na camada superior do navegador nos modais e em contêineres que recortam conteúdo ou criam um bloco de referência próprio. O painel continua na mesma árvore DOM do controle. Scroll e resize recalculam a posição pela caixa do gatilho. O fechamento do `dialog` limpa o painel e seus listeners.

## Contrato dos hooks

| Namespace e evento | Tipo e assinatura do callback | Comportamento |
| --- | --- | --- |
| `usuarios-perfis / modulo.opcoes-extra.render` | Filtro `($html, $perfil, $modulo, $acao): string` | Parte de HTML vazio. Recebe o ID do módulo, o ID do perfil ou `null` na inclusão e a ação `adicionar` ou `editar`. O listener escapa os dados que escrever no HTML. |
| `usuarios-perfis / modulo.opcoes-extra.salvar` | Ação `($perfil, $modulo, $post): void` | Após o fluxo de gravação, recebe o ID final do perfil, o ID de cada módulo único do catálogo validado e o POST bruto. O módulo pode estar desmarcado. O listener valida os campos de sua propriedade e trata campos ausentes antes de persistir. |
| `modulo-distribuido / acesso-direto.permitido` | Filtro `($permitido, $modulo, $perfil): bool` | Parte da política de acesso direto da REQ-317. Aplica-se ao par módulo restrito e perfil identificado, com o ID do módulo em minúsculas. Administradores, exceções de catálogo e contexto distribuído continuam no fluxo existente. Um retorno de outro tipo preserva a decisão padrão. |

Os projetos registram seus callbacks pelo sistema existente de hooks. O filtro de acesso direto integra a política do Central e as demais checagens de permissões continuam aplicáveis.

## Evidências

- Catálogo compilado e comparado à base por idioma e ID. Os 37 diretórios de módulos foram auditados junto com a documentação disponível e com as duas sementes. São 76 registros de módulo, incluindo a entrada interna `ftp`, e 16 remanejamentos distribuídos entre os dois idiomas. Os 14 registros de grupos preexistentes permanecem e o novo grupo acrescenta dois.
- `resources:sync --only=modulos,modulos_grupos,paginas,variaveis` recompilou as quatro páginas alteradas e suas variáveis. O commit preserva apenas os recursos deste lote. O build local de CSS acompanha as mudanças de interface da requisição classificada como Categoria A.
- Chromium 7/7 com os JavaScript minificados. Quatro casos usam os recursos compilados reais dos formulários em PT-BR/EN e verificam os campos ocultos serializados no POST. Três casos mediram o select em página comum, `dialog.showModal()` e modal legado com scroll, escala, translação, filtro, perspectiva e contenção.
- No fixture com `dialog`, a base mediu 48,00 px na abertura e sobreposição de 16,32 px após scroll. O novo código mediu 3,72 px na abertura e 3,92 px após scroll e resize, inclusive no modal legado. Na página comum, as três medições deram 4,00 px.
- Vitest 750/750 em 68 arquivos. `assets:minify --verificar` confirmou 76 fontes e zero derivados desatualizados. Os dois arquivos PHP da entrega passaram em `php -l`.
- PHPUnit focado 7/7 com 46 asserções. O conjunto completo em Linux passou em duas execuções. A principal concluiu 2.154 testes, 23.155 asserções, seis skips e oito avisos de depreciação. A suíte Tailwind isolada concluiu 28 testes e 2.309 asserções. A separação contorna a declaração duplicada de `dataFileNameFromTable()` entre o atualizador do banco e o compilador de recursos, ambos presentes na base.

## Handoff ao Macro-Arquiteto

Revisar a branch e confirmar os três contratos de extensão com o projeto consumidor. A validação autenticada no Lab fica para a janela coordenada com a Site REQ-173. A execução de Chromium deste lote usou fixtures locais. Navegadores sem a API Popover conservam o fallback de posicionamento fixo. O MCP Hub de despacho não está disponível nesta sessão. O presente relatório é o recibo da entrega.

## Relatório da rodada

1. **Contexto.** REQ-320 / BATCH-329 no Core `conn2flow`, em paralelo com a Site REQ-173.
2. **Atritos.** A compilação local atualizou derivados de páginas externas ao lote e metadados preexistentes. O diff foi conferido por ID e só entraram os derivados correspondentes ao escopo.
3. **Lacuna de skill.** As orientações de interface descrevem a validação de telas, mas não cobrem a diferença entre viewport, bloco criado por transformações e top layer.
4. **Solução medida.** O teste de regressão reproduziu o desvio na base e mediu o vão em pixels com a mesma geometria após a correção.
5. **Sugestão ao AI Workspace.** Incluir no roteiro de inspeção visual a medição via `getBoundingClientRect()` antes e depois de scroll em um modal transformado sempre que um painel flutuante precisar seguir um gatilho.
