---
id: "BATCH-415"
req: "REQ-405"
title: "Contas, perfis e último administrador"
status: "approved-with-notes"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-415 — REQ-405: quem muda contas e perfis

Executor B da Onda 2 (BATCH-412). Modelo: Opus 5.6. Sem commit, deploy ou Lab. Homologação humana pendente.

## Antes e depois

| Situação | Antes | Depois |
| --- | --- | --- |
| Quem só tem o módulo Usuários troca senha, e-mail, login, perfil ou situação de um administrador | gravava | recusa; só o nome continua editável |
| Dar a si, a outra conta ou a uma conta nova um perfil com mais acesso que o próprio | gravava | recusa |
| Conceder a um perfil módulo ou operação sensível que o operador não tem | gravava | recusa |
| Criar ou renomear perfil para um identificador que já tem permissões | herdava as permissões | identificador livre em todos os idiomas; sobras de perfil excluído são retiradas |
| Mover conta para perfil que publica, ou reativar esse perfil, sem publicar | gravava | recusa |
| Retirar o último administrador ou publicador, por qualquer tela ou autoexclusão | gravava; só a autoexclusão contava administradores, sem trava | recusa, sem alteração parcial |
| Perfil de outro idioma na edição da conta | campo vazio; salvar exigia trocar o perfil | aparece como "Nome (idioma)" e é preservado |
| Permissões e dados do perfil | gravados em etapas soltas | tudo ou nada |
| Conta inicial renomeada, depois de atualizar (V11) | nascia outra conta `admin`, ativa, com a senha da semente | não renasce |

Instalação sem publicador continua administrando contas comuns.

## Desenho

- Uma decisão por tipo de mudança em `autoridade-administrativa.php`: `autoridade_conta_mudar`, `autoridade_perfil_mudar` e `autoridade_equipe_mudar`, sobre a trava da REQ-404. O resultado é relido depois da escrita e desfeito se exceder o operador.
- Filtro novo `mudanca.decidir`: o projeto endurece qualquer mudança ou libera a que atinge terceiros. Elevação própria não é liberável, e retorno inválido recusa.
- `interface.php`: `status` e `excluir` aceitam `finalizar.guarda`. Módulos sem guarda não mudam.
- Equipe: criar, editar e excluir perfil ou membro usa a mesma trava e preserva o último publicador.
- Autoexclusão: recibo e inativação ficam sob a trava, antes do hook do projeto.
- Auditoria em `log_disco('autoridade-administrativa')`, só com ids.
- Sem migration, tabela de administradores ou número fixo de perfil.
- O Core não tem ação em lote, clonagem nem `api.crud` para usuários e perfis: não havia o que proteger ali.

## V11: confirmada e corrigida

Banco descartável em MariaDB 11.8.8, com o atualizador real. A tela troca o `id` da conta junto com o nome, e a semente procura por `id`.

| Etapa | Antes | Depois |
| --- | --- | --- |
| Instalação nova | cria a conta inicial | igual |
| Renomear e atualizar | conta `#2`, `admin`, ativa, senha da semente, sem perfil | nenhuma conta nova |
| Atualizar de novo | a `#2` permanece | nenhuma conta nova |

A conta recriada fica sem perfil, mas ativa e com a senha da semente, cujo hash é público no repositório. O login com ela não foi testado. Agora a conta inicial só nasce com a tabela vazia. Outras contas da semente continuam sendo inseridas (REQ-206). Contas já recriadas em instalações existentes não foram procuradas nem removidas.

## Arquivos

- Core: `gestor/bibliotecas/{autoridade-administrativa,usuario,usuario-exclusao,interface}.php`; `gestor/modulos/usuarios/usuarios.php`; `gestor/modulos/usuarios-perfis/usuarios-perfis.php`; `gestor/modulos/perfil-usuario/perfil-usuario.{php,json}`; `gestor/modulos/modulos/modulos.php`; `gestor/modulos/modulos-operacoes/modulos-operacoes.php`; `gestor/modulos/{equipe/equipe,interface/interface}.json`; `gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php`.
- Testes novos: `tests/Integration/{ContasPerfisReq405,AutoridadeContasReq405}IntegracaoTest.php`, `tests/Fixtures/AutoridadeBancoIsolado.php` (apoio extraído do teste da REQ-404).
- Testes alterados: `AutoridadeAdministrativaReq404IntegracaoTest`, `AutoridadeProcesso.php`, `UsuarioHierarquia{Harness,Cenarios}.php`, `ExclusaoDadosReq323Test`, `Req206InsertOnlyNaturalKeyTest`, `UsuariosPerfisHooksReq316Test` (o dublê passou a simular a autoridade).

