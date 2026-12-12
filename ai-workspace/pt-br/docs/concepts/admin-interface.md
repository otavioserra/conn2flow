---
title: "Interface administrativa"
description: "Como o painel administrativo do Conn2Flow combina Tailwind CSS v4, controles compartilhados, seletores, máscaras e listagens padronizadas."
section: concepts
order: 100
sources:
  - gestor/gestor.php
  - gestor/bibliotecas/interface.php
  - gestor/resources/pt-br/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.html
  - gestor/modulos/admin-layouts/resources/pt-br/components/modal-layout/modal-layout.html
  - gestor/bibliotecas/controles.php
  - gestor/assets/interface/controles.js
  - gestor/assets/interface/controles.css
  - gestor/assets/interface/campo-moeda.js
  - gestor/bibliotecas/interface-listar-tailwind.php
  - gestor/bibliotecas/admin-topbar.php
verified_at: 914c7b10
---

# Interface administrativa

O painel administrativo do Conn2Flow foi pensado para oferecer uma experiência consistente entre todos os módulos, sem que cada tela precise reinventar botões, tabelas, seletores ou validações. Por baixo do capô, ele reúne **Tailwind CSS v4**, **ícones Lucide** e um conjunto compartilhado de componentes na biblioteca `controles`.

Essa base unificada é resultado de um programa de migração que cobriu todos os **51 módulos administrativos do Core** (conteúdo, IA, formulários, galerias, arquivos, usuários, perfis, módulos e configuração), substituindo as antigas telas em Fomantic pelas telas em Tailwind. Recursos legados ainda podem declarar Fomantic — nesses casos, a seleção efetiva considera tanto a página quanto o layout.

## Componentes canônicos (`c2fc-*`)

Quando você monta uma tela administrativa, pode usar diretamente as classes canônicas definidas em `controles.css`, inclusive no HTML gerado pelo PHP:

| Classe | Para que serve |
| --- | --- |
| `c2fc-campo` | Agrupa rótulo, campo de entrada, texto de ajuda e mensagem de erro |
| `c2fc-campo-entrada` | Estilização padrão para `input` e `textarea` |
| `c2fc-campo-selecao` | Select nativo aprimorado, conectado via `data-c2f-select` |
| `c2fc-botao` | Botão padrão, com variantes `primario`, `perigo` e `fantasma` |
| `c2fc-tabela` | Tabela administrativa (`c2fc-tabela-caixa` habilita rolagem horizontal localizada) |
| `c2fc-cartao` | Cartão branco estruturado com título e corpo |
| `c2fc-abas` | Navegação em abas, usando `data-c2f-aba` e `data-c2f-painel` para ligar cada aba à sua seção |

Duas regras importantes ao combinar essas classes com Tailwind e traduções:
- Classes utilitárias do Tailwind usadas na tela precisam constar nas fontes de compilação declaradas do recurso.
- Textos e rótulos devem vir das variáveis do sistema; os ajudantes da biblioteca já cuidam de escapar os valores com segurança.

## Seletores aprimorados e mensagens formatadas

### Select nativo com recursos avançados
O controle de seleção mantém o elemento `<select>` nativo por baixo para preservar o envio normal do formulário, mas adiciona busca, seleção múltipla, navegação por teclado e consulta AJAX quando declarada.

Alguns cuidados práticos no dia a dia:
- O painel de opções é flutuante para não ser cortado por contêineres com `overflow`.
- Um clique em uma opção não propaga o evento para rótulos externos.
- Se você inserir ou clonar campos dinamicamente no DOM, use `observarSelects` para inicializar os novos elementos e reconstruir controles clonados — **não clone uma instância esperando que seus eventos sejam copiados**.

### Mensagens seguras (`c2fControles.formatado`)
Quando precisar exibir alertas ou avisos com ênfase simples, `c2fControles.formatado` (usado também por `alerta` com a opção `formatado`) aceita **apenas** as tags `b`, `strong`, `i`, `em`, `u`, `br` e `code`, sem nenhum atributo. Ele foi desenhado para formatação segura de mensagens, não como renderizador de HTML arbitrário.

## Máscaras de moeda e percentual

Formulários financeiros e de configuração contam com máscaras declarativas que exibem valores no padrão brasileiro para quem digita, mas entregam números limpos ao servidor:

- **Moeda:** adicione `data-c2f-mascara="moeda"` ou a classe `c2fc-campo-moeda`. O campo formata o valor em `pt-BR` na tela e envia o decimal sem símbolo no evento `formdata`.
  - Use `data-c2f-moeda` para definir a moeda (`BRL` por padrão).
  - Use `data-c2f-moeda-campo` para vincular o campo a um seletor de moeda na mesma tela.
- **Percentual:** adicione `data-c2f-mascara="percentual"`. Limita o intervalo a `0–100` com duas casas decimais, exibe vírgula para o usuário e envia ponto para o backend.

Em telas que não usam formulário gerado pela biblioteca `interface`, chamar `controles_incluir` garante o carregamento de `campo-moeda.js`.

## Listagens, barra superior e navegação

### Listagens padronizadas
A listagem Tailwind entrega busca, ordenação, paginação e seletor de densidade (**10, 25, 50 ou 100** registros por página), salvando o estado individualmente por usuário.

Por segurança, os dados comuns das células são renderizados como texto puro; HTML só é permitido em colunas com formatador declarado explicitamente pelo servidor. Alterações de status e exclusões passam sempre pelo fluxo AJAX autorizado da interface.

### Navegação e preferências pessoais
- **Barra superior:** exibe o usuário conectado, atalhos de favoritos e o controle de largura do conteúdo (`normal`, `expanded` ou `full`). O catálogo de favoritos filtra automaticamente permissões e caminhos seguros.
- **Menu lateral:** destaca o módulo ativo para situar o operador durante a navegação.
- **Dashboard:** favoritos e cartões exibidos são preferências pessoais de cada usuário.

## Veja também

- [Dashboard](../reference/modules/dashboard.md)
- [Controles](../reference/libraries/controles.md)
- [CSS e Tailwind](css-and-tailwind.md)
