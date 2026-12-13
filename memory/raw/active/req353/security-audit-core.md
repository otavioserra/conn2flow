# Auditoria de segurança do Core — mapa consolidado da Fase 0 (REQ-353 / BATCH-363)

> Gerado pelo Orquestrador a partir dos relatórios parciais dos auditores somente leitura
> (análise estática, nenhum código alterado na Fase 0). O detalhe de cada achado — vetor,
> evidência, correção proposta, teste e risco de regressão — está no relatório parcial indicado.

## Relatórios parciais

- [Parte 1 — SQLi, autenticação/RBAC, CSRF e canal distribuído (domínios 2.1 a 2.3)](security-audit-core-parte1-auth.md)
- [Parte 2 — XSS/headers, TLS/SSRF, uploads/execução, criptografia/logs (domínios 2.4 a 2.7)](security-audit-core-parte2-infra.md)

## Placar (severidade × zona)

| Severidade | VERDE | VERDE/AMARELA | AMARELA | VERMELHA | Total |
| --- | ---: | ---: | ---: | ---: | ---: |
| CRITICO | 3 | 1 | 0 | 0 | 4 |
| ALTO | 2 | 1 | 4 | 0 | 7 |
| MEDIO | 4 | 0 | 2 | 2 | 8 |
| BAIXO | 9 | 0 | 8 | 1 | 18 |
| **Total** | 18 | 2 | 14 | 3 | 37 |

## Achados

