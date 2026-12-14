---
id: "REPORT-REQ-353"
title: "Relatório executivo — Auditoria de segurança e hardening do Core (REQ-353 / BATCH-363)"
status: "implemented-pending-review"
date: "2026-12-13"
author: "executor"
target_repo: "conn2flow"
summary_short: "37 achados (4 críticos, 7 altos) mapeados; os 4 críticos e a maior parte dos verdes corrigidos com testes; 3 mudanças de zona amarela aplicadas com interruptor no .env; zona vermelha e parte da amarela ficam para decisão humana."
summary_medium: "Fase 0 mapeou 37 achados em auth/RBAC, CSRF, SQLi, XSS, TLS/SSRF, uploads, execução e canal distribuído. As Fases 1 e 2 corrigiram cadastro com perfil admin, IDOR em Meu perfil, API privilegiada com token de qualquer usuário, escrita por GET, XSS armazenado e outros. Sem release, push ou produção."
---

# Relatório executivo — REQ-353 / BATCH-363

Auditoria de segurança sistêmica e hardening do Core. Par da `conn2flow-site:REQ-243`. Recibo em
[BATCH-363](../implementation/BATCH-363.md); requisição em [req-353](../human-requests/req-353.md). Os dois
lotes (REQ-352 e REQ-353) compartilham a branch `feat/req-352-ui3-conformidade-e-navegacao`; relatório
irmão: [UI 3.0](UI3-AUDIT-CORE-REQ352.md).

## 1. Resumo

- **Situação:** `implemented-pending-review`, sem push, sem release, sem produção.
- **Mapa da Fase 0:** 37 achados. Por severidade: 4 críticos, 7 altos, 8 médios, 18 baixos. Por zona: 18
  verdes, 2 verde/amarela, 14 amarelas, 3 vermelhas. Detalhe de vetor, evidência e correção proposta nos
  relatórios parciais [parte 1](../raw/active/req353/security-audit-core-parte1-auth.md) e
  [parte 2](../raw/active/req353/security-audit-core-parte2-infra.md).
- **Resultado:** os 4 críticos estão corrigidos e cobertos por teste; também os altos de XSS e de CSRF por GET
  e os verdes listados na seção 3. Três mudanças amarelas foram aplicadas com interruptor no `.env`.
- **Não tratados:** a zona vermelha inteira e parte da amarela (seção 5), à espera de decisão humana.

## 2. Escopo

Domínios 2.1 a 2.7 do mapa: SQLi, autenticação e RBAC, CSRF, canal distribuído, XSS e headers, TLS/SSRF,
uploads e execução, criptografia e logs. Fase 0 somente leitura; Fase 1 nas bibliotecas, API e cadastro; Fase 2 nos módulos
em três partições (A admin-*, B conteúdo, C usuários, perfil e dashboard).

## 3. Achados corrigidos (zona verde)

