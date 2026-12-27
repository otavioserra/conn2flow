# Index — sistema

| ID | Title | Executive summary | Relative link | Status |
| --- | --- | --- | --- | --- |
| BL-112 | Usabilidade e segurança da administração do sistema | Priorizar decisões visíveis, reversíveis e auditáveis sem restringir a personalização. | [source](<BL-112-sistema.md>) | backlog |
| BL-113 | Comparar identidades administrativas separadas e vínculo privilegiado | Decisão arquitetural prévia à migração da REQ-376. | [source](<BL-113-sistema.md>) | backlog |
| BL-114 | Passkeys e opção de acesso sem senha | Evoluir para autenticação resistente a phishing sem bloquear recuperação. | [source](<BL-114-sistema.md>) | promoted |
| BL-115 | Confirmação de e-mail antes de sessão plena | Separar criação, verificação de contato e liberação de acesso. | [source](<BL-115-sistema.md>) | backlog |
| BL-116 | Auditoria das ações administrativas | Consultar mudanças sensíveis em toda a plataforma. | [source](<BL-116-sistema.md>) | backlog |
| BL-186 | Exportação redigida da auditoria | Exportar em CSV/JSON os eventos de auditoria, com a mesma redação da tela. | [source](<BL-186-sistema.md>) | backlog |
| BL-187 | Diferença de permissões e eventos de equipe | Registrar quais permissões mudaram no perfil e as ações sobre membros de equipe. | [source](<BL-187-sistema.md>) | backlog |
| BL-188 | Expurgo confirmado e tela de retenção | Expurgo com contagem e confirmação humana, tela de retenção e prazo dos logs em disco. | [source](<BL-188-sistema.md>) | backlog |
| BL-189 | Falhas de entrada, bloqueios e demais saídas de sessão | Auditar falhas de entrada, bloqueios e as saídas de sessão que o primeiro fatiamento não cobre. | [source](<BL-189-sistema.md>) | backlog |
| BL-190 | Auditoria de cron, Comunicação e variáveis de módulo | Registrar mudanças nas rotinas do cron, na Comunicação e nas variáveis de módulo. | [source](<BL-190-sistema.md>) | backlog |
| BL-191 | Lacre contra adulteração e gravação na mesma transação | Avaliar prova contra adulteração da auditoria e gravação atômica com a ação. | [source](<BL-191-sistema.md>) | backlog |
| BL-192 | Autor errado e e-mails no historico | Corrigir o autor padrão e o titular no lugar do servidor, e tratar e-mails no historico. | [source](<BL-192-sistema.md>) | backlog |
| BL-193 | Capa do módulo admin-auditoria | Criar a capa do módulo de auditoria no painel, conforme o padrão de módulos. | [source](<BL-193-sistema.md>) | backlog |
| BL-194 | dashboard_remover_pagina_instalacao_sucesso() apaga páginas a cada acesso ao /dashboard/, sem confirmação | Todo acesso ao /dashboard/ apaga as páginas instalacao-sucesso sem confirmação; conflita com a DEC-136. | [source](<BL-194-sistema.md>) | backlog |
| BL-195 | Senha e reativação de conta do nativo reduzido por delegado que o cobre | Exigir a regra de concessão da auditoria também na troca de senha e na reativação de conta do perfil nativo reduzido. | [source](<BL-195-sistema.md>) | backlog |
| BL-196 | Contagem no vinculo-revogado e evento sob trava após ROLLBACK | Informar chaves e sessões revogadas no evento de vínculo, identificar a sessão encerrada e evitar registro de ação desfeita por ROLLBACK. | [source](<BL-196-sistema.md>) | backlog |
| BL-197 | Teste intermitente do convite e teste da Meta no OAuth | Investigar a falha isolada no teste da página do convite e cobrir a troca do aplicativo OAuth da Meta. | [source](<BL-197-sistema.md>) | backlog |
| BL-201 | Banco inacessível: a requisição morre em erro fatal antes da recusa | Com o banco inacessível, a resolução do domínio primário derruba a requisição antes de chegar à recusa. | [source](<BL-201-sistema.md>) | BACKLOG |
| BL-202 | Login responde senha inválida quando falta memória para o Argon2 | Sem memória, password_verify devolve falso sem erro, e o login trata como senha errada. | [source](<BL-202-sistema.md>) | BACKLOG |
| BL-203 | Higiene de ferramentas de teste e build | Sobras de ferramentas vistas na onda: suítes no mesmo processo, trava do Tailwind, fsmonitor do git e uma lacuna de teste. | [source](<BL-203-sistema.md>) | BACKLOG |
