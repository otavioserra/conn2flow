---
id: "BATCH-455"
req: "REQ-445"
title: "Fechamento de lacunas de BL-098 e BL-107"
status: "implemented-pending-homologation"
date: "2026-12-27"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "triade"
autonomy: "autonomo_monitorado"
summary_short: "Auditoria e fechamento de lacunas da aparência no acesso público e das preferências de densidade, movimento e acessibilidade."
---

# BATCH-455: fechamento de lacunas de BL-098 e BL-107

[REQ-445](../human-requests/req-445.md). Base: `58ebb894f`. Lab: `https://dev1-conn2flow.local/` (projeto `conn2flow-dev1-local`). Par do Site: REQ-304 / BATCH-292.

## 1. Plano em blocos

| Bloco | Conteúdo | Situação na abertura |
| --- | --- | --- |
| Registro | Requisição, lote e índices | Este documento |
| BL-098 | Auditoria do acesso público (`acessar-sistema`, recuperação de senha e 2FA) e fechamento das lacunas | Concluído |
| BL-107 | Auditoria da composição de preferências com os 4 temas e fechamento das lacunas | Concluído |
| Fechamento | Derivados, regressão, revisão independente, deploy único no dev1 e recibo | Concluído; falta a homologação humana |

## 2. Cuidados

- A REQ-428 e a REQ-429 não são refeitas: só entra o que a auditoria achar aberto no código.
- Login, erro de credencial, troca de conta, saída e dispositivo compartilhado: sem identificação em cookie de visitante; captcha, OAuth, tokens e e-mails sem alteração.
- Core neutro; as três flags de aparência continuam `false` no padrão.
- Sobras alheias da árvore (`gestor/db/data/*`, `asset-version.json`, `.last-run.json` e `tests/Fixtures/req359-motor-038f7675/`) não são tocadas.
- DEC-136: nada é removido sem confirmação humana.

## 3. Alvo de validação

| Alvo | O que conferir |
| --- | --- |
| PHPUnit e MariaDB | Preferências, flags desligadas e suíte completa |
| Vitest | Aplicação antes da pintura, composição de preferências e suíte completa |
| Playwright | 4 temas, 390 e 1280 px, foco, teclado e zoom |
| Tela no dev1 | Acesso público e painel com as combinações críticas |

## 4. Critérios de aceite

Os da [REQ-445](../human-requests/req-445.md); estão marcados lá só os que têm prova.

## Evidências

### Auditoria

| Item | Já estava coberto, confirmado por execução | Aberto e fechado nesta onda |
| --- | --- | --- |
| BL-098 (REQ-428) | Seletor e atributo antes da pintura nas 16 páginas públicas do `perfil-usuario`, em pt-br e en (login, erro, recuperação, verificação do 2FA, QR obrigatório, redefinição, cadastro, convite, validação e exclusão de dados); dispositivo compartilhado, troca de conta e saída; cookie de visitante só com valor enumerado, e valor hostil vira `original`, sem eco; `<main>` idêntico byte a byte com o motor ligado e desligado em 5 telas; flag desligada deixa a página como antes | L1 a L4 |
| BL-107 (REQ-429) | Composição com os 4 temas; persistência (5 trocas de tema, segunda aba, 9 gravações em rajada, flag desligada); 35 rotas sem rolagem horizontal a 390 px com 125% e contraste, a 320 px sem preferências e a 640 px; nenhuma armadilha de teclado em 12 telas | L1 a L6 |

Linha de base antes das mudanças. BL-098: `req428-acesso` 10/10 e `Req428AparenciaAcessoTest` com 46 testes e 459 asserções. BL-107: Playwright 23/23, PHPUnit 116 com 1 pulado e Vitest 147/147.

### Entregas em BL-098

- **L1**: o foco de teclado em botões, links e abas tinha 1,77 a 2,37:1 e era invisível na aba marcada. Agora há contorno opaco de 2 px, só fora do Original.
- **L2**: as telas 403 "Sessão expirada" e "acesso recusado" seguem o tema (visitante pelo cookie, conta pela preferência). Sem tema, 12 respostas ficaram idênticas em status, cabeçalhos e corpo.
- **L3**: testes de proteção para os estados que não tinham.
- **L4**: o medidor de senha no nível "Razoável" tinha 3,20:1 no Claro; corrigido.

### Entregas em BL-107

- **L1 (alta)**: "Reduzir animações" não alcançava a casca do painel, os cartões do Dashboard nem os efeitos do jQuery, nas duas origens.
- **L2 (média)**: a lousa do Dashboard, a janela distribuída e o envio de arquivos só liam o sistema, não a preferência; um teste da lousa passava em vazio.
- **L3 (alta)**: o menu recolhido continuava no Tab (39 paradas invisíveis). Agora fica `inert`, com foco ao abrir e fechar e Esc no celular.
- **L4 (média)**: o foco ficava escondido sob a barra do topo ao voltar com Shift+Tab.
- **L5 (média)**: o contraste elevado no Original deixava listas vazias a 2,73:1.
- **L6 (baixa)**: 3 telas sobravam para o lado a 320 px com 125% (`galleries/adicionar`, `admin-ia/listar` e `admin-comunicacao`).
- A persistência ficou fixada em teste de tela. O Original sem preferências foi comparado em 80 capturas antes e depois, só com ruído.

### Neutralidade e padrões

As linhas acrescentadas no diff e os arquivos novos não citam produtos privados. As três flags continuam `false` no `.env` de exemplo. No `.env` do dev1 elas não existem e valem desligadas; o estado ligado foi provado em E2E com servidor próprio.

### Limites