| ID | Sev. | Correção | Commit |
| --- | --- | --- | --- |
| C-AUTH-001 | Crítico | Cadastro público: `plano` só escolhe perfil de uma lista permitida (antes atribuía o perfil de administrador; `perfil-usuario.php:3141-3155`) | `6d78aeb0` |
| C-AUTH-002 | Crítico | IDOR em "Meu perfil": `forcarId` vale em qualquer método e só o usuário logado é editado (`interface.php:4498-4508`) | `6d78aeb0` |
| C-AUTH-003 | Crítico | `/_api/project/*` e `/_api/system/*` exigem token de administrador (`api.php:287`); era deploy de código com token de qualquer usuário | `6d78aeb0` |
| C-CSRF-001 e C-AUTH-010 | Crítico, baixo | Sinalizadores de gravação (`_gestor-adicionar`, `_gestor-atualizar`) e de autenticação recusados em GET (`interface.php:3995`) | `6d78aeb0` |
| C-SQL-001, C-SQL-002 | Médio, baixo | `sub` do JWT escapado no SQL de validação; LIMIT da listagem legada validado | `6d78aeb0` |
| C-AUTH-007, C-AUTH-012 | Médio, baixo | Open redirect em `_gestor-cookie-verify` fechado; HMAC do token web comparado em tempo constante | `6d78aeb0` |
| C-DIST-001 | Baixo | Guarda de conta suspensa no canal distribuído passa a ver escrita por GET | `6d78aeb0` |
| C-XSS-003 | Médio | Histórico de alterações escapa autor, valores e texto livre | `6d78aeb0` |
| C-UPL-001, C-UPL-003 | Médio, baixo | Sanitização de SVG endurecida; normalização de `\` não reabre traversal no instalador de plugins | `6d78aeb0` |
| C-SSRF-002, C-SSRF-003 | Baixo | Servidor de IA com `url_base` restrito; PayPal com timeout | `6d78aeb0` |
| C-LOG-001, C-CRY-001 | Baixo | Debug SMTP não ecoa na resposta HTTP; `pubID` do gerador de cookie do CLI com fonte segura | `6d78aeb0` |
| (extra) | n/d | Máscara de literais no log de SQL | `6d78aeb0` |
| C-CSRF-002 | Alto | Ações AJAX que gravam exigem POST (405 com `Allow: POST`) em `admin-cron`, `admin-plugins`, `admin-atualizacoes`, `admin-ia`, `admin-arquivos`, `admin-environment`, `admin-paginas`, `dashboard` (`DASHBOARD_AJAX_OPCOES_SO_POST`), `forms-submissions`, `publisher-pages` e `perfil-usuario`; `restoreBackup` do Live Editor passou a POST | `a0eccf4f`, `d33d241e` |
| C-EXEC-001 | Baixo | Usuário e host do disparo SSH do cron não aceitam opção (`admin-cron-dispatch.php:380-394`) | `a0eccf4f` |
| C-MODA-001, C-MODA-002 | n/d | `admin-plugins`: id escapado no WHERE (SQLi) e saída escapada na tela de execução | `a0eccf4f` |
| C-XSS-001 | Alto | `forms-submissions`: saída de submissões de visitante anônimo escapada (`:130`) | `d33d241e` |
| C-XSS-002 | Alto | `usuarios`: nome escapado no formulário de edição (`:683-689`) | `d33d241e` |
| C-MODBC-001/002/003 | n/d | Escape de saída em `usuarios`, `usuarios-perfis` e `perfil-usuario` (campos, alertas e nome no JS) | `d33d241e` |

Os IDs `C-MODA-*` e `C-MODBC-*` nasceram nas auditorias por partição e constam das mensagens de commit; não
estão no mapa consolidado de 37.

## 4. Zona amarela aplicada (com interruptor no `.env`)

| ID | Mudança | Interruptor | Risco |
| --- | --- | --- | --- |
| C-TLS-002 | `admin-plugins` verifica certificado e restringe a HTTPS ao falar com o GitHub (`admin-plugins.php:867,1007,1212`) | `PLUGINS_CA_BUNDLE`; `PLUGINS_TLS_INSECURE` reativa o comportamento antigo | Ambiente com CA interna ou proxy TLS passa a falhar até configurar o bundle |
| C-AUTH-005 | Limite de códigos errados por desafio de 2FA (TOTP, e-mail, recovery); no limite o login recomeça | `AUTH_2FA_MAX_ATTEMPTS`, padrão 5, `0` desliga | Usuário legítimo com muitos erros precisa recomeçar o login |
| C-CSRF-002 | POST obrigatório nas ações que gravam | sem interruptor; o corte é por rota | **Integrações que chamavam por GET quebram** (405) |

## 5. Pendências: zona vermelha e amarela não tratada

Sem alteração de código; dependem de decisão do operador (DEC-136, manter por padrão).

**Zona vermelha**

- **C-AUTH-004** (alto): `oauth-authenticate` com `url_redirect` livre recebe `access_token` e `refresh_token`
  na query (`perfil-usuario.php:1886`). Falta inventário dos clientes que dependem do redirecionamento.
- **C-AUTH-006** (médio): "assinatura" do JWT web é cifragem RSA com a chave pública (`usuario.php:94-148`).
- **C-AUTH-008** (médio): sem hierarquia de perfis; quem tem o módulo `usuarios` atribui qualquer perfil,
  inclusive administrador (`usuarios.php:134`).
- **C-TLS-005** (baixo): API do atualizador aceita `no_verify` e `local_artifact`
  (`atualizacoes-execucao.php:12-16`).

**Achados de módulo sem correção**

- **RBAC do `admin-comunicacao`:** quem tem o módulo vê os e-mails de redefinição de senha de todos.
- **`admin-plugins`, `case 'acao'`:** chama função inexistente (erro fatal).
- **`admin-categorias`:** componentes não registrados no JSON nem no banco.
- **`interface.php`:** status e exclusão por GET com `_csrf_token` na URL, e `status=D` sem lista de valores
  aceitos.

**Zona amarela do mapa sem commit correspondente** (nenhuma alteração nos commits da branch):
C-TLS-001 (atualizador do core com verificação de certificado desligada, `atualizacoes-sistema.php:298,323,344`),
C-TLS-003, C-TLS-004, C-UPL-002, C-UPL-004, C-AUTH-009, C-AUTH-011, C-CSRF-003, C-SSRF-001 e C-XSS-004.
C-TLS-001 é o de maior severidade (alto) e merece decisão primeiro.

## 6. Testes e evidências

- Testes novos (PHPUnit): `SecurityStaticGuardTest`, `Req353AutorizacaoTest`, `Req353HardeningTest`,
  `Req353InterfaceCsrfTest`, `Req353ModulosATest`, `Req353ModulosAExecTest`, `Req353ModulosBCTest`; Vitest:
  `Req353ModulosBC.toolbar.test.js`.
- Linha de base: PHPUnit 2.410 testes com 29 falhas conhecidas (CssRegeneracao 1, DashboardLousaModelos 6,
  DashboardLousas 5, DashboardPages 6, DashboardWidgetsPermissoes 9, Manutencao 1, TailwindRecursos 1);
  Vitest 798/798.
- Depois: PHPUnit completo 2.507 testes, 31 falhas = 29 conhecidas + 2 novas (`IconesLucideReq240Test` e
  `ProjectUpdateDistTest`). A segunda decorre diretamente do `C-AUTH-003`: a fixture de deploy
  (`tests/Fixtures/project-update-dist-router.php`) passou a carregar `usuario.php` real, com tokens
  `fixture-deploy` (perfil 1), `fixture-comum` (perfil 2) e `fixture-distribuido` (escopo distributed), os dois
  últimos recebendo 403. Corrigidas em `24530f46`; rodada dirigida com 97 testes e 1 falha
  (`TailwindRecursos`, da linha de base). **A suíte completa não foi repetida depois da correção.**
- Vitest 926/926 (91 arquivos).
- Os dois Labs (https://conn2flow.local/ e https://distribuido-conn2flow.local/) receberam o pipeline sem falhas
  e as rotas do Chromium responderam 200 (ver relatório da REQ-352).

## 7. Riscos

- **POST obrigatório** pode quebrar integração externa ou script que chamava por GET; o 405 traz `Allow: POST`.
- **TLS verificado em `admin-plugins`** exige CA válida no servidor; use `PLUGINS_CA_BUNDLE` em vez de
  `PLUGINS_TLS_INSECURE`.
- **Limite de 2FA** altera o fluxo de login após 5 erros por desafio.
- **Zona vermelha aberta:** C-AUTH-004 permite exfiltrar tokens do OAuth por `url_redirect` livre enquanto não
  houver inventário e lista de destinos permitidos.
- **Resíduo de teste:** a suíte vaza arquivos para `gestor/` (`gestor/bibliotecas/y.php`,
  `gestor/controladores/x.php`, `gestor/gestor.zip`, `gestor/installation/`); movidos antes do pipeline.

## 8. Recomendações

1. Decidir C-TLS-001 e C-AUTH-004 em requisições próprias, com inventário prévio dos clientes.
2. Definir hierarquia de perfis (C-AUTH-008) e o RBAC do `admin-comunicacao` antes de nova distribuição.
3. Corrigir o `case 'acao'` fatal do `admin-plugins` e registrar os componentes de `admin-categorias`.
4. Repetir o PHPUnit completo no clone Linux LF após `24530f46`.
5. Revisão do Macro-Arquiteto e homologação humana antes de qualquer integração na `main`; só então planejar
   publicação em Lab, beta ou produção.
