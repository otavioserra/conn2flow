---
id: "BATCH-448"
req: "REQ-438"
title: "Escape das variáveis no SQL e aviso visível no segundo fator"
status: "implemented-pending-homologation"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Leitura e gravação de variáveis escapam os valores no SQL; dado de visitante e de usuário sai como texto; /signin-2fa/ mostra o motivo da recusa nos fluxos comum e de administrador."
---

# BATCH-448: escape das variáveis e aviso do segundo fator

## 1. Mudanças

- **`gestor/bibliotecas/gestor.php`**: `gestor_variaveis()`, `gestor_variaveis_globais()` e `gestor_variaveis_alterar()` passam id, módulo, idioma e valor por `banco_escape_field()`. Essa é a defesa principal.
- **`gestor_variavel_id_valido()`** (nova, complementar): recusa antes do banco só o que nenhum id conhecido usa: aspas, barra invertida, caractere de controle, UTF-8 inválido, vazio ou mais de 255 caracteres. O painel não limita o formato do id, por isso a regra não é mais estreita. Os 8.883 ids distintos conferidos continuam resolvendo (maior: 47 caracteres).
- **`gestor/modulos/perfil-usuario/perfil-usuario.php`**: a tela `/signin-2fa/` não carregava o modal de alerta da interface, e o motivo da recusa se perdia. Agora ela o inclui. Os textos já existiam nos recursos, em pt-br e en. As regras de tentativa, repetição e expiração não mudaram.
- **Dado exibido como texto**: depois do escape de HTML, todo `[` do dado vira `&#91;`. Trocar só o marcador pronto não bastava, porque os campos de uma tela são preenchidos um depois do outro. O navegador decodifica, e o dado gravado não muda. Vale em:
  - `gestor/modulos/pages-index/pages-index.widget.php`: termo da busca pública, agora a última variável do índice a ser resolvida;
  - `gestor/gestor.php`: nome, slug e perfil do usuário, id do registro e nome do registro no `<title>`, que antes saía sem escape de HTML;
  - `gestor/bibliotecas/admin-topbar.php` e `gestor/bibliotecas/interface.php`: topbar e histórico, inclusive o texto livre da alteração (navegador de quem pediu a troca de senha) já gravado;
  - `perfil-usuario`: dados da conta, nome do perfil (antes sem escape), chave de API, sessões, conta social, código QR e o nome nos e-mails de cadastro e de senha (antes sem escape);
  - `equipe`: nome e e-mail do membro e nome do perfil, trocados por último na linha;
  - `forms-submissions`: rótulo do campo (antes sem escape), nome e valores; `usuarios`, `usuarios-perfis` e a consulta de permissões em `modulos`;
  - `dashboard`: título e id da página na barra do site, que vêm do pedido; `gestor/bibliotecas/2fa.php`: nome no e-mail de aviso.
- Um `#campo#` digitado só puxa dado que quem abre a tela já vê nela. Por isso o `#` não é trocado.
- Cada módulo mantém a sua cópia da troca: há testes que usam as funções soltas, sem a biblioteca carregada. Juntá-las fica para a requisição da defesa central.
- Referência da biblioteca (pt-br e en) e os dois changelogs atualizados.

## 2. Validação

| Teste | Resultado |
| --- | --- |
| `VariaveisEscapeReq438IntegracaoTest` (SQLite, MariaDB 11.4 e MariaDB com `NO_BACKSLASH_ESCAPES`) | 15 de 15, 357 asserções |
| O mesmo teste no código anterior | 12 falhas de 15 |
| `req438-aviso-segundo-fator.spec.js` (Chromium headless, 1280 e 393 px, pt-br e en) | 11 de 11 |
| O mesmo teste no código anterior | 11 falhas de 11 |
| `req438-marcador-em-dado.spec.js` (busca pública, painel, conta comum com ida e volta do nome, chave de API, equipe, envio e histórico) | 7 de 7 |
| O mesmo teste antes da troca de todo `[` | 3 falhas, nos três casos novos; os quatro anteriores já passavam (e falhavam no código original) |
| `Req438MarcadorEmDadoTest` (com as três formas de montagem) | 13 de 13; antes da troca de todo `[`, 11 falhas |
| E2E `req438`, `req428`, `req320`, `req423`, `req416` e `req400` | 65 casos: 64 na rodada conjunta; o outro falhou por estado deixado por um caso do próprio arquivo, foi ajustado e o arquivo passou inteiro (7 de 7) |
| Chaves de acesso, segundo fator, variáveis, equipe e perfis, com MariaDB 11.4 | 183 de 183, 3.108 asserções |
| PHPUnit completo (unitária e integração, sem MariaDB) | 4.292 testes, 151 pulados, 1 falha esperada: `DemoWasmBundleTest`, porque `demo-wasm.allowlist` guarda a soma dos arquivos alterados e é um derivado |
| Integração de perfil, segundo fator, variáveis e editor | 423 de 423, 15.188 asserções, com MariaDB 11.4 (antes da mudança dos marcadores, não repetido) |
| Vitest de perfil, CSRF e editor | 322 de 322 |

Sem `C2F_TEST_MARIADB`, os 10 casos de MariaDB do teste novo aparecem como pulados.

Nesta máquina, `OPENSSL_CONF` aponta para um arquivo que não existe. Com ela, a suíte unitária tem 1 erro em `CoreHelpersTest`, igual no código anterior; sem ela, passa inteira.

## 3. Pendências

- Revisão independente: reprovado na primeira passada (marcador montado em duas trocas; chave de API e equipe sem proteção), corrigido e aprovado na segunda, com 130 rotas e 111 tokens testados.
- Requisição própria, a abrir pelo Arquiteto: defesa central e o mesmo ajuste no Site. **Atendida em 2026-12-25:** [REQ-439](../human-requests/req-439.md) / [BATCH-449](BATCH-449.md), que também juntou as cópias da função; revisão pendente.
- Para a defesa central, saídas com texto escrito só por administrador ou editor: opções de `select` vindas de tabela em `interface.php` (sem escape de HTML), `admin-categorias`, `admin-ia`, `admin-plugins`, `admin-comunicacao`, `cookie-consent`, `forms`, `forms-search`, `dashboard-pages`, lousas e nomes de módulo em `dashboard`, nomes de módulo e operação em `usuarios-perfis` e `equipe`. Também o e-mail de resposta e o de aviso de formulário, que só resolvem textos do próprio módulo. **Atendida em 2026-12-25 pelo BATCH-449.**
- Defeito anterior, não corrigido aqui: o layout `pagina-simples-tailwindcss` não tem versão em inglês em `forms` e `forms-search`, e `/en/pages-index-search/` sai em branco. O teste usa outro layout do Core nessa página. **Corrigido em 2026-12-25 pelo BATCH-449.**
- Derivados a regenerar na etapa única: `demo-wasm.allowlist` e os índices de memória. Nenhum recurso, JS ou CSS mudou; não há versão a subir.
