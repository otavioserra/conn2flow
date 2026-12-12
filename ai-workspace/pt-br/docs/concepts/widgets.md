---
title: "Widgets"
description: "Como inserir blocos dinâmicos de módulos dentro de qualquer página usando marcadores de widget, callbacks PHP e suporte a AJAX."
section: concepts
order: 50
sources:
  - gestor/bibliotecas/widgets.php
  - gestor/gestor.php
verified_at: ad58064f
---

# Widgets

Nem todo conteúdo de uma página é texto estático. Muitas vezes você quer encaixar um bloco dinâmico — como uma listagem, um formulário ou um componente calculado por um módulo — no meio de uma página comum, sem transformar a página inteira em um controlador PHP. É exatamente isso que os **widgets** fazem no Conn2Flow.

Você coloca um marcador especial no HTML da página indicando qual módulo e função devem gerar aquele trecho. Quando a página é montada, o Gestor executa a função do módulo e substitui o marcador pelo HTML calculado.

## Como declarar um widget no HTML

Existem duas formas de escrever um marcador de widget.

### Formato atual (em bloco, com modelo visual)

Use este formato quando quiser fornecer um trecho de HTML interno como base visual para o widget. Tudo o que ficar entre os marcadores de abertura (`<`) e fechamento (`>`) é entregue ao callback no parâmetro `html`:

```html
<!-- widgets#MODULO->FUNCAO(JSON) < -->
  <!-- HTML opcional passado ao callback como "html" para servir de modelo visual -->
<!-- … > -->
```

### Formato inline (compatibilidade)

Quando não há modelo visual interno, o formato inline continua aceito:

```html
@[[widgets#MODULO->FUNCAO(JSON)]]@
```

Se o JSON passado nos parênteses for inválido, o sistema não quebra a página: ele simplesmente converte os parâmetros em um array vazio.

## Como o Gestor encontra e executa o callback

Durante a montagem da página, `gestor_pagina_widgets()` varre o HTML atrás dos marcadores e aciona `widgets_get()`. O passo a passo de resolução funciona assim:

1. Procura o arquivo `gestor/modulos/<modulo>/<modulo>.widget.php`.
2. Converte hífens do nome do módulo em sublinhados (`meu-modulo` → `meu_modulo`).
3. Tenta chamar primeiro a função prefixada `<modulo>_<funcao>`.
4. Se ela não existir, tenta chamar o nome da função sem prefixo (`<funcao>`).
5. Em requisições AJAX de widget, segue a mesma ordem procurando as funções com o sufixo `_ajax`.

## Limites e comportamentos importantes

Conhecer os limites desse mecanismo evita horas de depuração quando um widget não renderiza:

- **Sempre use o identificador modular (`MODULO->FUNCAO`):** o caminho de compatibilidade para um nome simples devolve string vazia — não existe busca automática de registro de widget no banco de dados.
- **Retorno vazio mantém o marcador intacto:** se o callback devolver uma string vazia, o marcador original permanece na página, pois a substituição só acontece quando há conteúdo retornado.
- **Somente módulos do diretório `modulos/`:** widgets de plugins não são localizados por esse caminho, que aponta exclusivamente para `gestor/modulos/`.

## Comportamento no Live Editor vs. visitantes

A forma como os marcadores aparecem no HTML final depende de quem está vendo a página:

- **No Live Editor:** os marcadores de abertura e fechamento permanecem envolvendo o HTML renderizado para delimitar onde cada widget começa e termina.
- **Para visitantes:** quando há substituição, os marcadores são removidos para entregar um HTML limpo.

## Veja também

- [Biblioteca widgets](../reference/libraries/widgets.md): assinatura completa das funções e parâmetros recebidos pelo callback.
