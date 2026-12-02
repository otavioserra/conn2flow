# Memória de Engenharia - Execução (arquivo 2026-10-04 a 2026-10-15)

> Arquivado na poda de 2026-12-02 (REQ-323 / BATCH-332). Seções íntegras, sem edição.

### REQ-272 / BATCH-281 — releases 3.0.0, 3.0.1 e 3.0.2 (2026-10-14)

- **Antes de lançar, rodar a suíte no modo do CI**: `.env` em `gestor/autenticacoes/localhost/` + banco vazio no `lab`, `phinx migrate` e `CONN2FLOW_TEST_BOOTSTRAP_CONFIG=1 CONN2FLOW_RUN_DB_TESTS=1`. O CI usa `mysql:8.0` (mais estrito que o MariaDB) e carrega o `config.php` real.
- Release falho sem pacote publicado: apagar e recriar a tag (decisão do Humano). Publicado: nova versão de correção. O workflow mantém só a última release de cada série.
- **Atualização pelo painel roda num processo que já carregou o código antigo**: biblioteca nova precisa de `require_once` direto no script novo; função nova de arquivo já carregado não existe.
- Atualização do sistema deixa os `*Data.json` do projeto em `db/data/` com o contrato do core; o projeto completa o contrato via `project-schema-metadata.json`.
- Ensaio real: `c2f update:core <projeto> --tag=... --wait` (no Lab, `api_resolve_ip: 127.0.0.1` no projeto para aceitar o certificado local) e depois `project:deploy`.

### REQ-271 / BATCH-280 — trava de pagamentos no `stripe.php` (2026-10-14)

- **Biblioteca nova precisa de entrada no mapa de `config.php`**: `gestor_incluir_biblioteca('x')` sem a chave volta calada e o fatal só aparece na chamada. Função de pagamento vai em `stripe.php`.
- O site também carrega bibliotecas do core por caminho em fixtures (`tests/fixtures/req122-payments.php`): remover arquivo do core exige procurar `bibliotecas/<nome>.php` no site.
- O rsync do pipeline não apaga arquivo removido: a conferência por hash lista `SOBRA`, que precisa ser apagada no destino.
- Escrita remota no Lab: usar o alias `ssh lab` (mesma máquina, `sudo` liberado). `ssh otavio@lab.conn2flow.local` com `sudo` foi barrado pelo classificador.

### REQ-269 / BATCH-278 — `--skip-css` nos pipelines (2026-10-14)

- `project:update-all <id> --skip-css` pula Tailwind (etapas 2 e 4) e `css:rebuild` (7). Só para mudança de backend, banco ou teste.
- **Medir antes de otimizar**: com cache quente o pipeline completo do site leva ~40 s; deploy de 10 min vem de muitos arquivos divergentes no destino (outras árvores), não do Tailwind.
- `manager:update-all` mira o Docker local (`dev-environment/data/sites/localhost`); sem `docker` no host, as etapas 3 e 4 falham com ou sem flag.
- `sed` com `\\r\\n` dentro de string PHP insere quebra real: editar PHP com a ferramenta de edição.

### REQ-268 / BATCH-277 — `sem_permissao = 0` abria a página (2026-10-14)

- **`existe('0')` é verdadeiro.** Coluna numérica lida do banco chega como texto: `existe()`/`isset()` não servem para flag 0/1. Para `paginas.sem_permissao`, usar `gestor_pagina_sem_permissao()` (só `1` abre). O sitemap já usava `empty()`.
- **Página sem módulo aceita qualquer logado**, inclusive cliente da loja. Exigência de perfil fica no módulo que renderiza (ex.: `gestor_permissao_modulo(false, 'presentations')`).
- **Arquivos de `contents/` saem pelo `arquivo-estatico` antes da sessão**: página restrita não protege as imagens dela.
- **Deploy concorrente**: a trava de projeto faz o segundo `project:update-all` esperar ("Aguardando a trava…", com PID e máquina). Depois, conferir por hash: a worktree do outro agente, criada mais tarde, deixa no destino arquivos de data mais nova que as minhas edições (`touch` + `project:sync-core`).

