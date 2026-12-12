---
title: "Administração do site em Tailwind"
description: "Guia prático para operar produtos, cupons, afiliados, fretes, pedidos, assinaturas, gateways, apresentações e módulos de operação no painel do site."
section: guides
order: 96
verified_at: 914c7b10
---

# Administração do site em Tailwind

Neste guia, você vai conhecer como operar os módulos comerciais e operacionais do projeto **Conn2Flow Site** no painel administrativo.

Todos os módulos utilizam a mesma base visual em Tailwind v4 do Core: formulários, seletores, abas, cartões, tabelas e dicas de ajuda seguem um padrão consistente. Você pode acessar qualquer módulo pelo menu lateral ou pelo Dashboard.

> [!NOTE]
> A visibilidade de cada módulo e de suas ações depende diretamente das permissões do seu perfil de usuário. Este guia descreve o funcionamento da interface, mas não concede acesso a operações restritas.

## Produtos e catálogo

- **Products:** edite a descrição do item com o editor Quill, selecione a imagem pelo seletor administrativo de arquivos e revise preço, valor promocional, período e regras de frete. Os campos monetários exibem máscara formatada na tela, mas são enviados ao servidor em formato decimal. Sempre confira a mídia escolhida no seletor antes de salvar. A página pública do produto conta com edição visual e link direto; ações como desativar e excluir possuem dicas próprias, e a exclusão exige confirmação explícita.
- **Stripe Products:** organiza título e ações principais antes do bloco de sincronização. Produtos vinculados ao Stripe herdam dados protegidos da origem — os campos bloqueados servem apenas para leitura e não devem ser usados para tentar alterar o preço original do Stripe.
- **Products Index:** exibe modelos de listagem em cartões compactos, com prévia do widget e botão de cópia rápida.
- **Product Types e Product Reviews:** compartilham os mesmos campos, seletores, checkboxes e botões padronizados do painel.

## Cupons e afiliados

Ao cadastrar um cupom, **escolha primeiro o tipo de desconto** antes de digitar o valor. A interface alterna automaticamente entre dois campos:

- **Percentual:** aceita valores de `0` a `100`, com até duas casas decimais.
- **Valor fixo:** exibe máscara monetária conforme a moeda selecionada.

Apenas o campo visível envia `discount_value` ao servidor; o outro permanece oculto e desabilitado para evitar conflito. O campo de valor mínimo também aplica máscara monetária. Em **Onde Vale**, você pode selecionar múltiplos produtos ou assinaturas; o campo de duração controla as opções específicas de recorrência.

Os módulos de **Afiliados** seguem o mesmo padrão de campos monetários, percentuais e controles compartilhados.

> [!IMPORTANT]
> As máscaras visuais facilitam a digitação, mas limites, regras de elegibilidade e autorizações continuam sendo validados no servidor. Um valor formatado na tela nunca representa confirmação de pagamento ou repasse.

## Fretes, pedidos e relatórios

- **Shipping Methods:** reúne a listagem e o formulário de métodos de entrega com nome, tipo e configuração em JSON. Os tipos disponíveis na interface são `fixed_table`, `free_over`, `pickup` e `melhor_envio`. Revise o JSON exigido pelo tipo escolhido antes de salvar. Os botões de editar e excluir contam com dicas explicativas, e a exclusão passa por formulário com confirmação.
- **Orders:** utiliza os seletores compartilhados do painel no formulário do comprador.
- **Sales Reports:** traz seletor de tipo e filtros padronizados — confira os filtros ativos antes de gerar o relatório.
- **Analytics Manager:** aplica o mesmo seletor com busca tanto na página principal quanto no pipeline.

A padronização visual dos controles melhora a usabilidade, mas não altera regras de cálculo nem o comportamento de integrações externas.

## Assinaturas e gateways

- **Subscriptions:** mantém seletores flutuantes, ações de edição com dicas e modal dedicado para logomarca.
- **Planos e estágios de serviço:** utilizam campos padronizados e botões compactos de cópia.
- **Gateways:** destaca qual provedor está configurado como padrão. Configurar um gateway continua exigindo o preenchimento completo das credenciais de integração.

> [!TIP]
> A atualização visual das telas não substitui a validação de cobrança real. Sempre teste novas configurações de gateway no ambiente de sandbox/testes do provedor antes de operar em produção.

## Apresentações e Dashboard

Para criar ou ajustar uma apresentação, abra o módulo **Presentations**, clique em **Editar Visual** e revise os slides. Para incorporá-la ao painel inicial, acesse **Widgets e Métricas** no Dashboard, selecione `presentations` e escolha o registro ativo no idioma atual.

Controles como setas, pontos indicadores, contador e barra de progresso aparecem conforme as opções marcadas na apresentação e exigem mais de um slide. O botão de tela cheia também depende da opção correspondente estar habilitada.

No front-end público, o widget carrega o CSS autoral e o `head` do template antes dos estilos do próprio registro — a folha pré-compilada parcial do template não é injetada depois da folha da página, o que preserva o comportamento responsivo dos slides. Já no Dashboard, o compilador Tailwind do iframe gera a folha completa por último, e a apresentação ocupa toda a altura útil do cartão. Veja mais detalhes em [Dashboard](../reference/modules/dashboard.md).

## Operações, conteúdo e documentação

- **Host Manager:** mantém a barra de navegação comum nas sete telas administrativas. O menu de ações fecha automaticamente ao clicar fora, e títulos e ícones seguem o padrão do painel.
- **Social Connections, Social Apps, catálogo 3D e módulos distribuídos:** adotam a mesma estrutura Tailwind, cada um com suas operações e permissões específicas. O Workspace Social do editor depende dos módulos do projeto que o disponibilizam.
- **Documentation:** exibe o status da última geração da documentação. Os guias privados em `documentation/<módulo>/` listam as ações declaradas no manifesto administrativo e filtram páginas de edição, clonagem e visualização. Já o acervo público `docs/` é gerado a partir do Markdown bilíngue — editar os recursos gerados diretamente pelo painel não é persistente e será sobrescrito na próxima geração.

## Fontes verificadas

Conteúdo conferido nos controladores, scripts, widgets, manifestos e páginas de autoria dos módulos `products`, `stripe-products`, `products-index`, `product-types`, `product-reviews`, `coupons`, `affiliates`, `shipping-methods`, `orders`, `sales-reports`, `analytics-manager`, `subscriptions`, `subscriptions-plans`, `subscriptions-service-stages`, `gateways-pagamentos`, `presentations`, `host-manager` e `documentation` do Conn2Flow Site (consolidação `a7192e75`). Os contratos compartilhados estão descritos em [Interface administrativa](../concepts/admin-interface.md) e [Controles](../reference/libraries/controles.md).
