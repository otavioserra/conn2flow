---
id: "BATCH-389"
req: "REQ-379"
title: "Central de segurança do titular"
status: "implemented-pending-homologation"
date: "2026-12-23"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-389 — REQ-379: central de segurança do titular

Executor B da Onda 4 (BATCH-431). Modelo: Opus 5.6. Delta sobre o resumo da REQ-414. Sem commit, deploy ou Lab. Revisão independente concluída com ressalvas, já corrigidas (seção no fim); homologação humana pendente.

## Antes e depois

| Tema | Antes | Depois |
|---|---|---|
| Criar chave de API, ativar 2FA, remover vínculo social | bastava a sessão aberta | exigem senha confirmada há pouco, conferida no servidor (403 com `code`) |
| Desativar 2FA | senha fora do contador de tentativas | senha sempre pedida e contada; três erros encerram a sessão |
| Último meio de entrada | podia ser removido | 409 `ULTIMO_MEIO`; leitura e remoção na mesma trava, inclusive com dois pedidos simultâneos |
| Revogar chave | respondia sucesso mesmo para chave de outra pessoa | só confirma depois de reler a chave revogada da própria conta |
| Lista de chaves | sem validade, com escopos gravados | validade, escopos que valem hoje e aviso para chave antiga ou ampla |
| Emissão | sem prévia da validade | validade visível, sugestão de começar só com Leitura; segredo só na criação e com `no-store` |
| Encerrar outras sessões | sem explicação | texto diz o que cai e que a sessão atual continua |

A tela pede a senha num diálogo e repete o mesmo pedido. A guarda fica nos endpoints AJAX, portanto vale também fora da tela. "Meio válido" é o que a conta tem **e** a instalação aceita; várias contas do mesmo provedor contam como um meio, porque saem juntas.

## Arquivos

- `gestor/bibliotecas/usuario.php`; `gestor/modulos/perfil-usuario/perfil-usuario.{php,js,json}`.
- `resources/{pt-br,en}`: página `perfil-usuario` e componentes `-seguranca`, `-sessoes` e `-api-tokens`.
- `ai-workspace/{pt-br,en}/docs/reference/modules/perfil-usuario.md`.
- Testes novos: `CentralSegurancaPerfilReq379IntegracaoTest.php`, `MeioEntradaReq379Processo.php`, `perfil-usuario.reautenticacao-req379.test.js`.
- Testes ajustados ao novo contrato: `LoginCodigoEmailSegundoFatorReq411Test.php` e `AmbientePublicacaoReq404IntegracaoTest.php` (enviam a senha); `ResumoSegurancaPerfilReq414Test.php` (extrai também a função nova).

## Testes

- Integração REQ-379, REQ-411, REQ-404 e REQ-414: 51 testes, 623 asserções, sem falhas, 1 pulado (caso MariaDB).
- Unidade PHP dos vizinhos: 862 testes, 19.388 asserções, sem falhas.
- Vitest: 75 de `perfil-usuario*`; antes da última edição, que não tocou JS nem recurso visível, 238 com `req352*` e `req364*`.
- MariaDB no `Conn2Flow-Lab`, banco descartável: disputa entre duas remoções aprovada (2 testes, SQLite e MariaDB, nenhum pulado). Na rodada do Windows o caso MariaDB é pulado.
- Prova negativa, em cópia separada com o código anterior: 9 dos 10 casos falham e o décimo (MariaDB) é pulado. Seis falham porque o servidor aceitava a ação sem senha ou removia o último meio; o da disputa falha porque a função não existia.
- Navegador, instalação descartável, tema padrão: chaves e diálogo em 393 px (pt-br), chaves em 1280 px (en), segurança em 393 px (en). Sem rolagem lateral da página; foco vai para a senha, Enter confirma, senha errada mantém o diálogo e, ao final, o foco vai para Copiar. O JS foi servido da fonte, pois o `.min.js` ainda é o antigo. A aba Sessões não foi vista no navegador.
- Suíte completa: não executada (fechamento).

## Limites