## Provas

| Prova | Resultado |
| --- | --- |
| 9 testes HTTP da primeira entrega contra a fotografia anterior | 7 reprovam; os 2 que passam cobrem uso legítimo |
| Os mesmos 9 no código atual (roteador real, SQLite) | 9 passam, 217 asserções |
| Autoridade das REQ-404 e 405, dois processos reais, no lab (MariaDB e SQLite) | 28 passam, 461 asserções |
| 15 mutações em cópia | 14 reprovadas. A 15ª tira só a conferência antecipada da autoexclusão; a conferência sob a trava continua recusando |
| Unitários vizinhos | 773 testes, 1 falha (`UsuariosPerfisHooksReq316Test`, dublê incompleto), corrigida e repetida com sucesso; 4 pulados |
| Integração vizinha: Ambiente, publicação, sessão, cadastro e convite | 98 testes, 0 falhas |
| Atualizador e semente | 133 testes, 0 falhas |

Duas mutações sobreviveram na primeira rodada (perfil inválido na criação e identificador livre em todos os idiomas). Os testes foram reforçados e passaram a reprová-las.

Comandos: `php vendor/bin/phpunit --bootstrap tests/bootstrap.php <arquivo>`; MariaDB com `C2F_TEST_MARIADB` (ver BATCH-414).

## Site e Lumix (só leitura)

- Nenhum usa as telas alteradas como função, `usuario_equipe_*` ou `usuario_exclusao_*`. Os hooks do Site em `usuarios-perfis` recebem os mesmos argumentos, agora depois da confirmação.
- As escritas próprias do Site continuam funcionando, mas fora da trava: `ecommerce-buyer.php`, `scheduling-clients.site.php`, `subscriptions.*`, `hooks-usuario-ativacao.php`, `hooks-perfil-plano.php`, `host-manager-domain.php`, `orchestrator-provisioning.php`, `user-subscription.php`. As trocas de perfil por plano já têm proteção própria para administradores.
- Conferido por leitura; nenhum teste do Site foi executado.

## Limites

- Sem navegador real, Lab ou suíte completa. HTTP só em SQLite; a concorrência foi provada nas funções, não por duas requisições HTTP.
- Administrador que não publica não inativa, exclui nem troca a credencial de conta que publica.
- Autoexclusão: só o encerramento forçado do processo (sem `shutdown`) ainda deixa a conta inativa; um administrador a reativa e a nova tentativa retoma o recibo.
- Painel em inglês não lista perfis só em português (e o inverso) ao criar conta; na edição, o perfil atual da conta aparece. Quem administra por um perfil do outro idioma troca o idioma do painel. Limite anterior a este lote.
- O limite de PAT por conta e a trava não cobrem as escritas próprias do Site (lista acima).
- Permissão que a tela não mostra só sai pelo servidor ou voltando a aparecer. Vale também para item que um hook do projeto esconda.
- R3: o último administrador ainda pode ser substituído quando as três condições valem juntas: ninguém atende à definição completa (por exemplo, Ambiente pausado); outra conta ativa tem `usuarios`, `usuarios-perfis` e um item sensível que o administrador não tem, ou é um segundo administrador completo que só não publica; e o próprio administrador sai, se inativa ou se exclui. Quem resta pode recolher os itens sem dono. Desde a R5, um operador comum não cria esse item pelas telas. Resolver exige definir quem é administrador (REQ-376).
- Até a REQ-376, só administradores devem ter `modulos` e `modulos-operacoes`.
- O instalador de plugins grava em `modulos` fora da guarda (`gestor/bibliotecas/plugins-installer.php:1396` e `:1413`). Plugins e atualizações podem criar item sensível que o administrador não tem; a saída está em "R5".
- R4: com o módulo Perfis pausado, a proteção também conta quem só voltará a editar perfis quando o módulo for reativado.
- Defeitos anteriores não tocados: criar perfil limpa o padrão anterior; edição de perfil sem a contagem na sessão retira permissões.

