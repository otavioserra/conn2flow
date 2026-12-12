---
title: "API de módulos"
description: "Despacho autenticado para hooks de módulos."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/bibliotecas/api-crud.php
verified_at: 7dce22e9
---

# API de módulos

Qualquer rota `/_api/{modulo-id}/...` que não seja uma família interna (`auth`, `oauth`, `status`, `health`, `project`, `system`, `modulo-distribuido`) chega a `api_handle_modulo()`. É por aqui que um módulo expõe a própria API: ou com um hook `api` escrito pelo módulo, ou ligando o CRUD canônico no manifesto.

O id é normalizado para letras minúsculas, dígitos, hífen e sublinhado. A rota exige bearer token válido. Corpo que não seja JSON válido retorna 400. O handler une dados de query string e corpo JSON, com o corpo vencendo chaves duplicadas, e chama primeiro o hook `api` do módulo alvo.

## Hook `api` do módulo

Um resultado com `erro` produz o código informado ou 500; sucesso usa `dados`, `mensagem` e `code` quando presentes. O método HTTP da ação não é imposto pelo despachante geral; cada módulo deve validar seu próprio contrato. Veja [hooks](../../concepts/hooks.md).

## CRUD canônico

Quando o módulo não tem hook `api`, ou o hook não responde, o Core tenta o CRUD canônico (`gestor/bibliotecas/api-crud.php`). Ele só atende módulos que habilitam a seção `api.crud` no próprio `<modulo>.json`: ter tabela não basta, e só as colunas listadas em `campos` entram e só as de `leitura` saem. Se nem o hook nem o CRUD atenderem, a resposta é 404.

| Método e rota | O que faz |
|---|---|
| `GET /_api/{modulo}/` | Lista paginada (`page`, `per_page` de 1 a 100, padrão 20, `sort`, `order`, `search`, `status`) |
| `GET /_api/{modulo}/{id}` | Lê um registro pelo id alfanumérico ou numérico |
| `POST /_api/{modulo}/` | Cria |
| `PUT /_api/{modulo}/{id}` | Atualiza tudo (exige os obrigatórios) |
| `PATCH /_api/{modulo}/{id}` | Atualiza só o que veio |
| `DELETE /_api/{modulo}/{id}` | Exclui (lógica, `status` D, ou definitiva, conforme o manifesto) |
| `POST /_api/{modulo}/{id}/status` | Alterna entre ativo e inativo |
| `POST /_api/{modulo}/{id}/clone` | Clona o registro |

Cada chamada confere o escopo do token (`read` basta para `GET`; os demais métodos exigem `write`), o acesso do perfil ao módulo e a permissão da operação, como no painel; faltando qualquer um, a resposta é 403. Método que o módulo não oferece responde 405.
