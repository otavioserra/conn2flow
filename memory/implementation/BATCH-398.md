---
id: "BATCH-398"
req: "REQ-388"
title: "Galeria visual da UI 3.0, guia de temas e sentinela de cor"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-387-389-temas-onda-2"
base: "1479d265a"
commit: ""
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Galeria isolada em tests/Fixtures/req388, servida por um comando PHP sem banco, com layout, componentes, CSS e controladores lidos do Core. Duas amostras em iframes, troca de tema sem requisição, estados reais, guia pt-br e en com tabela de tokens conferida por teste e linha de base da sentinela de cor. 13 testes Playwright, 1.484 Vitest, 44 Python e 7 PHPUnit novos aprovados. Rodada 2 aplica a revisão independente."
---

# BATCH-398 — REQ-388 (galeria visual)

- **Categoria B.** Só checks locais: sem deploy, sem Lab, sem banco. Nenhuma mudança em `gestor/`; nenhuma rota, página, módulo, permissão ou menu novo no produto.
- **Raiz:** worktree `conn2flow-req373`. Sem commit, push ou troca de branch neste recibo.
- **Evidências:** `memory/raw/active/req388/` (44 imagens, com diálogos e select abertos nos dois temas, e `contraste.json`, com dados fictícios).

## Contrato e uso

```
php -S localhost:8388 tests/Fixtures/req388/galeria.php        # http://localhost:8388/
npx playwright test tests/E2E/req388-galeria.spec.js           # sobe e encerra o próprio servidor
```

- **Real, lido a cada requisição:** layout administrativo, topbar, menu, cartões do Painel, listagem, formulário de edição, tela Categorias > Adicionar e os dois modais; ajudantes `controles_*`, `interface_*` e `aparencia_*`; `controles.css`, folhas dos temas, `controles.js`, `global.js` e demais controladores do painel; textos do `variables.json` e dos módulos. Tailwind pelo `tailwind-worker.mjs`, guardado na pasta temporária do sistema por hash das fontes.
- **Da galeria:** arrumação dos blocos, dados fictícios, rótulos (`textos.json`), página hospedeira. No lugar do banco, `amostra.php` responde com os arquivos que alimentam as tabelas. A montagem do menu repete a de `gestor_pagina_menu()`, que depende do banco; as células são as do componente.
- **Fonte ausente:** arquivo, componente, célula, variável ou tema que falte vira erro 500 com o nome na tela.
- **Um iframe por amostra:** id, foco, atalho, diálogo e o atributo de tema no `<html>` já são por documento. `amostra.js` separa também o armazenamento, comum a iframes da mesma origem, e responde à rede localmente.
- **Troca de tema:** muda só o atributo do `<html>` da amostra. Zero requisição. O servidor só aceita GET e só responde à própria máquina.
- **Hover e foco da matriz:** repetem em tempo de execução as regras reais, com uma classe no lugar da pseudoclasse. O teste compara com o hover e o foco verdadeiros.
- **Guia:** `ai-workspace/{pt-br,en}/docs/guides/ui-themes.md`, com link no índice das docs.
- **Sentinela:** `tests/Fixtures/req388/linha-de-base-cores.json` (5.757 valores em 649 arquivos). Redução passa, cor nova falha. Definição de token oficial e a reserva dele (`var(--c2fc-tx, #1e293b)`) não contam; reserva de variável inexistente acusa. O guia explica como tratar a falha e renovar a base.

## Validação

