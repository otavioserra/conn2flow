---
id: "BATCH-391"
req: "REQ-381"
title: "Navegação, prévia de impacto e idioma do registro em Módulos, Grupos e Operações"
status: "implemented-pending-homologation"
date: "2026-12-23"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-391 — REQ-381: catálogo com vínculos e prévia

Executor D da Onda 4 (REQ-421 / BATCH-431). Sem commit, deploy ou publicação. Revisão independente (R1) aprovada na segunda rodada; homologação humana pendente.

## Antes e depois

| Situação | Antes | Depois |
| --- | --- | --- |
| Editar o nome de módulo ou operação | gravava nos dois idiomas (o `UPDATE` não filtrava `language`) | grava só no idioma do registro |
| Editar módulo ou operação com `record_lang` | a tela mostrava o primeiro idioma que o banco devolvesse | mostra o idioma pedido |
| Grupo: comparação antes de gravar | lia qualquer idioma (a escrita já era só do idioma) | lê o idioma do registro |
| Trocar o identificador (caixa "manter" desmarcada) | módulo e operação: todos os idiomas; grupo: só um, partindo o identificador | os três: todos os idiomas, com prévia |
| Organização (grupo, ícones, menu, plugin, host, módulo e chave da operação) | todos os idiomas | igual |
| Mover, renomear ou desativar com vínculos | gravava direto | o servidor devolve a prévia (menu, autorização e conflitos) e só grava com o token dela |
| Tela de edição | sem navegação | grupo, módulo, operações e perfis, com link só para o que o operador abre |
| Permissões efetivas | não havia | `modulos/?consulta=permissoes`, por perfil ou usuário, com a origem |
| `Undefined array key "host"` | em envio sem a caixa | corrigido em módulos e grupos |

A guarda das REQ-405 e REQ-413 não mudou. Quando ela recusaria, não há prévia: a recusa é a dela. A prévia não é guarda de autoridade: quem tem a tela confirma. Nada é reparado nem apagado (DEC-136). A operação é identificada por `id`; a chave `operacao` repetida entre módulos não entra em consulta nem contagem.

No quadro novo, quem não abre Perfis de Usuários (ou a tela de destino) não vê nomes nem números dela; na prévia, só que há vínculo. O nome do módulo continua visível na tela da operação, porque já está no seletor dela; o do grupo, só para quem abre Grupos. A consulta de permissões exige Perfis de Usuários; por usuário, também Usuários.

## Correções do parecer R1 (reprovação)

| Achado | Correção |
| --- | --- |
| ALTO: a prévia apagava linhas `status='D'` | `sem_status` nas quatro chamadas de `banco_identificador` das telas de edição: o excluído ocupa o identificador ou a chave, o renomeado recebe sufixo, nada é apagado |
| Consulta dizia "sem efeito" para operação desativada ou não cadastrada | com o módulo, "vale pelo acesso ao módulo na verificação comum; recusada na estrita", por perfil e por usuário |
| Nome do grupo para quem não abre Grupos | parte do grupo, na operação, só com acesso a Grupos |
| `status=i` pulava a prévia | só `A` ativa e só `I` desativa; outro valor não grava, nas três telas |
| Prévia de desativação contava só o idioma do painel | conta os idiomas que a gravação alcança; item sem linha no painel abre com `record_lang` |

Ficou fora, por decisão do coordenador: o aviso da REQ-413 em `autoridade-administrativa.php` lista nomes de perfis a quem não abre Perfis de Usuários. Os geradores de identificador de inclusão e clonagem continuam como antes.

## Arquivos

- `gestor/modulos/modulos/`: `catalogo-vinculos.php` (novo), `modulos.php`, `modulos.json` (1.2.4; textos `vinculos-*`, `previa-*`, `permissoes-*` em pt-br e en).
- `gestor/modulos/modulos-operacoes/`: `.php` e `.json` (1.0.3). `gestor/modulos/modulos-grupos/`: `.php` e `.json` (1.0.2).
- Testes: `CatalogoVinculosReq381IntegracaoTest.php` (novo). `CatalogoAutoridadeReq413IntegracaoTest` e `ContasPerfisReq405IntegracaoTest`: só os auxiliares de envio passaram a confirmar a prévia.

## Testes (Windows, PHP 8.5.8, SQLite por HTTP)

| Prova | Resultado |
| --- | --- |
| REQ-381 no código atual | 11 passam, 145 asserções |
| Linha excluída, sem o `sem_status` | reprova na primeira prévia |
| Os 6 primeiros contra os três controladores anteriores ao lote | 6 de 6 reprovam; idioma reprova em módulos e operações; grupos passa no idioma e reprova só pelo aviso de `host` |
| REQ-413 (integração) | 8 passam, 114 asserções |
| REQ-405 (integração) | 16 passam, 385 asserções |
| Unitários vizinhos (painel Tailwind, CSRF/ícones, listagem, distribuído) | 95 passam, 6 deprecações do PHPUnit |
| Idioma do registro (REQ-348) | 6 passam |
| SQL novo em MariaDB 11.8.8, banco descartável (`D/maria.php`) | perfis, prévias, permissões por perfil e gravação por idioma conferidos |

O MariaDB foi repetido depois das correções, incluindo a contagem em todos os idiomas, a leitura das operações e o gerador com `sem_status` (as linhas `D` ficaram).

## Limites e pendências

- Não executado: Lab, navegador em 1280/393 px, leitor de tela, suíte completa.
- O quadro usa classes `c2fc-*`; listas e links herdam o estilo da página. Conferir no dev1.
- A prévia não cobre exclusão (tem o modal próprio), clonagem nem a mudança só de `plugin`/`host`.
- Desativar pelo botão da tela de edição vale para os dois idiomas; pela listagem com `listLanguage`, para um. É anterior a este lote.
- No grupo, a gravação do nome e a do identificador nos outros idiomas são dois comandos sem transação, como o restante dessa tela.
- Derivados a gerar no fechamento: `VariaveisData.json` (textos novos) por `resources:sync`; `ModulosData.json`/`schema-metadata.json` se mudarem; conferir se o allowlist do Demo precisa listar `catalogo-vinculos.php`.

## Fechamento (23/12/2026)

- **Parecer final:** R1 reprovou na primeira rodada e aprovou na segunda.
- **Publicação:** só em `dev1-conn2flow.local`, em 23/12/2026 (Core 09:10, Site 09:11), sem reversão. Os derivados citados acima como pendentes foram gerados no fechamento.
- Regressão, provas e volta em `conn2flow/memory/implementation/BATCH-431.md`. Homologação humana pendente; sem commit.
