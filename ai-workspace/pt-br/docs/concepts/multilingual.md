---
title: "Sistema multilíngue"
description: "Como o Conn2Flow detecta o idioma na URL ou cookie, isola páginas e recursos por idioma e o que considerar ao manter sites em mais de uma língua."
section: concepts
order: 60
sources:
  - gestor/config.php
  - gestor/gestor.php
  - gestor/bibliotecas/gestor.php
  - gestor/bibliotecas/lang.php
verified_at: ad58064f
---

# Sistema multilíngue

Publicar um site ou painel em mais de um idioma exige duas coisas: saber **qual língua o visitante espera ver** e garantir que cada página, texto de botão e componente exista naquela língua sem misturar conteúdos.

No Conn2Flow, o suporte multilíngue funciona por **isolamento explícito**. Em vez de traduzir textos automaticamente em tempo real, o sistema mantém páginas e recursos separados para cada idioma configurado e seleciona o conjunto certo logo no início da requisição.

## Como o idioma ativo é escolhido

A lista de idiomas aceitos pela instalação é definida na variável `LANGUAGES` do `.env`. Quando uma requisição chega:

1. **Prefixo na URL:** `gestor_config()` verifica se o caminho começa com um código de idioma válido (como `/en/...`). Se começar, retira esse prefixo do caminho interno da rota e passa a incluí-lo automaticamente nas URLs raiz geradas pelo sistema.
2. **Cookie de idioma:** se a URL não trouxer prefixo, um cookie de idioma válido pode definir o idioma ativo da requisição.
3. **Resolução da página:** o roteador consulta no banco apenas páginas cujo campo `language` corresponda ao idioma ativo. A lista de idiomas disponíveis para uma página (usada, por exemplo, em seletores de idioma) é montada consultando as páginas correspondentes nos demais idiomas.

> [!WARNING]
> Adicionar um prefixo de idioma na URL sem criar a página e os recursos correspondentes resulta em página ausente. O roteador não traduz HTML existente nem faz fallback automático para outro idioma.

## Isolamento de recursos e variáveis

Cada idioma vive em sua própria estrutura tanto nos arquivos de autoria quanto no banco de dados:

- **Arquivos de autoria:** ficam separados em `resources/<idioma>/`.
- **Banco de dados:** cada idioma gera registros independentes. A ausência de um recurso em um idioma não dispara nenhuma tradução automática.
- **Textos de interface:** as variáveis do sistema são sempre consultadas usando o idioma ativo. Por isso, qualquer texto exibido em telas ou módulos precisa ter pares equivalentes nos recursos de cada idioma suportado.

Para aprofundar como esses arquivos são compilados e onde o idioma ativo fica armazenado durante a requisição, consulte [recursos](resources.md) e [variáveis globais](global-variables.md).

## Sobre `gestor/bibliotecas/lang.php` e `__t()`

Ao explorar o código do core, você pode encontrar a biblioteca `gestor/bibliotecas/lang.php`, que implementa um dicionário JSON separado com a função `__t()` (devolvendo a própria chave quando a tradução não existe).

Vale observar que esse mecanismo **não substitui** os recursos `variables` compilados — inclusive, o arquivo JSON padrão esperado por essa biblioteca não está presente no core atual. Para qualquer conteúdo do site ou do painel administrativo, utilize sempre os recursos organizados por idioma.