| ID | Severidade | Zona | Domínio | Achado | Local principal | Detalhe |
| --- | --- | --- | --- | --- | --- | --- |
| C-AUTH-001 | CRITICO | VERDE/AMARELA | 2 | Cadastro público com `plano` arbitrário atribui o perfil de administrador | `gestor/modulos/perfil-usuario/perfil-usuario.php:3141-3155` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-002 | CRITICO | VERDE | 2 | IDOR em "Meu perfil": qualquer usuário altera senha/e-mail de outro (inclusive admin) | `gestor/bibliotecas/interface.php:4498-4508` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-003 | CRITICO | VERDE | 2 | Rotas privilegiadas da API (`/_api/project/*`, `/_api/system/*`) aceitam o token de qualquer usuário (deploy de código = RCE) | `gestor/controladores/api/api.php:287` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-CSRF-001 | CRITICO | VERDE | 2 | Criação e edição por GET sem CSRF (`_gestor-adicionar`/`_gestor-atualizar` via `$_REQUEST`) | `gestor/bibliotecas/interface.php:3995` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-004 | ALTO | AMARELA | 2 | `oauth-authenticate`: `url_redirect` livre recebe `access_token` e `refresh_token` na query | `gestor/modulos/perfil-usuario/perfil-usuario.php:1886` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-005 | ALTO | AMARELA | 2 | Segundo fator sem limite de tentativas (TOTP, código por e-mail e recovery) | `gestor/modulos/perfil-usuario/perfil-usuario.php:2916-2968` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-CSRF-002 | ALTO | VERDE/AMARELA | 2 | Ações AJAX mutáveis aceitam GET sem CSRF (classe, cerca de 96 `case` em módulos sem checagem de método) | `?` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-TLS-001 | ALTO | AMARELA | 2 | Atualizador do core baixa release e checksum com verificação de certificado desligada | `gestor/controladores/atualizacoes/atualizacoes-sistema.php:298,323,344` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-TLS-002 | ALTO | AMARELA | 2 | Gerenciador de plugins fala com o GitHub sem verificar certificado, enviando token | `gestor/modulos/admin-plugins/admin-plugins.php:867,1007,1212` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-XSS-001 | ALTO | VERDE | 2 | XSS armazenado de visitante anônimo na visualização de submissões de formulário | `gestor/modulos/forms-submissions/forms-submissions.php:130` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-XSS-002 | ALTO | VERDE | 2 | XSS armazenado via nome do usuário no formulário de edição do admin | `gestor/modulos/usuarios/usuarios.php:683-689` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-AUTH-006 | MEDIO | VERMELHA | 2 | "Assinatura" do JWT web é cifragem RSA com a chave **pública** | `gestor/bibliotecas/usuario.php:94-148` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-007 | MEDIO | VERDE | 2 | Open redirect em `_gestor-cookie-verify` (e no `redirect` pós-status) | `gestor/gestor.php:3075-3087` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-008 | MEDIO | VERMELHA | 2 | Sem hierarquia de perfis: quem tem o módulo `usuarios` atribui qualquer perfil (inclusive admin) | `gestor/modulos/usuarios/usuarios.php:134` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-SQL-001 | MEDIO | VERDE | 2 | `sub` do JWT web interpolado sem escape no SQL de validação | `gestor/gestor.php:1727` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-TLS-003 | MEDIO | AMARELA | 2 | CLI desliga TLS ao fixar IP e envia o Bearer de deploy | `cli/src/Support/ProjectApiClient.php:67-73` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-UPL-001 | MEDIO | VERDE | 2 | Sanitizador de SVG por regex é contornável (`/onload`, `<animate>`, `<set>`) | `gestor/bibliotecas/arquivo.php:394-413` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-UPL-002 | MEDIO | AMARELA | 2 | Upload de `.html`/`.htm`/`.xhtml`/`.xml` servido como documento ativo na origem do painel | `gestor/bibliotecas/arquivo.php:106-112` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-XSS-003 | MEDIO | VERDE | 2 | Histórico de alterações renderiza nome do autor, valores e texto livre sem escape | `gestor/bibliotecas/interface.php:905,929,958` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-AUTH-009 | BAIXO | AMARELA | 2 | Sessão e token CSRF não rotacionam no login/2FA | `gestor/bibliotecas/gestor.php:3917-3953` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-010 | BAIXO | VERDE | 2 | Login, cadastro e 2FA aceitam GET (`$_REQUEST`) | `perfil-usuario.php:2273` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-011 | BAIXO | AMARELA | 2 | Enumeração de contas (esqueci a senha e login por código) | `perfil-usuario.php:3618-3635` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-AUTH-012 | BAIXO | VERDE | 2 | Comparação não constante do HMAC do token web | `gestor/gestor.php:1837` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-CRY-001 | BAIXO | VERDE | 2 | `pubID` de sessão gerado com `md5(uniqid(rand()))` no gerador de cookie do CLI | `cli/scripts/auth-cookie-generator.php:96` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-CSRF-003 | BAIXO | AMARELA | 2 | Isenção de CSRF para o primeiro segmento `api` (sem sublinhado) | `gestor/bibliotecas/seguranca.php:220` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-DIST-001 | BAIXO | VERDE | canal distribuído | Guarda de conta suspensa no canal distribuído não vê escrita por GET | `gestor/bibliotecas/modulo-distribuido-protocolo.php:1659-1663` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-EXEC-001 | BAIXO | VERDE | 2 | Usuário SSH do disparo de cron sem validação (injeção de opção) | `gestor/modulos/admin-cron/includes/admin-cron-dispatch.php:380-394` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-LOG-001 | BAIXO | VERDE | 2 | Debug SMTP do PHPMailer ecoa o diálogo SMTP na resposta HTTP | `gestor/bibliotecas/comunicacao.php:796` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-SQL-002 | BAIXO | VERDE | 2 | Listagem legada monta LIMIT a partir de strings `is_numeric` | `gestor/bibliotecas/interface.php:5333` | [core-parte1-auth.md](security-audit-core-parte1-auth.md) |
| C-SSRF-001 | BAIXO | AMARELA | 2 | `health_url`/`health_ip` da API permitem sondar destinos arbitrários | `gestor/bibliotecas/atualizacoes-execucao.php:61-62` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-SSRF-002 | BAIXO | AMARELA | 2 | Servidor de IA com `url_base` http e IP privado | `gestor/bibliotecas/ia-provedores.php:74-80` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-SSRF-003 | BAIXO | VERDE | 2 | PayPal sem timeout | `gestor/bibliotecas/paypal.php:504-540` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-TLS-004 | BAIXO | AMARELA | 2 | Health check pós-deploy ignora certificado | `gestor/bibliotecas/instalacao-manifesto.php:913-927` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-TLS-005 | BAIXO | VERMELHA | 2 | API do atualizador aceita `no_verify` e `local_artifact` | `gestor/bibliotecas/atualizacoes-execucao.php:12-16` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-UPL-003 | BAIXO | VERDE | 2 | Normalização de `\` após extrair plugin reabre traversal | `gestor/bibliotecas/plugins-installer.php:424-440` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-UPL-004 | BAIXO | AMARELA | 2 | ZIPs de plugin (inclusive de repositório privado) guardados sob `contents/` | `gestor/modulos/admin-plugins/admin-plugins.php:1281,1306,1361,1424` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |
| C-XSS-004 | BAIXO | AMARELA | 2 | Headers: Permissions-Policy ausente, CSP opcional e HSTS com includeSubDomains | `gestor/bibliotecas/gestor.php:3794-3815` | [core-parte2-infra.md](security-audit-core-parte2-infra.md) |