- Captcha, OAuth e e-mail foram comparados sem captcha ativo, sem ir ao provedor e sem envio real.
- Um cookie de entrada copiado para outro navegador mostra a recusa com o tema da conta (só a cor).
- Banco lento atrasa a recusa quando há cookie válido.
- A falha parcial do PHPUnit em BL-107 (392 testes, 2 falhas no `Req388SentinelaCorTest`) vinha de 3 cores da folha de acesso, já retiradas; o arquivo passa 3/3. A rodada completa está abaixo.
- Sobras no backlog: [BL-198](../backlog/temas/BL-198-foco-e-contraste-do-original.md), [BL-199](../backlog/temas/BL-199-paginas-publicas-sem-tema.md), [BL-200](../backlog/temas/BL-200-movimento-reduzido-e-teclado.md) e [BL-201](../backlog/sistema/BL-201-sistema.md) a [BL-203](../backlog/sistema/BL-203-sistema.md).

### Regressão

A 1ª rodada achou 3 falhas da onda no Core, que os testes dos blocos não tinham visto. Todas foram corrigidas sem alterar os testes antigos:

- `Req399PreferenciaBancoRealTest`: contrato de `aparencia_estado`.
- `req399-amostra-temas` (6 casos): com movimento reduzido, a cor do tema anterior durava alguns quadros. Não persistia, já existia e estava encoberto.
- `req399-temas`: lista de temas escrita à mão.

2ª rodada, com o Site contra o Core final:

| Suíte | Core | Site |
| --- | --- | --- |
| PHPUnit | 4758: 4570 passam, 188 pulados, 0 falhas | 2553: 2499 passam, 53 pulados, 1 falha |
| MariaDB | 372/372 | 361/361 |
| Vitest | 2160 passam, 2 pulados | 1203/1203 |
| E2E | 185: 183 passam, 1 pulado, 1 falha | 165/165 |

- A falha do PHPUnit do Site era no `Req304IdentidadePublicaTest` (exceção de arquivo gerado). Foi corrigida e o arquivo passa 38/38; a suíte completa não foi repetida depois dessa correção, que só muda o teste.
- A falha do E2E do Core (`req399-servidor`, login) não se repetiu em 7 execuções. Causa provável, não provada: falta de memória do Windows no Argon2 ([BL-202](../backlog/sistema/BL-202-sistema.md)).
- `build.py --check` 0/0, overlay `541832ca0a9c9130`; nenhum módulo distribuído alterado.

### Deploy único no dev1 (27/12/2026)

- Backup em `/root/req445-dev1/pre-20261227-193539-deploy`, com restauração provada em 196 tabelas. `banco.sql.gz`: `da6dffafca66a62cb075c713435cfb45b4fc4a5752cf943c2c9763b07594760e`. `arquivos.tgz`: `d75c71500805da0576e5bac5c8845dd05125023e87d1f5dcd0ea165511f04921`.
- Core das 19:37:12 às 19:37:44; Site, com `css:rebuild`, das 19:37:55 às 19:38:51.
- Core com 5093 de 5093 arquivos iguais; 34 choques antes e depois; `.env` igual; 57 rotas idênticas; 0 erros PHP.
- `instalacao-sucesso` recriada em pt-br e en.

## Revisão independente

Revisor `c2f-persona-reviewer` (Opus, esforço médio).

**R1, BL-098.** 1ª passada: aprovado com ressalvas.

| Achado | Gravidade | Situação |
| --- | --- | --- |
| A1: a recusa CSRF com conta ignorava a configuração do banco | média | Corrigido |
| A2: a recusa do visitante ignorava o tema desligado no banco | média | Corrigido, com caminho único com `/signin/` |
| A3: leitura de sessão mais permissiva | baixa | Corrigido em parte: conta ativa e titular; navegador e IP cortados a pedido da 2ª passada |
| A4: 4 mutações sem teste | baixa | Corrigido, todas detectadas |

2ª passada: **aprovado**. O corte de navegador e IP veio depois, pedido por ela, e passou nos testes (E2E 16/16).

**R3, BL-107.** 1ª passada: aprovado com ressalvas.

| Achado | Gravidade | Situação |
| --- | --- | --- |
| M1: clique por código roubava o foco numa prévia em iframe de módulo externo | média | Corrigido |
| M2: Esc não fechava o menu com uma janela oculta no DOM | média | Corrigido |
| B1: indicadores de andamento paravam | baixa | Classe `c2f-andamento`; no Site, BL-196 |
| B2: Tab sai do menu aberto | baixa | Anterior à onda, em BL-200 |
| B3: mutações sem teste | baixa | Corrigido |

2ª passada: **aprovado**, sem achado novo. Uma falha rara do `req430-palco` do Site é corrida do próprio teste, reproduzida também no HEAD com o CSS atrasado em 500 ms (registrada no BL-173 do Site).

**Delta final** (`controles.css` e `aparencias.php`), revisão curta: **aprovado**, com 1 lacuna de teste baixa: o repasse de conta em `aparencia_ativa()` e `aparencia_padrao()` só é visto pelo `Req399PreferenciaBancoRealTest`, no MariaDB (BL-203).

## Recibo

Implementado e publicado no dev1; aguarda homologação humana.

- **Commits de código**: Core `abc2be4f6` (29 arquivos) e Site `9053f226d` (26 arquivos). Push: ver histórico da branch no remoto.
- **Versões**: `admin-comunicacao` 1.12 → 1.13; JS e CSS globais e do Dashboard versionados pelo hash em `asset-versions.json` e `asset_version`.
- **Sem**: merge na `main`, tag, release ou produção.