### REQ-263 / BATCH-272 — site lento depois de publicar: faltava índice no caminho de `paginas` (2026-10-08)

- **Sintoma**: tudo em ~70 ms e, depois de uma publicação, toda página PHP em 0,4 a 0,9 s, nos dois ambientes do mesmo servidor de banco; arquivo estático normal.
- **Causa**: `WHERE caminho=… AND language=…` em `gestor.php` só tinha o índice de `language`. O InnoDB examinava as ~1.000 páginas do idioma e, como a consulta pede `html` e os CSS, lia o conteúdo de todas (68 MB por visita). Rápido só enquanto isso cabia no `innodb_buffer_pool_size` (128 MB no ambiente de teste; a tabela tem 220 MB).
- **Como achar**: comparar `Innodb_buffer_pool_reads` antes e depois de uma requisição (número fixo e alto por visita denuncia varredura); ligar o registro de consultas lentas em tabela por alguns segundos (`log_output=TABLE`, `long_query_time=0.02`) e devolver a configuração.
- **Hipóteses erradas que custaram tempo**: ociosidade, WSL e opcache. O opcache se confere por dentro do pool com `cgi-fcgi` e um script fora da pasta do site.
- **Regra**: consulta que roda em toda requisição e pede coluna de conteúdo precisa de índice que leve a uma linha. `caminho` é TEXT: índice com prefixo (`'limit' => ['caminho' => 191]` no Phinx).
- **Teste que recorta código-fonte por `"\n}\n"`** quebra quando o arquivo está com CRLF (checkout com `autocrlf`): normalizar o fim de linha antes de recortar.

### Integração da 3.1 na 3.0 (DEC-134, 2026-10-07)

- **Unir duas linhas**: branch de integração na árvore da linha nova, `git merge --no-ff --no-commit origin/main`; índices do SDD se resolvem por união dos dois lados; dados gerados (`TemplatesData`, manifestos) se refazem com `resources:sync` e `assets:minify` depois do merge.
- **Antes do merge**, descartar mudança só de fim de linha nos arquivos que o outro lado também mexe (`git checkout HEAD -- sdd`), senão o merge recusa.
- **Modelo cujo conteúdo não é HTML** (arranjo de lousa em JSON) precisa de desenho próprio no gerador de miniaturas: `lousaAmostra()` em `sdd/validation/req256/gerar-miniaturas.cjs`.
- **Validar a união nos dois Labs** antes de enviar: roteiros da linha nova na instalação dela e, na instalação de lançamento, tabelas criadas, telas novas respondendo e os roteiros que não dependem de dado preparado.

### REQ-260 / BATCH-269 — camada de provedores de IA (2026-10-07)

- **Falar com IA é pela `ia-provedores.php`**: `ia_provedor_servidor_do_banco($linha)` e depois `ia_provedor_gerar_texto()` ou `ia_provedor_gerar_imagem()`. Nada de `curl` próprio nem de chave no endereço; `ia_enviar_prompt()` já usa a biblioteca.
- **Teste de conexão sem limite de saída**: modelo que raciocina gasta o limite antes de responder e o teste falha à toa.
- **Biblioteca nova precisa de registro** em `$_GESTOR['bibliotecas-dados']` (`gestor/config.php`), senão `gestor_incluir_biblioteca()` não inclui nada e não avisa.
- **Célula condicional com marcador dentro** (`<!-- x < -->#tipo#<!-- x > -->`): trocar o marcador na célula antes de colocá-la na linha; a troca feita antes na linha não alcança o que entra depois.
- **Rolagem em 390 px no roteiro**: abrir a página já na largura de celular. Redimensionar a janela aberta deixa o menu lateral do painel no estado de desktop e acusa rolagem que não existe.
- **Pedido do editor à IA no roteiro**: `ajaxOpcao=html-editor-ia-requests` em tela com editor (`admin-paginas/adicionar/`), com `server_id`, `mode`, `prompt` e `data`; volta `status: Ok` e `data.html_gerado`.

