---
id: "DEC-140"
title: "Bundle Tailwind v4 consolidado por projeto, com delta online"
status: "accepted-pending-human-homologation"
date: "2026-12-25"
author: "architect"
target_repo: "conn2flow"
summary_short: "Modo opt-in em que um único bundle Tailwind do projeto serve de base às páginas dos layouts listados. A folha antiga só sai quando todas as suas regras estão no bundle. css:rebuild é obrigatório depois de deploy e ao desligar."
---

# DEC-140: bundle Tailwind consolidado por projeto

Origem: [REQ-440](../human-requests/req-440.md) / [BATCH-450](../implementation/BATCH-450.md), a partir do [BL-085](../backlog/BL-085-tailwind-bundle-consolidado-por-layout-projeto.md).

## Contexto

Layout, página, componente e template têm, cada um, a sua folha Tailwind. No `<head>` elas se empilham, e todas usam `@layer utilities`. A ordem que o Tailwind calcula vale só dentro de cada folha. Entre folhas, vence a última: um `.hidden` da página anula o `lg:flex` do layout.

A saída até aqui era o `tailwind_bundle` por página. Ele resolve, mas é manual, repete o CSS do layout em cada página e obriga a recompilar todas quando o layout muda.

## Os três mundos

| Mundo | Fonte | Entrega | O que muda |
| --- | --- | --- | --- |
| Core | `system-input.css`, tokens `--c2fc-*` | Folhas do painel | Nada |
| Projeto | `contents/tailwindcss/input.css`, layouts, páginas, componentes e templates | Um bundle, nos layouts que o projeto listar | Modo novo, opcional |
| Editor online | Tailwind no navegador e `browser-contract.css` | Delta em `css_compiled` | O bundle passa a ser a base; a experiência é a mesma |

Servir as páginas e editar online não exigem Node. O bundle viaja pronto no pacote. Refazê-lo no ambiente exige: veja o passo obrigatório abaixo.

## Decisão

1. **Opt-in por projeto.** `contents/tailwindcss/consolidado.json`, com `ativo: true` e a lista de layouts. Ausente, inválido ou desligado, a saída é igual byte a byte à anterior.
2. **Uma compilação.** Uma passada lê todos os recursos que podem aparecer nas páginas dos layouts listados e gera `assets/tailwind-projeto/consolidado.css`, servido por `<link>`. `resources:sync` (disco) e `css:rebuild` (banco) usam a mesma função.
3. **O build decide a cobertura.** Um manifesto, fora da área pública, guarda a impressão digital de cada folha contida no bundle e o tamanho do CSS (`css_bytes`). Os detalhes por recurso ficam em `.tailwind-consolidado-recursos.json`, que só o build e a auditoria leem. Uma trava única impede dois builds ao mesmo tempo.
4. **Na dúvida, o comportamento anterior.** Falta de arquivo, manifesto inválido, tamanho diferente do registrado ou layout fora da lista caem no modo antigo. Página sem estilo nunca é resultado aceitável.
5. **Painel fora do modo.** Layouts administrativos, de iframe e do módulo distribuído são recusados no build e ignorados no runtime.

## Contrato de cobertura

**Folha de recurso (`css_precompiled`):** está coberta quando todas as suas regras existem no bundle, com o mesmo resultado. Não há exceção por uso: uma regra a menos basta para a folha continuar entrando, mesmo que o HTML atual não use a classe.

- Para isso ser possível, a compilação recebe também as classes das folhas que o bundle vai substituir. Assim, uma fonte antiga no disco não tira classe do bundle.
- Uma classe que ninguém usa mais sai do bundle só quando a folha que a contém é trocada por um deploy. Até lá, ela fica e só ocupa espaço.
- HTML que muda depois do build torna o registro desatualizado. `css:audit` aponta o caso, e o próximo `css:rebuild` o absorve.

**Delta do editor (`css_compiled`):** não segue a comparação completa, porque é gerado no navegador e o texto das regras difere do gerado pelo build. O delta deixa de ser emitido quando, para tudo o que ele traz:

- a classe existe no bundle, no mesmo contexto (os mesmos pontos de quebra);
- os valores de tema, os `@keyframes` e os `@property` são os mesmos;
- cada regra sem classe também está no bundle.

Dentro de `@layer utilities`, com a mesma classe e o mesmo contexto, só são comparados valores literais simples (número com unidade ou cor) e reservas de `var()` que só o delta tem. Se o projeto redefinir um `@utility`, o delta antigo é tido como coberto e vale a definição do bundle.

O dado no banco não muda, coberto ou não. Casos menores em aberto: [BL-179](../backlog/temas/BL-179-comparacao-do-delta-casos-menores.md).

