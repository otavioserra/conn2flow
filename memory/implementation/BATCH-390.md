---
id: "BATCH-390"
req: "REQ-380"
title: "Contas e perfis: filtros, fim de sessões e tokens e prévia das permissões"
status: "implemented-pending-homologation"
date: "2026-12-23"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-390 — REQ-380: contas e perfis

Executor C da Onda 4 (BATCH-431). Modelo: Opus 5.6. Sem commit, deploy ou Lab. Aprovado com ressalvas na revisão independente (R4); as três foram corrigidas (seção no fim). Homologação humana pendente.

## Antes e depois

| Item | Antes | Depois |
| --- | --- | --- |
| Lista de contas | só busca | filtros por origem, perfil, e-mail confirmado, situação/atividade e acesso administrativo; condição, contagem e página no servidor |
| Nomes na lista | uma ou mais consultas por linha (perfil e usuário pai) | três consultas para a página toda |
| Acesso administrativo | não aparecia | o do avaliador (`autoridade_administradores()` e a nova `autoridade_contas_privilegiadas()`), com o estado de agora |
| Suspender | apagava só as sessões; **tokens OAuth e chaves de API voltavam a valer ao reativar** | encerra sessões, tokens OAuth e chaves de API na mesma transação; reativar não devolve nada, nem o que uma suspensão antiga deixou gravado |
| Texto da ação | "ativar/desativar" | a dica e a página separam a suspensão (reversível) do fim de sessões e tokens (definitivo) |
| Conta com `-` no usuário | a validação do navegador impedia salvar qualquer campo | o valor atual exato é aceito na edição; valor novo e conta nova seguem a regra de antes |
| Salvar perfil | sem prévia; uma aba antiga sobrescrevia a mudança de outra | prévia com módulos, operações e contas atingidas; estado obsoleto é recusado no servidor, sob a trava |

## Como funciona

- **Origem**, na ordem em que vale: membro de equipe; criada no painel (linha de histórico `account-origin-panel`, gravada na criação a partir deste lote); cadastro no site (e-mail confirmado, sessão `signup` ou confirmação pendente); senão, "origem desconhecida".
- **Filtro** só aceita valores da lista; o resto é ignorado. Sem leitura da autoridade, a listagem responde 503. O filtro vai numa cópia da configuração da sessão, só daquela requisição: duas abas não se misturam.
- **Prévia**: `ajaxOpcao=previa` chama a mesma função que salva, com `autoridade_executar(..., simular: true)`. Passa por todas as guardas das REQs 405 e 410, inclusive último administrador e perfil padrão, e termina em `ROLLBACK`. Não grava auditoria, aviso nem opções extras.
- **Versão do perfil** (`perfil_versao`): resumo das linhas do perfil em todos os idiomas e das permissões. O perfil padrão fica fora, porque tem versão própria. O campo vem do PHP e vale para página personalizada; sem ele, o salvamento é recusado.
- A contagem inclui membros de equipe dos titulares que usam o perfil, porque a permissão deles é limitada pela do titular.

## Arquivos

- `gestor/bibliotecas/autoridade-administrativa.php`
- `gestor/modulos/usuarios/`: `usuarios.php`, `usuarios.json` (1.0.5), páginas `usuarios` (1.3) e `usuarios-editar` (pt-br 1.8, en 1.9)
- `gestor/modulos/usuarios-perfis/`: `usuarios-perfis.php`, `usuarios-perfis.js`, `usuarios-perfis.json` (1.0.9)
- Testes novos: `ContasPerfisReq380IntegracaoTest.php`, `ContasPerfisReq380BancoTest.php`, `Fixtures/ContasPerfisReq380Processo.php`, `usuarios-perfis-previa-req380.test.js`, `usuarios-identificador-req380.test.js`
- Testes ajustados: `PerfilPadraoReq410IntegracaoTest.php` (a aba é reaberta depois de um salvamento que a envelhece; a troca do padrão continua sem envelhecê-la), `UsuariosPerfisHooksReq316Test.php` (o dublê envia a versão) e `Fixtures/AutoridadeBancoIsolado.php` (colunas e tabela de tokens)

## Provas