## Correções da revisão independente (R4)

| Achado | Correção |
| --- | --- |
| A1: renomeação simultânea desviava a escrita para o administrador | contas, perfis, situação e exclusão gravam pela chave numérica conferida; sob a trava, o identificador é relido e, se mudou, a recusa é `FORMULARIO_OBSOLETO`. Outros módulos não mudam |
| A2: perfil administrador renomeado antes da atualização perdia a administração | terceiros e concessão usam só a comparação de conjuntos; a operação de publicação não é exigida nem concedida sozinha |
| A2 e A3: último administrador sem proteção nesse caso, ou com o Ambiente inativo | se ninguém atende à definição completa, vale a continuidade, corrigida na conferência (N2, abaixo) |
| M1: desmarcar e remarcar era recusado | o item que ninguém tem pode ser devolvido a um perfil, menos a operação de publicação; quem pode foi corrigido na conferência (N1, abaixo) |
| M2: módulos inexistentes da semente separavam perfis iguais | só contam módulos que existem na instalação, cadastrados ou com código em `gestor/modulos`; as linhas ficam |
| M3 e B3: autoexclusão interrompida travava a conta; anonimização falha dava `ok` | a conta volta à situação anterior, nada mais é apagado, o retorno é `ok=false`, e a nova tentativa retoma o mesmo recibo |
| B2: mudar a conta para perfil que publica ampliava PAT antigo | limite por conta em `AUTH_API_PROFILES_PAT_CUTOFF` (`u<conta>:<último PAT>`), também na equipe. Nenhum PAT é revogado |
| Salvar perfil retirava permissão de módulo pausado | o que a tela não mostra fica |
| B1: painel em outro idioma | documentado em Limites |

### Conferência do revisor: N1, N2 e B4

| Achado | Correção |
| --- | --- |
| N1: na continuidade, operador com Usuários e Perfis recolhia item sem dono | só devolve quem já tem todos os itens sensíveis em uso. Em uso: perfil ativo com conta própria ativa, fora a operação de publicação, medido antes da mudança e sob a trava |
| N2: operador comum substituía o último administrador | na continuidade contam só as contas cujo conjunto sensível não está contido no de outra. Uma das calculadas antes precisa continuar administrando depois |
| Ataque em etapas: reduzir o que está em uso | inativar, excluir ou mover conta e inativar, renomear ou esvaziar perfil são recusados a quem não tem autoridade. Pausar ou renomear módulo não muda a comparação |
| B4: limite de PAT validado no texto inteiro | validação par a par |

Renomear módulo exige a tela Módulos. Antes desta correção, a contagem só de módulos cadastrados (M2) deixaria quem a tem reduzir o alcance de um administrador e trocar a senha dele. Achado neste lote, por leitura e teste de biblioteca, sem HTTP.

### Fechamento: R1 a R4

| Achado | Correção |
| --- | --- |
| R1: módulo acrescentado por `itens-sensiveis` deixava de contar sem cadastro nem pasta no Core | conta sempre. A exigência de existir na instalação vale só para a lista do Core |
| R2: quem tem Módulos ou Operações renomeava, movia, desativava ou excluía o item e ele saía da comparação | `autoridade_catalogo_mudar`: exige ter o item. Vale para renomear ou excluir módulo sensível e para renomear, mover, desativar ou excluir operação sensível ou em uso por algum perfil. Código `CATALOGO_PROTEGIDO`. Nome, ícone e pausa de módulo continuam livres |
| R3: conta comum com um item que o administrador não tem | sem correção; ver Limites |
| R4: com o módulo Perfis pausado, o último administrador se excluía | a continuidade olha só as concessões, mesmo com o módulo pausado |
| Oscilação "database is locked" nos testes | o SQLite descartável já nasce em WAL |

### Operação de publicação que ninguém tem

A tela recusa e diz que só o servidor devolve. Com cópia do banco e o identificador do perfil no lugar de `<perfil>`:

```sql
INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao)
SELECT DISTINCT p.id, 'gerenciar-publicacao-api' FROM usuarios_perfis p
WHERE p.id='<perfil>' AND p.status='A' AND p.id_usuarios_dono IS NULL
  AND NOT EXISTS (SELECT 1 FROM usuarios_perfis_modulos_operacoes o WHERE o.perfil=p.id AND o.operacao='gerenciar-publicacao-api');
```

Repetir não duplica, e perfil inativo ou de equipe não recebe (conferido em MariaDB 11.8.8, em tabelas mínimas). Isso não põe o perfil na lista `AUTH_API_ALLOWED_PROFILES`.

### Provas desta rodada

| Prova | Resultado |
| --- | --- |
| Testes novos contra a versão revisada, em cópia (SQLite) | 12 reprovam. O teste escrito para o perfil comum como último administrador já passava; protege a regra nova |
| Corrida de renomeação com dois processos e as telas reais, contra a versão revisada, em MariaDB | reprova: a conta administradora foi inativada. A troca de perfil foi provada na versão revisada só em SQLite |
| Autoridade das REQ-404 e 405 no lab, MariaDB e SQLite, código atual | 42 passam, 627 asserções |
| Telas por HTTP (SQLite) | 12 passam, 250 asserções |
| Corrida HTTP do revisor, em cópia (senha, situação e exclusão) | 0 acertos no administrador nas três |
| 11 mutações novas em cópia | 11 reprovadas |
| Unitários vizinhos | 806 testes, 2 reprovações, ambas em `Req354AdminComunicacaoRbacTest`: `admin-comunicacao.php` estava em edição por outro lote e o teste não tem a tabela `usuarios` |
| Integração vizinha | 69 testes; 4 de `AmbienteSegredosReq378` reprovaram durante edição de outro lote e a classe passou inteira na repetição (22) |

As correções foram escritas antes dos testes. A falha anterior foi provada depois, rodando os testes sobre a cópia guardada da versão revisada.

`SecurityStaticGuardTest`: a contagem de `interface.php` passou de 2 para 3. A terceira ocorrência é a volta de `interface_acao_guardada()` após a recusa, com o mesmo padrão e caminho local.

### Provas da conferência

| Prova | Resultado |
| --- | --- |
| Testes novos de N1, N2 e etapas, antes da correção (SQLite) | reprovam |
| Autoridade das REQ-404 e 405 no lab, MariaDB e SQLite | 46 passam, 651 asserções |
| Telas por HTTP (SQLite) | 12 passam, 250 asserções |
| Casos do revisor em cópia, inclusive N1, N2 e etapas | todos recusados; autoexclusão devolve `last-admin` |
| Mutações novas em cópia | 4 de 4 reprovadas |
| Unitários vizinhos | 807 testes, 0 falhas, 4 pulados. `Req354AdminComunicacaoRbacTest`, que reprovava na rodada anterior, passou |
| Integração vizinha | 98 testes, 0 falhas |

### R5: item sensível novo

Uma conta com `usuarios-perfis` e `modulos-operacoes` criava uma operação comum, concedia a si e a movia para um módulo sensível. O administrador deixava de alcançar essa conta.

- **Item novo:** a trava compara os itens sensíveis do catálogo antes e depois de cada escrita das telas de módulos e operações. Se surgir algum, só passa quem tem todos os que estão em uso, fora a operação de publicação. Código `CATALOGO_SENSIVEL`. Vale para criar, mover, renomear, restaurar e reativar, e para item que o filtro do projeto torne sensível. Criação e edição nas duas telas passam pela trava e são auditadas. Pausar e reativar módulo continuam livres.
- **Administrador:** cria operação em módulo sensível e a concede a si em seguida.
- **Saída para item que já existe:** quem tem todos os itens da lista do Core em uso, inclusive a operação de publicação quando alguém a tem, pode retirar de um perfil que não tem esse conjunto os itens sensíveis que lhe faltam. Precisa retirar todos no mesmo salvamento. Senha, conta e perfil de quem tem o mesmo conjunto continuam protegidos (N1 e R2).
- **Quando isso não basta** (falta ao administrador um item do próprio Core): pelo servidor, com cópia do banco, conceder o item ao perfil administrador. Para operação, o comando de "Operação de publicação que ninguém tem", trocando o id. Para módulo:

