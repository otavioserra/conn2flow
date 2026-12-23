---
id: "BATCH-418"
req: "REQ-408"
title: "Ambiente: ajudas, textos, contraste e acessibilidade"
status: "approved-with-notes"
date: "2026-12-22"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-418 — REQ-408: ajudas, títulos e foco do Ambiente

Executor H da Onda 2 (BATCH-412). Modelo: Sonnet 5.6. Sem commit, deploy ou Lab. Homologação humana pendente. Aprovado na revisão independente (parecer no fim). Nenhuma regra de gravação, controle de versão dos formulários, segredo, convite ou autorização foi alterada; subiram apenas os números de versão do módulo e das páginas.

## Antes e depois

| Item | Antes | Depois |
| --- | --- | --- |
| Dicas `tip-rotate-jwt`, `tip-test-turnstile`, `tip-test-recaptcha-v3`, `tip-test-recaptcha-v2`, `tip-test-email`, `tip-test-paypal`, `tip-save`, `tip-reload` | pt-br em inglês e en em português | cada idioma no lugar; `tip-save` agora diz que salva o que foi alterado |
| Demais dicas (`tip-*`, `env-switch-*`) conferidas contra o campo na página | sem outra troca | sem mudança |
| Dica das abas | abria para baixo, sobre o título do painel | abre para cima (`top center`); não cruza o h1 nem o título do painel nas 6 abas (1280 e 640) |
| PayPal, Turnstile, reCAPTCHA v3 e v2 | rótulos colados no campo anterior (0 px) | 16 px entre campos no PayPal |
| Botão primário | 4,10:1 | passa de 4,5:1 (`--c2fc-acao-escuro`; hover `--c2fc-acao-texto`) |
| Aba inativa e campo somente leitura | 4,34:1 | passa de 4,5:1 (`--color-slate-600`) |
| Texto de exemplo dos campos | 2,56:1 | passa de 4,5:1 (`--color-slate-500`) |
| Título da página em pt-br | "Admin Environment" | "Configurações do Ambiente" |
| `form-stale`, `api-profiles-help`, `api-profiles-lockout`, `email-redirect-help` | longos ou com jargão | mais curtos, nos dois idiomas, mesmos marcadores |

Os textos de confirmação e bloqueio do redirecionamento ficaram como na REQ-407: os testes dela conferem trechos literais e a revisão dela estava em andamento. Os textos de permissão, expiração e revogação de convite foram lidos e não mudaram.

## Arquivos

`gestor/modulos/admin-environment/`: `resources/{pt-br,en}/pages/admin-environment/admin-environment.{html,css}`; `admin-environment.json` (só valores de variáveis, módulo 1.0.21, páginas en 1.75 e pt-br 1.77). Nenhuma mudança em `.js` ou `.php`.

Testes ajustados ao contrato da REQ-404: `tests/E2E/req378-segredos.spec.js` (cenário de perfis da API) e `tests/Fixtures/SegredosHttpIsoladoServir.php` (comando `perfis-api <ids>`). Na semente, o operador é o perfil #3 e a lista padrão é `1`: a tela só mostra a situação. O cenário passou a conferir isso e, com o operador publicador, a recusa de desmarcar tudo e a concessão com senha. A parte antiga "ligar o equivalente no outro idioma" saiu do E2E.

## Provas

Composição descartável em `C:/Users/otavi/c2f-onda2/H/{antes,depois}`, com `resources:sync` e `assets:minify` só lá; Chromium real e `php -S` com SQLite.

| Prova | Resultado |
| --- | --- |
| E2E 378 e 385 antes (derivados recompilados) | 14 passam, 1 falha (contrato da 404) |
| E2E 378 e 385 depois | 15 passam |
| Medição pt-br e en em 1280, 640 (equivale a zoom de 200% em 1280) e 393 | antes: 4,10, 4,34 e 2,56; depois: nenhum texto habilitado abaixo de 4,5:1 nas 6 abas e no diálogo de senha; sem rolagem lateral; sem erro de página |
| Teclado | foco visível em todos os alvos percorridos; setas trocam de aba; seletor de 393 px abre e fecha com Esc; diálogos de senha e de limpeza abrem com foco dentro e Esc devolve o foco ao botão que os abriu |
| Vitest `admin-environment*` | 9 arquivos, 60 testes, 0 falhas |
| PHPUnit filtrado (Ambiente e vizinhos), 1ª rodada | 219 testes, 7 pulados, 4 falhas: 3 por textos meus (revertidos) e 1 em `RedirecionamentoFilaReq407` |
| PHPUnit `AmbienteSecoesReq407` e `RedirecionamentoFilaReq407` após a reversão | 30 testes, 10 pulados, 2 falhas em `AmbienteSecoesReq407` (linhas 154 e 192: o salvar confirmado volta erro) |

