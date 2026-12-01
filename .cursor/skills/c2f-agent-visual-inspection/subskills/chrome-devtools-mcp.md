# Chrome DevTools MCP 1.14+

## 1. Configuração, privacidade e sessão isolada

- Use `chrome-devtools-mcp@^1.14.0` com Node compatível (20.19+, 22.12+ ou 23+ conforme o pacote).
- Aponte `--config` para `.gemini/cd4a.config.json` e ative `--watchConfig`.
  A descoberta automática usa a configuração do usuário, sem buscar na raiz do workspace.
- Use `blockedUrlPattern` por padrão com os hosts de produção conhecidos, incluindo portas e subdomínios quando aplicável.
  Nunca combine `blockedUrlPattern` com `allowedUrlPattern`. Reserve `allowedUrlPattern` ao isolamento estrito em localhost sem CDN ou SSH.
- As alterações de URL afetam novas requisições. Feche alvos já abertos que tenham passado a ser bloqueados.
- Configure `performanceCrux: false` e `usageStatistics: false` no JSON.
  Na CLI, o equivalente para estatísticas é `--no-usage-statistics`. A chave JSON `noUsageStatistics` é rejeitada pela versão 1.14.0.
- Passe `--filesystemRoot` com o caminho absoluto do workspace. Guarde scripts e evidências dentro desse limite.
- Na matriz, `scripts/mcp/launch-devtools-chrome.ps1 -Headless` (ou `-Visible`) abre o perfil isolado em `%TEMP%/conn2flow-chrome-sandbox`.
  Para se conectar a ele, acrescente `--browser-url=http://127.0.0.1:9222`. Sem esse argumento, o MCP usa seu próprio navegador.
- Navegue apenas no ambiente de teste. O jar de `c2f auth:cookie` exige autenticação pelo fluxo de teste ou injeção por CDP/Playwright no contexto isolado, preservando `HttpOnly`, domínio e path.

## 2. Logpoints em runtime

- Use `set_logpoints` para observar expressões sem alterar o código nem o `git diff`.
- A expressão roda antes da instrução da linha. Use `JSON.stringify` para objetos e recupere detalhes com `get_console_message`.
- Ao terminar, remova todos os pontos da página com `logpoints: []` e o mesmo `pageId`.

## 3. Scripts e evidências em arquivo

- Siga [Guarde os scripts](../SKILL.md#guarde-os-scripts) e salve o script em `memory/validation/`.
- Use `evaluate_script` com `sourcePath` para ler a função local e `filePath` para gravar o resultado. Prefira arquivos a JSON inline extenso.
- Restrinja a avaliação a leituras como `getBoundingClientRect()`, `getComputedStyle()` e `getAnimations()`. Retorne valores serializáveis.
- Com `--no-javascript-evaluation`, use snapshot, screenshot ou `c2f page:inspect` e registre a limitação.

## 4. Roteamento e concorrência

- Obtenha o `pageId` em `list_pages` e informe-o em toda ferramenta de página.
- Entre páginas distintas, aproveite a execução paralela das ferramentas com `concurrency: 'page'`.
  Incluem `navigate_page`, `wait_for`, `take_snapshot`, `take_screenshot`, `click`, `fill`, `set_logpoints` e `list_network_requests`.
- `evaluate_script`, `resize_page`, `lighthouse_audit`, `performance_*` e `screencast_*` são `exclusive` e serializam na fila global.

## 5. Espera visível e interação

- Use `wait_for` com `text: [...]` (array case-sensitive) e `visible: true` para modais, toasts e abas do Gestor.
- Obtenha `take_snapshot` para identificar UIDs na árvore de acessibilidade antes de agir. Atualize o snapshot após alterações dinâmicas.
- Capture `take_screenshot` antes e depois, em desktop e mobile. Confira overflow, alinhamento, legibilidade e controles.
- Em modais, confira overlay, foco, scroll, fechamento e reabertura. Em previews, confira o iframe respeitando cross-origin e CSP. Em Quill, confira toolbar, container e input oculto.

## 6. Screencast nativo

- Quando capturas estáticas não mostrarem a transição, use `screencast_start({ pageId, filePath })` com destino `.mp4` e finalize com `screencast_stop({ pageId })`.
- Use o gravador nativo, disponível sem `ffmpeg`. Encerre a gravação antes de fechar o sandbox.

## 7. Auditoria e performance

- `lighthouse_audit` cobre Acessibilidade, Boas Práticas, SEO e *Agentic Browsing*. O resultado pode incluir até 10 seletores DOM inline e não inclui a categoria Performance.
- Para performance, com `performanceCrux: false`, use `performance_start_trace({ pageId, reload: true, ignoreCache: true })` e finalize o trace.

Registre URL, viewport, ação, resultado e caminhos das evidências no checklist. Masque tokens e cookies antes de salvar console ou rede. Encerre apenas a instância sandbox da rodada.

[Referência oficial das ferramentas](https://github.com/ChromeDevTools/chrome-devtools-mcp/blob/main/docs/tool-reference.md)
