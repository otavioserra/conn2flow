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

- Falhas que não vêm do lote: `ApiMemoriaMinima` no Windows; `DocsBuildReq178`, que sozinho não carrega duas classes (BL-167); e `SegundoFatorAdminReq377` (`testAvisoAoTitular`), que falha quando reusa uma base com a tabela `comunicacao_mensagens`.
- `AparenciaDeadlockReq437` exige usuário de banco com `PROCESS`.
- Regressão completa e E2E com o lote inteiro: seção 7.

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
- `tests/Fixtures/req359-motor-038f7675/`: sobra do `TailwindRecursosTest`; fora do commit.
- Sobras em [BL-173](../backlog/BL-173-sobras-do-fechamento-bl-171-172.md).
- Homologação humana no dev1.

## 7. Regressão final e publicação no dev1 (2026-12-25)

Core `dbcbdc4aa` e Site `b3ac0fdb6`. Só `dev1-conn2flow.local`; sem push, release, outros Labs ou produção.

| Suíte (Linux, PHP 8.5.14) | Total | Passam | Pulados | Falhas |
| --- | --- | --- | --- | --- |
| PHPUnit Core | 4498 | 4336 | 162 | 0 |
| MariaDB Core | 325 | 325 | 0 | 0 |
| PHPUnit Site | 2311 | 2286 | 25 | 0 |
| MariaDB Site | 304 | 304 | 0 | 0 |
| Vitest Core | 2108 | 2106 | 2 | 0 |
| Vitest Site | 1151 | 1151 | 0 | 0 |

- **Pulados do PHPUnit:** 187. Desses, 167 passam nas suítes de MariaDB e 20 são testes do Windows, que passaram lá.
- **Telas (E2E) no Windows, sem Lab:** Core com 500 passando, 10 pulados e 1 falha que não se repetiu em três rodadas (`req388-galeria`). Site com 153 de 153 depois de corrigir o ambiente dos testes, que não copiava uma biblioteca nova.
- **Derivados:** gerados uma única vez; `build.py --check` 0/0; nenhum arquivo ou registro perdido. 353 folhas do Site ainda tinham a base de um Tailwind antigo e passaram à atual.
- **Backup:** `/root/req437-dev1/pre-20261225-113719`, restaurado em base temporária: 195 tabelas com contagem e soma iguais, nenhum arquivo diferente.
- **dev1:** 280 migrations e 34 choques, como antes; `.env` igual ao backup; nada perdido em conteúdo, módulos, perfis e contas. As sessões foram encerradas, como em toda atualização.
- **Provas no dev1:** 64 rotas com o mesmo status, e a busca em inglês agora tem conteúdo; os três E2E do Lab passam; tipografia igual em 28 páginas e duas larguras; nenhum marcador recusado e nenhum `Undefined` no log; outros quatro sites intactos.
- **Não provado:** geração por IA (dev1 sem provedor), envio real de e-mail, tela de um envio de formulário, temas ligados e gravação de variações, tema e variáveis.
- **Defeito antigo encontrado:** avisos em `publisher-pages.php:1352`, no [BL-173](../backlog/BL-173-sobras-do-fechamento-bl-171-172.md).
