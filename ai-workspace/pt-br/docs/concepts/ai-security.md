---
title: "Segurança da IA e superfícies administrativas"
description: "Entenda a diferença entre filtrar o que aparece no editor de IA e autorizar escrita no servidor, além dos achados conhecidos da revisão de segurança do core."
section: concepts
order: 120
sources:
  - gestor/bibliotecas/ia.php
  - gestor/bibliotecas/interface.php
  - gestor/bibliotecas/seguranca.php
  - gestor/controladores/api/api-module-distributed.php
verified_at: 0ccf7099
---

# Segurança da IA e superfícies administrativas

Em instalações com múltiplos usuários ou perfis de acesso distintos, uma armadilha comum é confundir **esconder um item na tela** com **bloquear o acesso no servidor**. Entender essa fronteira é essencial ao configurar recursos de IA e painéis administrativos no Conn2Flow.

## Editor de IA: visibilidade não é autorização

O editor de IA carrega modelos e prompts através da biblioteca `ia.php`. Hooks de filtro como `ia.models.available` e `ia.prompts.load.where` permitem restringir quais modelos e prompts aparecem na interface para determinado usuário.

Porém, **esses filtros controlam apenas a listagem**. Eles não equivalem a uma camada de autorização de escrita: as rotas responsáveis por editar e excluir prompts aplicam filtros próprios de consulta e precisam ser avaliadas separadamente em projetos multiusuário.

## Achados conhecidos da revisão de segurança do core

Uma revisão de segurança do core registrou **onze achados** ainda propostos para correção. Ao planejar a segurança de uma instalação — especialmente em ambientes multiusuário ou expostos à internet —, leve em conta que esses pontos abrangem:

1. Consulta e ordenação da listagem administrativa.
2. Ações mutáveis expostas por requisições `GET`.
3. Validação de nomes de coluna em consultas.
4. Escapes em funções compartilhadas.
5. Limites de tentativas no segundo fator de autenticação.
6. Tipos de upload que podem ser executados como conteúdo ativo no navegador.
7. Vínculo e tempo de duração da sessão.
8. Verificação de e-mail no login social.
9. Sigilo de informações em logs SMTP.
10. Controle de autoria na manipulação de prompts.
11. Proteção contra repetição (*replay*) no canal de módulos distribuídos.

Não trate a existência da proposta de correção como garantia de que o ajuste já foi implementado.

> [!CAUTION]
> Em instalações multiusuário, restrinja quem tem permissão para editar prompts e revise todos os endpoints administrativos expostos a perfis de menor privilégio. Proteja o acesso aos logs do servidor e trate arquivos HTML/SVG enviados por usuários como conteúdo ativo.

## Onde consultar a referência técnica

As funções concretas dessas camadas estão documentadas em [referência de IA](../reference/libraries/ia.md), [interface](../reference/libraries/interface.md) e [segurança](../reference/libraries/seguranca.md). O acompanhamento do status de cada correção acontece no trabalho de segurança do projeto, e não nesta página pública.
