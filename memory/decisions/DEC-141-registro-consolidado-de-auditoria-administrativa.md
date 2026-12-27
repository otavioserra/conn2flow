---
id: "DEC-141"
title: "Registro consolidado de auditoria das ações administrativas"
status: "proposed"
date: "2026-12-27"
author: "architect"
target_repo: "conn2flow"
summary_short: "Tabela auditoria_eventos, gravada na origem e somente de acréscimo, com modelo comum de evento, redação por lista permitida, leitura restrita à instalação e retenção configurável que, por padrão, não remove nada."
---

# DEC-141: registro consolidado de auditoria administrativa

Origem: REQ-444 / BATCH-454, a partir do [BL-116](../backlog/sistema/BL-116-sistema.md).

> **Estado: proposta, aguardando confirmação do Master.** Redigida pela coordenação da onda sem decisão humana e atualizada em 27/12/2026 com o que foi implementado e revisado ([BATCH-454](../implementation/BATCH-454.md)). As escolhas a confirmar estão no fim deste documento. Lacunas e fontes atuais: [inventário](../reports/REPORT-2026-12-27-req-444-inventario-auditoria.md).

## Contexto

As ações administrativas já deixam rastro, mas em lugares diferentes: logs em disco (`autoridade-administrativa`, `ambiente-segredos`, cadastro), a tabela `historico` e as próprias tabelas de domínio. Isso tem quatro problemas:

1. Não há onde consultar. Os logs são arquivos no servidor.
2. Nenhuma fonte tem o modelo completo. Nenhuma diz a instalação, e só o log do cadastro público diz o canal.
3. Criar ou revogar PAT e encerrar sessão, pelo próprio titular, não geram evento.
4. O `historico` guarda e-mails antes e depois, não tem resultado e usa a conta 1 quando não sabe o autor.

## Decisão

### 1. Uma tabela nova, gravada na origem

`auditoria_eventos` recebe uma linha por ação, gravada pelo código que a executou. As funções de auditoria atuais passam a gravar também nela. O log em disco continua como está. A exceção são as recusas anônimas (item 9).

A chave primária é `int`, não `bigint`: a identidade `bigint` do Phinx quebra no SQLite.

O registro é **somente de acréscimo**: a biblioteca não oferece função de alterar nem de apagar, e a tela não tem ação de escrita.

### 2. Modelo comum do evento

| Campo pedido no BL-116 | Coluna | Conteúdo |
| --- | --- | --- |
| Identificação | `id_auditoria_eventos`, `uid` | Chave numérica e identificador público aleatório de 32 hex |
| Autor | `autor_tipo`, `id_usuarios_autor` | `conta`, `servidor` ou `anonimo`; id só quando for `conta`, senão `NULL`. Nunca o padrão 1 |
| Instalação | `instalacao_id` | `admin_instalacao_id()`; vazio quando o `.env` ainda não tem o id |
| Canal | `canal` | `web`, `app`, `distribuido`, `pat`, `cli`, `cron` ou `desconhecido` |
| Recurso | `recurso_tipo`, `recurso_id` | `usuario`, `perfil`, `pat`, `sessao`, `env`, `modulo`, `plugin` + id interno |
| Horário | `instante` | Época UTC em segundos |
| Resultado | `resultado`, `codigo` | `ok`, `recusado`, `falhou` ou `incerto`, com o código da recusa |
| Diferença redigida | `diferenca` | JSON, conforme o item 3 |
| Classificação | `classe`, `acao`, `versao` | `concessoes`, `fatores`, `sessoes`, `pat` ou `configuracao`; nome da ação; versão do formato |

`incerto` é um resultado próprio. É o caso de `publicacao-incerta`: o `.env` pode ou não ter ficado com o valor novo, e chamar isso de falha seria errado.

`canal` vem de `admin_canal()`. Se ela lançar exceção, grava-se `desconhecido`, nunca um palpite.

### 3. Redação por lista permitida, na gravação

Cada ação declara os campos que pode gravar. **Campo não declarado é descartado.** Uma lista de proibidos falharia no primeiro campo novo que alguém esquecesse.