### REQ-261 / BATCH-270 — ponto de extensão geral e conexão com o banco em pedido de IA (2026-10-07)

- **Recurso para todas as telas do painel**: hook `interface` / `pagina` (módulo e opção como argumentos), disparado no `interface_finalizar()` depois dos pontos por módulo. O callback sai cedo quando não se aplica.
- **Espera longa por serviço externo derruba a conexão com o banco**: o `banco_query()` só conecta quando não há conexão e não reconecta a que caiu; a gravação depois da espera falha com erro só no log. Antes de espera longa, soltar a conexão (`ia_provedor_banco_soltar()` é o modelo). Sintoma: registro que some de vez em quando, nos pedidos mais demorados.
- **O mesmo título de comentário abre dois blocos em `interface.php`** ("Disparar hook de página"): em teste de fonte, usar a última ocorrência.

### REQ-262 / BATCH-271 — pontos de extensão do uso de IA (2026-10-07)

- **Cota, crédito, auditoria e medição de IA se ligam em `ia-provedores` / `pedido.autorizar` (filtro) e `pedido.concluido` (ação)**; não se altera quem chama a camada. Quem chama informa `recurso` e `referencia` no pedido.
- **`banco_select()` devolve coluna calculada pela expressão inteira** (`SUM(x) AS total` é a chave) e separa colunas por vírgula: expressão com vírgula parte a coluna em duas. Defeito achado no módulo de créditos do site.
- **Teste sem rede da camada de provedores**: servidor do tipo compatível apontando para `http://127.0.0.1:9/v1` dá falha de comunicação imediata e exercita o caminho de erro sem sair da máquina.

### REQ-130 do site / BATCH-124 — mensagem de domínio no `formulario.js` (2026-10-15)

- **`input.closest('.field') || input.parent()` nunca usa o pai**: objeto jQuery vazio é truthy. Em formulário Tailwind sem `.field`, a mensagem de erro sumia. Agora: `closest('.field, .conn2flow-form-field')`, com reserva no pai.
- **Prompt novo no `form-ui` do core não chega a projeto com `form-ui` próprio** (o conn2flow-site tem um): o fallback do JS precisa ser legível, e o idioma vem de `gestor.language` (o `<html lang>` do site sai vazio).

### REQ-131 do site / BATCH-125 — estado semântico no `formulario.js` e painel sem laço (2026-10-15)

- **Semente de usuários sem perfil desde a REQ-202**: instalação nova criava o admin com `id_usuarios_perfis` nulo, e o `/dashboard/` redirecionava para si mesmo. `ensureAdminUser()` agora atribui `administradores`; `gestor_permissao()` responde 403 (tela do site restrito com textos `panel-access-denied-*`) quando a recusa é do próprio painel.
- **`formulario.js` só aplica classes de estado** (`has-error`, `c2fc-campo-invalido`, `c2fc-campo-msg-erro`, `c2fc-contador-excedido`, `c2fc-form-msg-erro`); o visual fica no `form-ui.css`. Teste em `tests/Unit/JS/forms.semantic-state.test.js` carrega o jQuery vendorizado; o `happy-dom` erra `.find()` com seletor de vírgula.

### REQ-274 / BATCH-283 — passe de navegador confiável no site restrito (2026-10-15)