As falhas restantes apareceram com `comunicacao*.php` sendo editado por outro executor (correção da revisão da 407). Não vêm de texto; precisam ser repetidas quando aquela rodada terminar, junto com o E2E.

Limites: só o tema padrão existe nesta árvore (não há modo escuro nem outro tema do painel). Zoom foi simulado por largura de 640 px. Sem leitor de tela e sem Lab. Homologação visual não feita.

## Para a frente de Temas (não editado)

| Componente (`assets/interface/controles.css`) | Medida fora desta tela |
| --- | --- |
| `.c2fc-botao-primario` (inclui o botão dos diálogos `c2fc` anexados ao `body`) | 4,10:1 |
| `.c2fc-aba` inativa (`#64748b` sobre o fundo do painel) | 4,34:1 |
| `.c2fc-campo-entrada::placeholder` | 2,56:1 |
| `.c2fc-campo-entrada[readonly]` | 4,34:1 |

Outra pendência, preexistente e não alterada: as chaves liga/desliga têm `aria-label` com o texto da dica, que substitui o rótulo visível para leitor de tela.

Cores do CSS desta tela: a troca de `--color-slate-600` e `--color-slate-500` por `--c2fc-tx-2` e `--c2fc-tx-3` foi avaliada e não feita. Esses tokens não existem nesta árvore; valeria só a cor fixa de reserva. Na árvore de Temas, `--color-slate-600` e `--color-slate-500` já apontam para eles, então a tela segue o tema como está. Contraste medido no Chromium, pt-br e en: 6,92:1 (aba e somente leitura) e 4,76:1 (texto de exemplo), igual nas duas formas.

## Derivados a gerar no fechamento

`VariaveisData`, `PaginasData`, `ModulosData`, `schema-metadata`, versões de asset. `precompiled.css` do Ambiente não muda.

## Roteiro humano (`https://dev1-conn2flow.local/admin-environment/`, após publicar)

1. Em pt-br, passar o mouse em Salvar, Recarregar, Testar Conexão (PayPal) e Enviar Email de Teste: dica em português. Trocar para en: dica em inglês.
2. Passar o mouse nas abas: a dica abre para cima e o título do painel fica livre.
3. Aba PayPal: rótulos separados dos campos. Conferir o azul mais escuro dos botões principais.
4. Só pelo teclado: Tab, setas nas abas, abrir "Limpar" e fechar com Esc; o foco volta ao botão.
5. Zoom de 200% e celular: sem rolagem lateral; a lista de abas vira "Seção atual".

Evidências antes e depois: `C:/Users/otavi/c2f-onda2/H/evidencias/`.

## Parecer final

Aprovada. Revisor independente: Opus 5.6. Executor H: Sonnet 5.6; ajuste de texto por F: Opus 5.6. Homologação humana pendente.

## Pendências

- [x] Revisão independente (R5): aprovada com uma correção de texto, a dica da rotação JWT.
- [x] Ajuste de texto por F: `tip-rotate-jwt` dizia que quem está conectado precisa entrar de novo. O login não usa essas chaves e a rotação não desconecta ninguém; tokens assinados com a chave anterior valem até o fim da carência (padrão: 24 horas). Corrigido em pt-br e en, depois do parecer. No Core, só a tela do Ambiente chama hoje a biblioteca JWT; ela existe para integrações.
- [x] `AmbienteSecoesReq407`, `RedirecionamentoFilaReq407` e E2E 378/385 repetidos no fechamento da 407: todos passam (BATCH-417).
- [x] Derivados gerados e gravados no fechamento (BATCH-413, 22/12): 13 arquivos, conferidos contra os testados. `schema-metadata` e `ModulosData` não mudam.
- [ ] Homologação humana.