Nunca é gravado, exibido ou devolvido pela API da tela:

- senha, token, PAT inteiro ou o seu prefixo (ele contém 8 caracteres reais da chave), segredo TOTP, código de recuperação ou de confirmação;
- hash, digest, lacre HMAC, `credencial_hash` e `pubID` da sessão;
- valor de qualquer chave do `.env`;
- nome, e-mail e telefone; nome dado ao PAT ou à passkey; motivo em texto livre.

Como a mudança aparece:

| Caso | Registro |
| --- | --- |
| Segredo ou chave do `.env` | Só o nome: `{"mudou":["EMAIL_PASS"]}`. Sem valor, máscara, tamanho ou "antes e depois" |
| PAT | Id interno, escopos e data de expiração |
| Sessão | Quantidade encerrada; o `pubID` não entra |
| Concessão | Ids de perfil e de conta, incluídos e retirados |
| Vínculo administrativo | `uid` do vínculo, onde o motivo já está |

`ambiente_segredos_redigir()` é aplicada na gravação e na saída, como última defesa. Se ela alterar algo, a lista permitida tem um defeito.

Campo permitido também precisa de formato. Os testes de isca acharam, durante a implementação, um vazamento real: um segredo TOTP em base32 era aceito nos campos `codigo` e `chave`; foi corrigido. O formato `slug` recusa `c2f_pat_` e valores que comecem com 32 hexadecimais.

### 4. Minimização

- **IP e navegador não são gravados**, nem truncados. Nenhuma das cinco classes precisa deles para dizer quem fez o quê.
- O nome do autor não é copiado. A tela o resolve pelo id, na leitura, e o escapa. Conta excluída ou anonimizada aparece como tal, e o evento permanece com o id.

### 5. Retenção configurável, sem remoção

`AUDITORIA_RETENCAO_DIAS` no `.env`, lida em `config.php`. **Padrão `0`: guarda tudo.** Valor inválido vale `0`.

Pela DEC-136, nada é removido sem confirmação humana. Nesta decisão o prazo só **informa**: a tela mostra quantos eventos passaram dele. Não existe expurgo, nem desligado. Quando existir, deverá mostrar a contagem, exigir confirmação explícita e registrar o próprio evento.

### 6. Isolamento entre instalações

- Toda leitura filtra por `instalacao_id = admin_instalacao_id()`. O id não é aceito da requisição.
- Sem id, a leitura mostra só as linhas sem id, com aviso. Depois que o id é criado, as linhas antigas saem da lista e a tela informa quantas são.
- Gravação e leitura recusam a conexão distribuída (`$_BANCO['distribuido']`): evento local não vai para o banco de outra instalação, nem o contrário.
- **Limite:** cópias com o mesmo `.env` têm o mesmo id e não são distinguidas.

### 7. Permissão de leitura

Módulo `admin-auditoria` 1.0.0, somente leitura, classe `S` (sensível) e na lista de itens sensíveis. É entregue só ao perfil `administradores`, no menu do grupo `administracao-sistema`. Além da conferência central de entrada no módulo, `gestor_acesso()` é chamada na página e na chamada AJAX. O único POST é `eventos`. Não há `DELETE` nem `UPDATE` na tabela.

**Quem concede o módulo.** Comparar privilégios ficou separado de conceder. Para dar `admin-auditoria` por perfil ou pacote, o operador precisa ter o módulo gravado ou cobrir todos os itens sensíveis em uso. Sem isso, com o perfil `administradores` reduzido e sem contas, um delegado só com `usuarios` e `usuarios-perfis` recebia a auditoria implícita e conseguia concedê-la ao próprio perfil. No segundo caminho, mover uma conta (inclusive a própria) para um perfil que já tem o módulo, como o nativo reduzido, exigem-se só os itens do Core em uso.

Limitações conhecidas:

- **Perfil "só auditor" (B3).** Com a auditoria retirada do nativo e dada a outro perfil, o administrador nativo recebe `TERCEIRO_PRIVILEGIADO` ou `CONCESSAO_ACIMA` sobre essa conta. Não se monta um perfil "só auditor" fora do alcance do nativo, e não dá para negar a auditoria a quem tem todo o resto: a pessoa a concede a si.
- **Custo da regra de concessão (N2).** Se um terceiro perfil em uso tem um item do Core que o nativo não tem (testado com `admin-cron`), o administrador personalizado que cobre o nativo deixa de conseguir mover contas para ele (`OK` antes, `CONCESSAO_ACIMA` agora). Falha para o lado seguro.
- **Senha e reativação.** Um delegado que cobre o nativo reduzido ainda pode trocar a senha ou reativar uma conta desse nativo, que agora lê a auditoria. O caminho é anterior ao lote no essencial: [BL-195](../backlog/sistema/BL-195-sistema.md).

### 8. Gravação de melhor esforço, depois da ação

O evento é gravado depois que a transação da ação termina, como já é feito com o log. Falha ao gravar não desfaz a ação: vai para o `error_log`, sem os dados do evento.

O custo é conhecido: uma queda entre a ação e o registro perde o evento. A alternativa, gravar na mesma transação, bloquearia a administração quando a auditoria falhasse, e não serve para o `.env`, que não é transacional.

Evento enfileirado sob trava é gravado no fim da requisição, mesmo depois de um `ROLLBACK`. Não há chamador atual nessa situação; o limite está em comentário no código ([BL-196](../backlog/sistema/BL-196-sistema.md)).

`sessoes-encerradas` e `sessao-encerrada` só são registradas quando ao menos uma sessão foi encerrada. `pat-revogado` lê o status anterior.

### 9. Recusas anônimas ficam fora da tabela

Recusa a quem não se identificou não vira linha: não há limite de volume, e nada ali é apagado (30 POSTs em `signup-invite/` sem CSRF geravam 30 linhas). O log em disco continua a recebê-las. A exceção é a chave de acesso recusada com desafio válido, que conta no limite de tentativas da entrada; sem desafio válido, também fica de fora.

## Alternativas rejeitadas

| Alternativa | Motivo |
| --- | --- |
| Visão unificada sobre as fontes atuais | Parte são arquivos, sem índice; o `historico` não tem resultado, canal nem instalação, erra autores e guarda e-mails; os eventos de PAT e sessão não existem para serem lidos |
| Ampliar o `historico` | É usado por todos os módulos para outra finalidade, e herdaria os dados pessoais já gravados |
| Importar os logs antigos | O formato não tem instalação nem canal. Seria preciso inventá-los |
| Redigir só na tela | O segredo ficaria no banco e nos backups |
| Gravar na mesma transação | Ver item 8 |
| Lacre à prova de adulteração agora | Quem tem o banco e o `.env` contorna um HMAC local. Exige desenho próprio; vai ao [BL-191](../backlog/sistema/BL-191-sistema.md) |

## Consequências

- A tela começa **vazia**. Eventos anteriores continuam só nos logs.
- Cada ação administrativa custa um `INSERT` a mais.
- Ação nova precisa ser declarada na lista. Sem isso, não entra na tabela, e um teste acusa.
- Quem altera o banco diretamente pode alterar a auditoria. Ela serve para acompanhar, não como prova pericial.
- O módulo novo entra na conta de cobertura dos itens sensíveis (`autoridade_cobre_em_uso()`). A regra de quem o concede (item 7) e o custo N2 decorrem disso, e as proteções de cobertura do Core e de continuidade têm teste, conferido por mutação.
- Recusas anônimas não aparecem na tela.

## Pontos para decisão do Master

1. Gravação de melhor esforço, depois da ação.
2. Retenção padrão `0`, sem expurgo.
3. Não gravar IP nem navegador.
4. Leitura só para o perfil `administradores`.
5. Eventos sem id de instalação ficam ocultos, com aviso.
6. Menu no grupo `administracao-sistema`.
7. O administrador personalizado de cobertura total pode conceder o módulo a si.
8. B3: aceitar que não há perfil "só auditor" fora do alcance do nativo nem como negar a auditoria a quem tem todo o resto.
9. Critério "só os itens do Core" no caminho da conta.
