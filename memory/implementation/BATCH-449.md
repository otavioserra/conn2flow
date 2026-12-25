---
id: "BATCH-449"
req: "REQ-439"
title: "Origem dos marcadores, função única de texto e fechamento do BL-171/172"
status: "implemented-pending-homologation"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Marcador lê só texto de apresentação; dado de registro sai como texto por gestor_texto_html(); travas de destino remoto, versão de assets, gravação do tema pela API, layout em inglês e E2E."
---

# BATCH-449: origem dos marcadores e função única de texto

## 1. Mudanças

- **`gestor/bibliotecas/gestor.php`**: `gestor_variaveis_globais()` decide pela origem da variável. Novas: `gestor_texto_html()`, `gestor_texto_sem_marcador()`, `gestor_json_script()` e `gestor_data_hora_banco()`. As cópias por módulo saíram.
- **`gestor/bibliotecas/interface.php`**: campos de seleção em todas as formas, lista clássica e avisos.
- **Tela de variáveis (`configuracao.php` e `configuracao.js` 1.3.1)**: nome, descrição e grupo saem como texto; Editar, Cancelar e trocar o tipo mantêm o valor exato, nas telas clássica e Tailwind.
- **Módulos administrativos, `forms` e `perfil-usuario`**: usam a função única; fuso só na exibição; três avisos do log tratados.
- **CLI**: travas de destino remoto em `auth:cookie`, `update:core`, `update:rollback`, `update:resolve` e `css:rebuild`; `.vscode/tasks-en.json` chama o `c2f`.
- **Outros**: `asset_version` sem efeito do fim de linha, `autoridade-administrativa.php` (`COMMIT` recusado), layout em inglês de `forms` e `forms-search`, comentário da migration `20261223210000` e três E2E do Lab.

## 2. Critério do marcador

| Origem da variável | Marcador |
| --- | --- |
| Global, `interface`, módulo da página ou módulo usado por página, layout, componente ou widget | Lê |
| Outro módulo | Só tipo texto, vindo de projeto, plugin ou painel, ou de módulo com página pública ou widget |
| Módulo de configuração ou valor com forma de credencial | Não lê |

Recusado equivale a inexistente, com registro no log sem o valor. `gestor_variaveis()` no servidor não muda.

## 3. Inventário

- Core, Site e módulos distribuídos: 14.588 usos distintos com o mesmo valor e nenhuma recusa (teste automático).
- Forma de credencial, depois da correção: nenhuma recusa nova e nenhuma variável recusada em uso, nas 28.858 variáveis distribuídas e nas 23.377 do dev1 (892 colunas de texto varridas, só leitura).
- dev1, só leitura: 15.778 usos distintos. As 4 diferenças surgiram só em combinações montadas pelo levantamento, que nenhuma página usa.
- 266 chamadas às funções de texto conferidas: nenhuma recebe modelo ou recurso.

## 4. Testes

| Teste | Resultado |
| --- | --- |
| `Req439TextoDeDadoTest` | 52 de 52, 539 asserções |
| `TextoPaginaReq439Test` | 7 de 7, 190 asserções |
| `ConfiguracaoVariaveisReq439Test` | 10 de 10, 1.240 asserções |
| `configuracao.variaveis.test.js` (Vitest, no arquivo de autoria e no minificado) | 88 de 88 |
| `VariaveisOrigemReq439IntegracaoTest` (SQLite e MariaDB 11.8) | 8 de 8, 988 asserções |
| `VariaveisEscapeReq438IntegracaoTest` | 15 de 15, 348 asserções |
| Os testes novos da REQ-439 no código anterior | Falham, como esperado |
| `TravaRemotaBl171Test` e `AutoridadeCommitFalhoBl172IntegracaoTest` (MariaDB real) | 20 e 7 testes, aprovados na revisão |
| `LayoutPaginaSimplesInglesBl172Test` | 3 de 3, 12 asserções |

- Falhas iguais no código anterior: `ApiMemoriaMinima` e `DocsBuildReq178` no Windows, e `SegundoFatorAdminReq377` (`testAvisoAoTitular`) no Lab.
- `AparenciaDeadlockReq437` exige usuário de banco com `PROCESS`. `DemoWasmBundleTest` falha até a allowlist ser regenerada.
- Regressão completa no Linux e E2E ainda não rodadas com o lote inteiro.

## 5. Revisão independente

- [x] Travas de destino remoto: aprovadas na segunda passada (`TravaRemotaBl171Test`, 20 testes; `AutoridadeCommitFalhoBl172IntegracaoTest`, 7, com MariaDB real).
- [x] REQ-439: aprovada na segunda passada, em 2026-12-25 (quatro casos MariaDB OK; ida e volta 71 de 71). Correções da primeira passada:
  - data depois de 2038 no SQLite do Windows: `gestor_data_hora_banco()` usa o relógio do PHP quando o banco é SQLite;
  - nome, caminho, id e outros dados que ainda iam crus para atributo passam por `gestor_texto_html()`. Guarda estática nova, com as exceções justificadas no teste;
  - forma de credencial: não recusa mais caminho, arquivo nem frase com `{campo}`; reconhece chave privada e prefixos conhecidos pelo valor e mais ids. Descrita como complementar, sem garantia;
  - documentação: linha do log e saída para a variável antiga do cliente;
  - `interface_trocar_valor_outra_tabela()`: a chave do cache inclui a cápsula, e o valor guardado é o final, também com `tabela2`;
  - achado ao corrigir: na prévia de `modulos`, `modulos-grupos` e `modulos-operacoes` o nome era escapado duas vezes.

  Ajustes pedidos na segunda passada, feitos em seguida e cobertos por teste, sem nova revisão:
  - tela de variáveis: nome, descrição e grupo como texto, preenchidos depois da última passagem no DOM, e campos de texto lidos e gravados pelo valor no JavaScript;
  - forma de credencial: e-mail e telefone não são recusados; `sk-`, `SG.` e `EAA` só contam com maiúscula, minúscula e número.

## 6. Pendências

- Bloco retirado da validação em `perfil_usuario_area_restrita()` (`perfil-usuario.php`, cerca de 176 linhas): retirada confirmada na revisão. Ele era inerte, não inalcançável: executava sem efeito. Entrou em 2025-08-08, no commit `7a2e962a7`.
- Derivados na etapa única: `demo-wasm.allowlist`, `asset-versions.json`, `*Data.json` e CSS. O `configuracao.min.js` já foi gerado.
- `tests/Fixtures/req359-motor-038f7675/`: origem não confirmada; fora do commit deste lote.
- Sobras em [BL-173](../backlog/BL-173-sobras-do-fechamento-bl-171-172.md).
- Publicação no dev1 e homologação humana.