```sql
INSERT INTO usuarios_perfis_modulos (perfil, modulo)
SELECT DISTINCT p.id, '<modulo>' FROM usuarios_perfis p
WHERE p.id='<perfil>' AND p.status='A' AND p.id_usuarios_dono IS NULL
  AND NOT EXISTS (SELECT 1 FROM usuarios_perfis_modulos m WHERE m.perfil=p.id AND m.modulo='<modulo>');
```

- **Operação comum que só outro perfil tem:** o administrador a concede a si e depois a desativa. O texto da recusa diz isso.

| Prova da R5 | Resultado |
| --- | --- |
| Testes novos antes da correção, em biblioteca e HTTP | reprovam |
| Autoridade no lab, MariaDB e SQLite, três rodadas | 54 passam, 691 asserções em cada rodada, uma de cada vez. Com três rodadas simultâneas, dois testes de concorrência falharam por espera esgotada ou conexão encerrada (`wait_timeout` de 10 s no lab), sempre com recusa |
| Telas por HTTP (SQLite) | 16 passam, 381 asserções |
| Casos do revisor em cópia, inclusive `testIntocavel` e `testCatalogoVias` | operador comum recusado; administrador alcança a conta. Restam as duas bordas de R3 |
| Mutações novas em cópia | 12 reprovadas; uma sobreviveu na primeira rodada, e o teste foi reforçado |
| Unitários vizinhos | 825 testes, 0 falhas, 4 pulados |
| Integração vizinha | 98 testes, 0 falhas |

### Provas do fechamento

| Prova | Resultado |
| --- | --- |
| Testes de R1, R2 e R4 escritos antes da correção (SQLite) | reprovam; o de uso legítimo do administrador passa |
| Autoridade das REQ-404 e 405 no lab, MariaDB e SQLite, cinco vezes seguidas | 50 passam, 663 asserções em cada rodada |
| Telas por HTTP (SQLite) | 14 passam, 326 asserções |
| Casos do revisor em cópia: módulo renomeado, operação mexida, bordas da continuidade, etapas e pausa | recusados, exceto as duas bordas de R3 |
| Mutações novas em cópia | 9 de 9 reprovadas |
| Unitários vizinhos | 825 testes, 0 falhas, 4 pulados |
| Integração vizinha | 98 testes, 0 falhas |

### Pareceres da revisão independente

1. Primeira revisão (R4): 405 e biblioteca com ressalvas, A1 a B3. Corrigidas.
2. Conferência: N1, N2 e B4. Corrigidas.
3. Conferência final: 404 e V9 aprovadas; 405 aprovada com ressalva, R1 a R4. R1, R2 e R4 corrigidas neste fechamento, sem nova conferência; R3 fica como limite.
4. Conferência do fechamento: R1, R2 e R4 confirmadas; R5 encontrada e corrigida, ainda sem conferência.
5. Parecer final (revisor independente: Opus 5.6): R5 corrigida e conferida; nenhum achado médio ou acima. Liberada para Lab e, do ponto de vista da revisão, para produção.

Do parecer final, registrado pelo coordenador da onda:

- R3 fica como limite até a REQ-376.
- Trava medida com 40 gravações simultâneas: pior caso de 455 ms; solta em 2 ms se o processo morre.
- `INDISPONIVEL` com mais de 10 s dentro da trava.
- Falhas com três suítes juntas: a causa provável é o disco `/mnt/c`. É forte indício, não prova.
- Sugestão: carregar o Dotenv antes de pegar a trava.

## Pendências

- [x] Revisão independente (R4): achados corrigidos acima.
- [x] Conferência das correções pelo revisor: N1, N2 e B4 corrigidos.
- [x] Nova conferência de N1, N2 e B4: aprovada com as ressalvas R1 a R4, tratadas acima.
- [x] Conferência da R5: parecer final, sem achado médio ou acima.
- [ ] Decisão humana: R3, junto da REQ-376.
- [x] Derivados gerados e gravados no fechamento (BATCH-413, 22/12): 13 arquivos, conferidos contra os testados. `schema-metadata` e `ModulosData` não mudam.
- [ ] Operador: procurar, em cada instalação, a conta `admin` (`admin@admin`) sem perfil criada pela V11 e decidir o que fazer com ela.
- [ ] Decidir se as escritas do Site entram na trava, em lote próprio.
- [ ] Homologação humana.
