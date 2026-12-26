---
id: "BL-112"
title: "Usabilidade e segurança da administração do sistema"
status: "backlog"
date: "2026-12-18"
author: "architect"
target_repo: "conn2flow"
summary_short: "Priorizar decisões visíveis, reversíveis e auditáveis sem restringir a personalização."
---

# BL-112 — Usabilidade e segurança da administração do sistema

## Desdobramento

Perfil REQ-379, Usuários e Perfis REQ-380, infraestrutura REQ-381, Ambiente REQ-378 e REQ-383, auditoria BL-116. Autorização REQ-376 e autenticação REQ-377.

## Propostas para refinamento por módulo

1. Perfil do usuário. Em gestor/modulos/perfil-usuario/perfil-usuario.php já existem sessões, revogação, 2FA, recuperação, vínculos sociais e PAT por escopo. Reunir pendências no topo com atalhos. Mostrar sessão atual, método, último uso, expiração e escopos por token. Sinalizar PAT legado e orientar substituição. Reautenticar antes de ampliar acesso, emitir credenciais, desligar 2FA ou remover o último método de recuperação. Garantir alternativa de recuperação testada.
2. Usuários. Oferecer filtro por origem, data, confirmação, perfil e atividade. Indicar origem desconhecida nos antigos. Separar suspender, encerrar sessões e revogar credenciais. usuarios.php:893–925 limpa usuarios_tokens na inativação ou exclusão. bibliotecas/usuario.php:1299 verifica usuário ativo no PAT. Testar reativação para impedir retorno involuntário de tokens anteriores. Prever revisão em lote com contagem, motivo e proteção do último administrador.
3. Usuários Perfis. usuarios-perfis.php:184 e 847 limpa o padrão sem filtro de idioma, enquanto o cadastro o consulta por idioma. Reproduzir com dois idiomas. Verificar isolamento também ao substituir permissões (751 e 827). Propor gravação atômica, comparação antes/depois, simulação por usuário e alerta de perda do último administrador. usuarios.php:551–655 ajusta permissões de gestores ao mudar perfil. Antecipar quantos membros serão atingidos.
4. Módulos, Grupos e Operações. Partir de grupo → módulo → operação → perfis com acesso, com navegação inversa por usuário. modulos.php:658 altera grupo e modulos-operacoes.php:227–240 compõe identificador por módulo. Antes de renomear, mover ou inativar, listar referências, conflitos e permissões órfãs. Separar organização de menu de autorização real. Validar acesso no servidor em página, AJAX e API. Simular troca de grupo sem mudança acidental de acesso.
5. Ambiente. Manter abas e incluir busca, estado efetivo, origem do valor, mudanças pendentes e resumo antes de salvar. Separar testes de conexão de rotação JWT e revogação de navegadores. admin-environment.php:850,1104 e HTML paypal_secret preenchem o campo com o segredo salvo. Priorizar campos de substituição vazios, indicador configurado, preservação no envio vazio, segredo ausente de HTML, respostas e logs. Testar conexão no servidor sem reenviar o segredo ao navegador.
6. Estender depois a auditoria de alterações administrativas. Mostrar autor, momento, origem e diferença sem segredos. Homologar navegação por teclado, foco após erro, 393 px e desktop, PT-BR e EN. Tematização fora da frente.

## PayPal no Core

gestor/config.php:230–235 alimenta o modo global. bibliotecas/paypal.php:403–418 alterna entre configuração do banco e padrão. bibliotecas/pagamentos-gateways.php:77–89 registra driver e controladores/plataforma-gateways/plataforma-gateways.php trata callbacks. Retirada do modo global planejada na REQ-382. Preservar driver, callbacks e compatibilidade. Mudança financeira exige lote próprio e prova comportamental.