| Execução | Resultado |
| --- | --- |
| Windows, bloco e vizinhos (telas por HTTP em SQLite, perfis, recursos, dicas, segurança estática) | 344 testes, 5.928 asserções; 2 pulados, os do MariaDB |
| Windows, autoridade, catálogo, plugins e publicação (REQs 404, 405, 410 e 413) | 97 testes, 752 asserções; 43 pulados por falta de banco MariaDB |
| MariaDB isolado: filtros e concorrência deste lote e as REQs 404, 405, 410 e 413 | 83 testes, 1.130 asserções, nenhum pulado; banco e usuário removidos |
| Vitest: perfis, prévia, listagem e interface | 103 testes |

`PluginInstaladorReq413` e `AmbientePublicacaoReq404` não rodaram no MariaDB. A suíte completa fica para o fechamento.

Contra a fotografia anterior, em cópia temporária já apagada: suspender e reativar deixava 2 tokens OAuth e 1 chave de API valendo; a conta com `-` era recusada; o formulário obsoleto do perfil sobrescrevia a mudança. No código novo os três casos passam.

Dois salvamentos simultâneos do mesmo perfil, em processos separados, nos dois bancos: um grava, o outro recebe a recusa.

Os números acima são da entrega à revisão; os da correção estão na última seção.

## Limites

- Cadastro não confirmado perde a evidência de origem quando a sessão e o pedido de confirmação expiram; convite e login social não deixam marca durável. O `perfil-usuario` poderia gravar uma linha de histórico na criação, como o painel faz.
- As opções extras que um projeto acrescenta ao perfil por hook não aparecem na prévia.
- A busca da listagem não funciona no SQLite (demo): a interface usa `UCASE`, que o adaptador não tem. Já era assim; no MariaDB a busca com filtro foi provada.
- O formato do campo usuário é validado só no navegador, como antes.
- Sem conferência visual em navegador: a página depende dos derivados, que são gerados no fechamento.

## Pendências

- Gerar os derivados no fechamento: `usuarios-perfis.min.js`, CSS pré-compilado das páginas `usuarios` e `usuarios-editar`, `*Data.json` (páginas, variáveis, módulos), `schema-metadata.json` e versões de assets.
- Conferir no dev1: filtros em 1280 e 390 px, dica do botão de situação e diálogo da prévia.
- Decidir a marca durável de origem para cadastro não confirmado, convite e login social (arquivo `perfil-usuario`, de outro dono).
- `usuario.php` (`usuario_equipe_membro_status`): suspender um membro pela tela Equipe não encerra sessões, tokens OAuth nem chaves de API; ao reativar, o que não expirou volta a valer.
- Site, `contas-site.php`: reativa conta sem limpar tokens. Importa para suspensão anterior a este lote e para login em curso durante a suspensão.
- `usuario-exclusao.php`: a exclusão de dados não apaga `oauth2_tokens`; a conta fica excluída.

## Revisão independente (R4) e correções

Parecer: aprovado com ressalvas, sem achado crítico, alto ou médio. Os três achados baixos foram corrigidos:

| Achado | Correção | Prova |
| --- | --- | --- |
| Versão do perfil calculada depois dos dados da tela | `perfil_versao` é calculada antes de ler nome e permissões; o campo só é anexado no fim | Um hook muda o perfil durante a montagem da página: o envio é recusado. Com a ordem antiga, o mesmo teste sobrescreve a mudança |
| Validação lenta com identificador longo fora do formato | valor atual, escapado, antes da regra: `^(?:literal|regra)$` | 60 letras, hífen e sufixo: aceito em menos de 100 ms |
| Falha ao ler o esquema deixava as chaves de API ativas | lista de tabelas vazia desfaz a suspensão; tabela ausente em instalação antiga continua permitida | SQLite e MariaDB: conta, sessão, OAuth e chave intactos na falha. Sem a correção, o teste falha (SQLite) |

A regra continua lenta para um valor novo, longo e fora do formato digitado pelo operador, como antes.

Rodada das correções: Windows, 165 testes e 2.796 asserções, 36 pulados (os do MariaDB); MariaDB isolado, 93 testes e 1.042 asserções, nenhum pulado; Vitest de perfis e identificador, 9 testes. Cobre este lote e as REQs 404, 405 e 410.

## Fechamento (23/12/2026)

- **Parecer final:** R4 aprovou, com os três achados baixos corrigidos e reconferidos.
- **Publicação:** só em `dev1-conn2flow.local`, em 23/12/2026 (Core 09:10, Site 09:11), sem reversão. Os derivados citados acima como pendentes foram gerados no fechamento.
- Regressão, provas e volta em `conn2flow/memory/implementation/BATCH-431.md`. Homologação humana pendente; sem commit.
