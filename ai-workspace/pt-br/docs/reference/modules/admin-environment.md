---
title: "Módulo admin-environment"
description: "Painel das configurações de ambiente do domínio."
section: reference
module: admin-environment
sources:
  - gestor/modulos/admin-environment/admin-environment.php
  - gestor/modulos/admin-environment/admin-environment.js
  - gestor/modulos/admin-environment/admin-environment.json
  - gestor/modulos/admin-environment/resources
  - gestor/config.php
verified_at: ea442bea
---

# Módulo admin-environment

É a tela administrativa das configurações carregadas do arquivo de ambiente do domínio. Reúne nome do site, sanitização, acesso restrito, CAPTCHA, SMTP, idiomas, login, OAuth, 2FA, JWT e perfis autorizados a chaves de API.

## Como usar

Abra admin-environment/ (mesmo caminho nos dois idiomas), altere as seções desejadas e salve. Os botões de teste conferem CAPTCHA e e-mail com os valores do formulário; a rotação de JWT é uma ação separada. O seletor de perfis lê usuarios_perfis ativos no idioma corrente. Após salvar, recarregue a aplicação para que config.php volte a ler os novos valores do .env.

A busca acima das abas acha abas, seções e campos por nome, finalidade ou chave, sem exigir acento; o que a conta não pode mudar fica de fora, mostram-se até 10 resultados (o aviso diz quantos são), Enter ou Tab levam ao campo e Escape limpa. Junto de cada campo aparece a origem do valor em vigor: arquivo `.env`, padrão do sistema (ausente no arquivo), ambiente do servidor (vale o do servidor, e salvar não o muda) ou referência a outra variável. Antes de salvar, a tela lista pelo nome o que foi mudado e ainda não gravado, inclusive nas confirmações; segredos entram só pelo nome.

## Referência técnica

O caso de página é raiz. O switch AJAX oferece opcao (payload vazio), salvar, buscar-perfis, testar-recaptcha, testar-turnstile, testar-recaptcha-v2, testar-email e rotacionar-jwt. O JS envia o formulário e aciona esses testes. admin_environment_env_read() usa os valores já carregados em $_ENV; env_write() modifica ou acrescenta chaves no arquivo em AUTH_PATH_SERVER/.env. O JSON não possui tabela própria, widget, template, hook nem hooks.api. A consulta a usuarios_perfis sustenta os seletores de perfis.

O salvamento aceita campos presentes na requisição. HTML_SANITIZE, HTML_SANITIZE_JS, CAPTCHA_PROVIDER, TURNSTILE_MODE e SITE_RESTRICTED_ACCESS têm listas de valores válidos; tokens de crawler e ids de perfis restritos são normalizados. Uma guarda impede ligar acesso restrito com lista de perfis que exclua o perfil do operador atual.

As configurações críticas (`admin_environment_criticas()`: destino, servidor e remetente dos e-mails, `EMAIL_ACTIVE`, `APP_ENV`, domínios, acesso restrito, cadastro público, métodos de login, segundo fator, CAPTCHA e limpeza do HTML) pedem a operação `gerenciar-segredos-ambiente`, a confirmação do resumo devolvido em `MUDANCA_CONFIRMAR` e a senha recente. As demais seguem livres para quem tem o módulo. `ENTRADA_RESTRITA` e `ENTRADA_SEM_METODO` recusam o que deixaria os administradores sem entrar; um projeto com login próprio troca essa decisão pelo filtro `entrada.decidir`, no namespace `admin-environment`. A regra fica em `bibliotecas/ambiente-entrada.php` e vale também para a tela de Comunicação, que grava a mesma `MAIL_REDIRECT_TO`. Se os administradores recebem o segundo fator por e-mail, ligar o redirecionamento (por exemplo, numa cópia de produção) é recusado: antes, troque o fator de um deles pelo aplicativo autenticador, no perfil. A confirmação vale 10 minutos, só para a mesma pessoa e a mesma mudança. O teste do login social mostra o mesmo resumo ao trocar o aplicativo. Autorizar um navegador no site restrito e revogar todos também pedem a operação e a senha. `admin_environment_ligado()` lê as chaves de liga/desliga como o runtime.

Os testes de CAPTCHA fazem chamadas aos serviços; o teste de e-mail usa a biblioteca de e-mail. A ação JWT chama jwt_rotate_keys().

## Limitações confirmadas

> [!WARNING]
> A gravação no .env usa a trava `.env.lock` e troca o arquivo inteiro; o atualizador do sistema usa a mesma trava. A tela mostra só o estado dos segredos, nunca o valor. Não coloque valores reais de segredos em documentação ou repositório.

> [!CAUTION]
> O modo de debug do teste de e-mail emite texto diretamente e termina com exit, fora do envelope AJAX comum. Os testes externos e a rotação JWT têm efeitos reais, distintos da simples edição do formulário.

## Veja também

- [Usuários e perfis](usuarios-perfis.md)
- [Perfil do usuário](perfil-usuario.md)