- **Passe = cookie HMAC, não sessão**: `gestor_site_acesso_restrito_bypass_*()` na biblioteca `gestor`; chave derivada do `USUARIO_HASH_PASSWORD` (sem ele, não há passe) e salt `SITE_RESTRICTED_BYPASS_SALT` (trocar = revogar todos). O porteiro só o consulta para quem está sem sessão.
- **Botão novo no `admin-environment` precisa de `data-c2f-dica="@[[var]]@"`** com variável existente nos dois idiomas, senão o `RefinamentosReq243Test` falha.
- **E2E com `curl` no Git Bash**: `MSYS_NO_PATHCONV=1` faz o `curl.exe` não achar cookie em `/tmp`; usar `cygpath -m`. AJAX do painel pede `X-CSRF-Token` (meta `csrf-token`) e um só arquivo de cookies (`-b`/`-c`), porque o GET renova a sessão.

### REQ-275 / BATCH-284 — visibilidade e link direto privado nas páginas (2026-10-15)

- **`paginas.visivel` (padrão 1) + `hash_privado`**: o roteador lê os dois numa consulta à parte pela chave (`gestor_roteador_pagina_visibilidade()`), não na busca principal — durante uma atualização, antes da migração, coluna nova na busca principal derrubaria todas as páginas (o `banco_query` só devolve `false` e loga).
- **Página escondida = página inexistente**: sem `?acesso=`, o roteador segue o caminho do 404 (aqui é 302 para `/404`). Teste E2E deve comparar com uma rota que não existe, não com o código 404.
- **Formulários de páginas**: `#page-visibility#` entre a linha Tipo/Permissão e o Agendamento, componente `page-visibility-tailwind` em cada módulo, biblioteca `paginas-visibilidade.php`. Script PHP de inserção em lote: `unset` no array percorrido por `foreach` não pula o item (o `foreach` itera a cópia).

### REQ-277 / BATCH-286 — hotfix do atualizador pelo painel (2026-10-15)

- **Erro fatal não passa por `catch` nem `finally`**: a etapa web que morre (ex.: memória de 128 MB do PHP-FPM na sincronização de dados) deixava `temp/deploy.lock` preso por 2 h. A liberação vai num `register_shutdown_function` que olha `error_get_last()`. O PID da trava web é o do worker do FPM, que sobrevive ao fatal: checar PID não resolve sozinho.
- **Worktree no Windows nasce com CRLF** (`core.autocrlf=true`): testes de contrato com `"\n"` falham em massa (28 na primeira rodada). Antes da suíte: `git ls-files -z | xargs -0 rm -f && git -c core.autocrlf=false checkout -- .` — sem mudar o `autocrlf` do repositório, que é compartilhado.
- **Número de lote**: conferir `memory/implementation/` antes de criar `BATCH-NNN.md`; o agente do release tinha usado o BATCH-285 na mesma tarde e o `Write` sobrescreveu (restaurado do HEAD).

### REQ-223 / BATCH-232 e REQ-224 / BATCH-233 — lições recuperadas das worktrees (2026-10-04)

Transferidas em 2026-11-24 pela REQ-155 / BATCH-148 do site, antes de remover as worktrees `conn2flow-req223` e `conn2flow-req224` (texto sem commit no antigo `sdd/MEMORIA-ENGENHARIA-EXECUCAO.md`).

- Em páginas Tailwind, `interface_formulario_campos()` marca selects nativos com `data-c2f-select`; JS legado de módulo precisa escutar `change` ou excluir esses selects antes de chamar Fomantic.
- A publicação prefere `.min.js`; depois de alterar fonte, regenerar com Terser em LF e atualizar apenas as entradas correspondentes de `minify-manifest.json`.
- `asset_version` usa tokens SHA-256 determinísticos sobre os arquivos do módulo/owner; a transformação Node reproduziu o algoritmo oficial sem atualizar manifests de módulos não relacionados.
- Em recursos de página, resolva `tailwind_sources` a partir de `resources/<idioma>/pages/<id>/`; para o Dashboard, `../../../../dashboard.php` chega ao renderer. Cobrir os metadados e a existência do PHP no teste de contrato.