No runtime, a decisão é por página:

1. A folha do layout final não está coberta: a página inteira segue no modo antigo, sem bundle.
2. A folha do layout está coberta: saem só as folhas cobertas que vêm antes da primeira não coberta. Dali em diante, todas continuam entrando, para não inverter a cascata entre elas.

Ordem no `<head>`: CSS padrão, CSS do projeto, bundle, folhas não cobertas, deltas não cobertos, CSS autoral. As folhas de tema mantêm a posição relativa.

O delta gravado pelo editor vem depois do bundle. Por isso, nesse modo, a captura leva junto as variantes que a página usa e que o Tailwind colocaria depois da classe nova.

## Alternativas rejeitadas

| Alternativa | Motivo |
| --- | --- |
| Um bundle por layout | Repete quase todo o CSS em cada arquivo, perde o cache entre páginas e deixa sem dono o componente usado em dois layouts |
| Remover as folhas por recurso | Fere a DEC-136, impede desligar o modo e deixa sem estilo o recurso que o bundle não cobre |
| Comparar classes no runtime | Custo em toda requisição, e um erro de leitura deixaria a página sem estilo |
| Guardar o bundle no banco | Perde o cache do navegador, aumenta cada página e mistura dado de autoria com derivado |

## `css:rebuild` é obrigatório

Rodar `css:rebuild` **depois de todo deploy** e **ao desligar o modo**. Não é otimização: sem ele, uma página editada online pode perder estilo.

- O deploy troca o bundle do ambiente, feito a partir do banco, pelo do pacote, feito a partir do disco. O do pacote não conhece o que foi editado online.
- Com o modo ligado, a página editada guarda em `css_compiled` só o que faltava no bundle daquele momento. Se o bundle seguinte não tiver as outras classes, ninguém as entrega.
- Ao desligar, o bundle deixa de ser carregado, e o delta parcial fica sem a sua base.

O `css:rebuild` refaz o bundle e as folhas a partir do banco e fecha essa janela. Ele exige Node. Por isso, ambiente sem Node não deve ligar o modo enquanto o [BL-175](../backlog/temas/BL-175-delta-do-editor-depende-do-bundle.md) estiver aberto.

## Consequências

- Classe simples e variante responsiva voltam a ter uma ordem única, sem declaração por página.
- O ganho está no peso das páginas e no `css:rebuild`, que deixa de recompilar uma a uma as páginas cobertas. `resources:sync` fica um pouco **mais lento**: continua gerando as folhas por recurso e acrescenta o bundle.
- Tempos medidos com o código final, em 2026-12-25: `css:rebuild --todos` caiu de 4 min 55 s para 3 min 15 s (uma medida). A sincronização completa subiu de 21,2 para 22,9 s, e com cache, de 6,4 para 8,6 s.
- Peso medido em 74 páginas públicas: HTML de 22,3 para 8,4 MB e CSS dentro do HTML de 15,5 para 1,6 MB. O CSS por link, sem compressão nem cache, subiu de 18,1 para 37,7 MB.
- O navegador guarda o CSS entre páginas. O token em `asset-versions.json` muda quando o conteúdo muda.
- A primeira visita baixa o CSS do projeto inteiro. O bundle parte de cerca de 128 KB, mesmo num projeto pequeno, porque inclui os componentes do Core que podem aparecer nas páginas.
- Duas classes da mesma propriedade no mesmo elemento (`text-gray-500` e uma cor de destaque) passam a depender só da ordem do Tailwind. Antes, a folha posterior decidia. A autoria deve trocar a classe, não somar.
- Medida no projeto de prova, em 2026-12-25: 972 de 1.050 recursos cobertos, num bundle de 338 KB (42 KB com gzip).
- As folhas por recurso continuam existindo e ocupando espaço: são a volta segura.

## Limites

- Uma classe montada em tempo de execução precisa estar em `tailwind_sources` ou `tailwind_safelist`, como antes.
- Folha não coberta ainda pode vencer uma variante do bundle. `css:audit` lista esses recursos e as regras que faltam. São sobretudo 72 templates do Core ([BL-178](../backlog/temas/BL-178-templates-do-core-com-folha-propria.md)).
- Sem Node, o bundle do ambiente só muda quando chega um pacote novo, e o passo obrigatório acima não pode ser cumprido.

## Como desligar

1. Pôr `"ativo": false` em `consolidado.json`, ou retirar um layout da lista, e publicar. O runtime volta às folhas por recurso na requisição seguinte.
2. Rodar `css:rebuild` em seguida. É obrigatório: até ele terminar, as páginas editadas online com o modo ligado podem ficar sem parte do estilo.

O bundle e o manifesto continuam no disco e deixam de ser usados.