- A confirmação aceita só senha. Conta criada apenas por provedor social usa `forgot-password/` para criar uma, o que depende de envio de e-mail; sem ele, um administrador define a senha.
- Vincular conta social não pede senha: não estava no pedido.
- O login social volta a vincular pelo mesmo e-mail; desvincular não impede entrar de novo pelo provedor.
- A lista de chaves já rolava na horizontal; com a validade, o botão Revogar fica fora da vista inicial também em 1280 px.
- `api-token-gerar` sem `expiracao` ainda cria chave sem validade; a tela sempre envia.
- Página ou componente personalizado não recebe as partes novas; sem o diálogo, a tela leva para `restrict-area/`.

## Pendências

- Homologação humana.
- Derivados no fechamento: `perfil-usuario.min.js`, CSS pré-compilado da página e dos três componentes (pt-br e en), `PaginasData`, `ComponentesData`, `VariaveisData`, `ModulosData`, checksums, versões de asset, `minify-manifest`, allowlist da Demo e índices de memória. Sem o `.min.js` novo, as ações protegidas são recusadas sem abrir o diálogo.

## Revisão independente e correções

Parecer R2: aprovado com ressalvas (`C:/Users/otavi/c2f-onda4/R2/parecer-379.md`). Os números acima são da primeira entrega.

| Achado | Correção |
|---|---|
| D1 | A chave legada mostra os escopos gravados, que são os aplicados nos módulos padrão, e o aviso lista o que ela ainda pode usar em outras rotas da API. A etiqueta "Sem restrição (legado)" virou "Chave antiga" (pt-br e en) |
| D2 | Invalidar ou vencer a confirmação apaga todas as linhas daquele nome na sessão |
| A1 | Perfil fora de `AUTH_API_ALLOWED_PROFILES` com chave ativa vê a lista e revoga; a emissão some da tela e o servidor continua recusando |
| A2 | `restrict-area/` usa `usuario_reautenticar()`. Redirecionamento, mensagens e contador iguais; senha vazia deixa de contar como erro, e conta sem senha recebe o caminho para criar uma. A confirmação anterior é descartada antes da conferência |
| A4 | `usuario_api_token_gerar()` falha, sem mostrar chave, quando a gravação falha |

Arquivos a mais: `ai-workspace/{pt-br,en}/docs/guides/replace-oauth-with-pat.md` (nome da etiqueta) e `ResumoSegurancaPerfilReq414IntegracaoTest.php`.

Testes da correção:

- Bloco REQ-379: 14 testes, 141 asserções, 1 pulado (MariaDB no Windows; não repetido no Lab, pois a disputa não mudou).
- Integração dos vizinhos (REQ-375, 385, 404, 406, 411, 412 e 414): 108 testes; 107 passaram na primeira rodada. A falha era uma asserção da REQ-414 que fixava a conta com chave ativa e sem link para a lista, o defeito do A1; foi trocada pelo novo contrato e a classe foi repetida: 8 testes, 81 asserções, sem falhas.
- Unidade PHP dos vizinhos: 1.034 testes, 21.204 asserções, 1 pulado. Vitest: 238.
- Os quatro casos novos falham contra o código anterior ao lote. No D2 essa falha só mostra que não havia guarda; a duplicação na versão revisada foi demonstrada pela sonda do parecer.
- A disputa em `restrict-area/` foi provada pelo contador já no limite, em que a senha certa é recusada, e não por pedidos paralelos reais.
- Navegador não repetido.

## Decisões humanas pendentes

1. E1: vincular conta social deve pedir senha?
2. A3: limitar as tentativas do código ao desativar o 2FA, para quem já tem sessão e senha?
3. Recusar chave de API sem `expiracao`? Muda o contrato do endpoint.

## Fechamento (23/12/2026)

- **Parecer final:** R2 aprovou depois das correções das ressalvas.
- **Publicação:** só em `dev1-conn2flow.local`, em 23/12/2026 (Core 09:10, Site 09:11), sem reversão. Os derivados citados acima como pendentes foram gerados no fechamento.
- Regressão, provas e volta em `conn2flow/memory/implementation/BATCH-431.md`. Homologação humana pendente; sem commit.
