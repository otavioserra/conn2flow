---
title: "CSS e Tailwind"
description: "Como o Conn2Flow separa CSS de autoria e CSS derivado, controla a ordem das camadas no runtime e compila estilos de widgets do Dashboard."
section: concepts
order: 90
sources:
  - gestor/bibliotecas/gestor.php
  - gestor/gestor.php
  - gestor/controladores/agents/arquitetura/tailwind-recursos.php
  - gestor/modulos/dashboard/dashboard.js
  - gestor/modulos/dashboard/dashboard.php
verified_at: 914c7b10
---

# CSS e Tailwind

No Conn2Flow, o estilo de uma página não vem de um único arquivo gigante. Em vez disso, cada layout, página, componente e template separa o **CSS que você escreve à mão** do **CSS gerado automaticamente pelo Tailwind e pelo editor visual**.

Essa divisão mantém as páginas leves (cada recurso carrega apenas o CSS que realmente usa) e evita que uma compilação automática sobrescreva suas regras manuais — ou que edições feitas no editor visual quebrem o que veio do repositório.

## As três camadas de CSS e o rastreio de procedência

Todo recurso visual (layout, página, componente ou template) trabalha com três fontes de estilo e um hash de controle:

- **CSS de autoria (`css`):** as regras escritas manualmente no arquivo do recurso.
- **CSS pré-compilado (`css_precompiled`):** derivado gerado a partir das classes Tailwind presentes no HTML daquele recurso.
- **CSS do editor (`css_compiled`):** derivado gerado como delta pelo editor visual quando alguém edita a página online.
- **Procedência (`css_source_hash`):** registra exatamente de qual estado a compilação saiu.

O pipeline de [recursos](resources.md) leva o CSS de autoria para o banco de dados; em seguida, o comando `css:rebuild` recompila os derivados contra o HTML que realmente está gravado no banco.

## Como o runtime monta e ordena os estilos

Na hora de entregar a página ao navegador, duas funções coordenam a montagem sem duplicar regras:

- `gestor_css_incluir()` insere cada folha marcada pelo seu papel (`authored`, `compiled` e papéis `data-tailwind-role`) e evita repetição comparando por hash.
- `gestor_pagina_css()` reúne os estilos em uma ordem previsível: **CSS padrão → projeto → pré-compilado → editor → autoria**.

### Atenção a dependências escolhidas em runtime

Como os recursos Tailwind têm CSS pré-compilado individualmente, **a folha global isolada não substitui o CSS da página**. Além disso, o editor visual acumula o *baseline* das seções inseridas para garantir que o delta salvo corresponda exatamente ao que os visitantes verão.

O ponto que mais pega de surpresa quem está começando são **dependências dinâmicas**: quando uma página só decide em tempo de execução qual recurso vai usar (por exemplo, um template escolhido por `target`), o compilador não consegue adivinhar essas classes sozinho. Nesses casos, declare a dependência em `tailwind_dependencies` para que suas classes entrem na compilação.

> [!IMPORTANT]
> Uma página pode parecer certa no editor e perder classes na publicação se sua dependência dinâmica não entrar na compilação. Inspecione o HTML final e execute `css:audit` quando houver divergência.

## Compilação nos widgets do Dashboard

Os widgets do Dashboard rodam dentro de um `iframe` isolado e exigem cuidado extra com a ordem das folhas para que classes responsivas não sejam atropeladas:

- **Ordem dentro do iframe:** folhas parciais pré-compiladas entram **antes** do compilador do navegador, cuja folha completa fica por último nas *utilities*. Se uma folha parcial entrasse depois, uma utility simples poderia sobrescrever uma regra responsiva.
- **Tokens e precedência:** o contrato de tema fornece os tokens de design ao documento isolado, e o CSS autoral sem camada mantém sua precedência natural.
- **Apresentações públicas:** não incluem a folha parcial do template depois da página — preservam apenas o CSS de autoria e o `<head>` do template, evitando que slides responsivos colapsem para uma única coluna.

Para detalhes sobre o módulo, veja [Dashboard](../reference/modules/dashboard.md).