- **Playwright, 13 aprovados:** troca sem gravação; idioma e endereço reproduzível; tema e idioma trocados durante o carregamento; Voltar e Avançar; isolamento de duas amostras; nada sai da amostra; teclado (Tab, Enter, Escape, setas); hover e foco iguais aos verdadeiros; estados da listagem, avisos e carregando; sem rolagem lateral em 1440, 720 (zoom de 200%) e 393 px; contraste; controle negativo do medidor; capturas.
- **Vitest completo:** 127 arquivos, 1.484 testes aprovados (5 novos: tabela de tokens nos dois idiomas e paridade dos textos). Na rodada 2, com a configuração padrão, uma execução passou e três tiveram de 1 a 4 testes antigos com tempo esgotado de 5 s, em arquivos que variaram; com `--testTimeout=30000 --maxWorkers=6` passa inteira. Causa não confirmada; a suspeita é disputa de CPU com outros processos da máquina.
- **Python (`test_ui_inventario.py`):** 44 testes aprovados.
- **`docs:audit`:** 0 erro.
- **PHPUnit, filtro `Req388|Req387|Docs`:** 64 testes aprovados, 7 deles novos.
- **Contraste do Clássico:** 0 falha e nenhum item sem medida em 464 textos e 131 controles, nas seis abas e em três diálogos.
- **Contraste do Original (herdado, só registrado):** contorno de campo, select e botão 1,48:1; filtro do menu 1,72:1; placeholder 2,56:1; texto do botão primário 4,10:1; aba inativa 4,34:1.

## Achados no Core (não corrigidos)

1. `interface-alerta-modal-tailwind` e `interface-delecao-modal-tailwind` usam cor fixa (`slate`, `sky`, `red`) e não seguem o Clássico: ação azul-claro (4,02:1 no texto), cantos do Original, contorno fraco no Cancelar. Fila da REQ-389.
2. Clássico abaixo de 1024 px: a sombra do menu fechado (`classic.css`, regra de `[data-admin-sidebar]`) aparece como uma faixa cinza na borda esquerda da tela.
3. `.c2fc-botao-fantasma` herda a sombra do botão comum e mostra uma linha fraca sem contorno, nos dois temas.
4. O diálogo de pergunta (`c2fControles.dialogo.perguntar`) abre com o título "Confirmar".

5. Nos dois modais do item 1 o foco não entra no modal e o Tab percorre a página atrás: `abrirModal()`, em `interface-tailwind.js`, só troca classes. Fila da REQ-389.
6. A busca do select aberto (`.c2fc-select-busca`) tem só a linha inferior clara e nenhum contorno, nem no foco (`outline: none`), nos dois temas.

## Rodada 2 (revisão independente, sem bloqueantes)

- **M1:** o teste usa porta livre, confere um sinal próprio em cada resposta da partida e falha com o motivo se o PHP não iniciar ou encerrar.
- **M2:** o tema é reaplicado quando a amostra termina de carregar, e a recarga usa `location.replace()`. Os dois testes novos reprovam sem a correção.
- **N1 e N2:** sentinela e base como descrito acima. A base é aninhada (arquivo, classificação, valor), sem SHA, e passou de 736 KB para 227 KB; duas gravações seguidas dão o mesmo sha256. Base no formato antigo é recusada (código 2).
- **N4:** item 5 dos achados. **N5:** 13 capturas de estados abertos, uma em inglês. **N6:** exemplo de tema dos guias com a família de ação completa. **N7:** item sem medida reprova no Clássico.
- **Corrigido nesta rodada:** o contraste da lista aberta era medido durante a animação, ainda transparente, e a contagem variava. Agora o teste espera a abertura terminar; isso revelou o item 6.

## Limites reais

- A galeria não substitui a tela: rota, permissão, CSS precompilado por página e CSS próprio de módulo ficam fora. Ela lista os temas do Core, não os de projeto.
- O ícone do cartão do Painel é o do módulo em Lucide; o Painel usa um desenho próprio do PHP dele.
- Zoom de 200% foi medido como janela de 720 px com densidade 2, equivalente a 1440 px ampliado; não usei o zoom do navegador.
- Os modais do item 1 e a busca do item 6 são medidos e registrados, sem exigência, até a REQ-389.
- Rodar o teste muitas vezes seguidas (8 repetições) esgota as portas do Windows e dá `ERR_NO_BUFFER_SPACE`: o servidor do PHP abre uma conexão por arquivo. Espere cerca de dois minutos.
- Redefinir um token oficial dentro de um módulo (`.x { --c2fc-acao: #f00 }`) não acusa na sentinela.
- A chave da sentinela inclui a classificação: mudar só a classificação de uma cor também acusa.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
