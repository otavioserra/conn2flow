---
title: "Módulo admin-auditoria"
description: "Consulta somente leitura das ações administrativas da instalação."
section: reference
module: admin-auditoria
sources:
  - gestor/modulos/admin-auditoria/admin-auditoria.php
  - gestor/modulos/admin-auditoria/admin-auditoria.js
  - gestor/modulos/admin-auditoria/admin-auditoria.json
  - gestor/bibliotecas/auditoria.php
  - gestor/db/migrations/20261227120000_create_auditoria_eventos_table.php
verified_at: a4eac0149
---

# Módulo admin-auditoria

Mostra quem mudou acessos, verificação em duas etapas, sessões, chaves de API e configurações nesta instalação, com horário, canal e resultado. Não altera, não exporta e não apaga nada.

## Como usar

Abra admin-auditoria/ (menu Administração do Sistema). Filtre por assunto, resultado, canal, número da conta e período; **Detalhes** mostra o que mudou. O registro começa com a versão que criou a tabela: o que aconteceu antes está só nos arquivos de `gestor/logs/`.

Só o perfil `administradores` recebe o módulo. Um perfil administrativo personalizado que tenha todos os outros módulos sensíveis continua administrando como antes. Para conceder o módulo, a si ou a outro perfil, precisa ter também todos os itens sensíveis em uso na instalação; a concessão é registrada.

## Referência técnica

A página trata `painel` e o AJAX aceita apenas `eventos`, por POST. As duas entradas conferem `gestor_acesso(false, 'admin-auditoria')`.

`auditoria_registrar($acao, $campos)` grava uma linha em `auditoria_eventos` depois da ação. As funções que já registravam em arquivo (`autoridade_auditar()`, `ambiente_segredos_auditar()`, `cadastro_convite_auditar()`) a chamam, então o código novo normalmente só precisa delas. Uma ação nova tem de entrar em `AUDITORIA_ACOES`, com os campos e o formato de cada um: ação ou campo fora do mapa é descartado.

| Classe | Exemplos |
| --- | --- |
| `concessoes` | contas, perfis, catálogo, plugins, perfis da API, convites |
| `fatores` | verificação em duas etapas, chave de acesso recusada |
| `sessoes` | sessão encerrada pelo titular |
| `pat` | chave de API criada ou revogada |
| `configuracao` | nomes das chaves do `.env` que mudaram, modo de autorização |

Resultados: `ok`, `recusado`, `falhou` e `incerto` (a gravação pode ou não ter ocorrido).

`AUDITORIA_RETENCAO_DIAS` no `.env` informa por quantos dias guardar. O padrão `0` guarda sem prazo. O valor só faz a tela contar os eventos mais antigos.

## Limitações confirmadas

> [!CAUTION]
> A gravação é de melhor esforço: se ela falhar, a ação segue e a falha vai para o log de erros do PHP. Uma queda entre a ação e o registro perde o evento. Não há lacre contra alteração feita direto no banco.

- IP, navegador, nome, e-mail, motivo escrito e valores nunca são gravados. O nome do autor é lido na hora da consulta.
- Cada instalação vê só os próprios eventos. Os gravados antes de ela ter `INSTALACAO_ID` ficam guardados e aparecem como contagem.
- A conexão com banco distribuído não grava nem lê.
- Saída comum, troca de senha e tentativas de entrada por senha não geram evento.
- Recusa a visitante sem conta, como a de um convite inválido, fica só nos arquivos de `gestor/logs/`: ele poderia repeti-la sem limite. A chave de acesso recusada é registrada enquanto vale o limite de tentativas da entrada.

## Veja também

- [Logs](../libraries/log.md)
- [Perfis de usuário](usuarios-perfis.md)
