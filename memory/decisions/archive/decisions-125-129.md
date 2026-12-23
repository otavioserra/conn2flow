# Decisões arquivadas — DEC-125 a DEC-129

Movidas de [DECISION-LOG.md](../DECISION-LOG.md) em 2026-12-23, na entrada da DEC-139.

## DEC-125 - 2026-08-29 - accepted

**Minificar é build; escolher o arquivo é resolução — nunca transformar o corpo na entrega
(BATCH-148).**

A sugestão original era minificar no `arquivo-estatico.php`. O controlador ganhou no BATCH-100
`Content-Length`, `Accept-Ranges`, `ETag` e `304`, e os quatro dependem de o corpo entregue ser
exatamente o arquivo em disco.

**Decisões:**

1. **As duas responsabilidades ficam separadas**: `c2f assets:minify` produz o derivado no build;
   `arquivo_estatico_preferir_minificado()` apenas ESCOLHE qual arquivo enviar. O envio continua
   sendo um envio de arquivo, e as quatro garantias seguem corretas — medido: `Content-Length` 17305
   batendo byte a byte, `304` no `If-None-Match`, `206` com 100 bytes no `Range`.

2. **O minificado é derivado, irmão de `css_precompiled`** (CR-002): gerado por build, nunca editado
   à mão, sempre recalculável, com procedência (`sha1` do fonte) registrada em manifesto.

3. **A escolha acontece DEPOIS da autorização**: o containment continua decidido num lugar só.

4. **Em desenvolvimento serve o fonte**: depurar com nomes destruídos pelo `--mangle` é pior que
   baixar alguns KB a mais — e isso torna inofensivo o derivado envelhecer enquanto alguém edita,
   porque quem edita está em dev.

5. **`node --check` obrigatório antes de gravar**: sintaxe inválida quebraria a tela sem sinal no
   servidor, e o arquivo de autoria — maior, porém correto — é sempre a alternativa preferível. O
   limite fica declarado: isso valida sintaxe, não semântica.

6. **A etapa entra no pipeline, não fatal**: fora dele viraria "alguém precisa lembrar", e derivado
   velho serviria código antigo com cara de novo. Máquina sem Node continua rodando o pipeline.

## DEC-126 - 2026-08-29 - accepted

**O `css:rebuild` regenera apenas o que foi editado ONLINE (BATCH-149).**

A tela `/perfil-usuario/` apareceu sem estilo depois do BATCH-148. Dois defeitos somados, ambos meus:

1. `regenerarFontesDeclaradas()` só lia `<id>.json` (metadado por recurso). O `perfil-usuario` não
   tem esse arquivo: as 15 páginas dele declaram `tailwind_sources` no MANIFESTO DO MÓDULO. A função
   devolvia lista vazia e a regeneração descartava as utilities montadas em PHP/JS.
2. Mesmo com as fontes lidas, o resultado (13.429 bytes) continuava menor que o do build offline
   (25.276), porque o `resources:sync` compila com o contexto completo do projeto.

**Decisões:**

1. **O escopo do `css:rebuild` é `user_modified = 1`**: o problema que o req-141 descreve existe SÓ
   quando o HTML do banco divergiu do HTML do disco. Para `user_modified = 0`, o build offline já
   compilou do MESMO HTML, com mais contexto. Regenerar ali não corrige nada e troca um CSS completo
   por um mais pobre. Medido: 17 de 1.446 recursos precisavam de regeneração; os outros 1.429 eram
   dano puro.

2. **`--todos` continua alcançando o acervo**, para auditoria e recuperação.

3. **As fontes declaradas são lidas também do manifesto do módulo**, mantendo o containment
   (`realpath` preso à raiz do gestor): a origem da declaração muda, a guarda não.

4. **A lição registrada**: uma etapa de pipeline que REESCREVE derivados precisa de escopo mínimo
   demonstrável. A minha reescrevia 1.446 registros para consertar 17, e o excesso era invisível —
   o comando reportava sucesso.

## DEC-127 - 2026-08-29 - accepted

**Assets locais também no layout administrativo Tailwind, com guarda de versão (BATCH-149).**

O inventário do BATCH-146 procurou `dist/semantic.min.css` e não viu
`dist/components/icon.min.css` — outro caminho do mesmo pacote, usado pelo layout Tailwind do gestor.
O `lucide` estava ao lado, também por CDN.

**Decisões:**

1. **`fomantic-icon` é entrada própria no registro**: o layout precisa só do componente de ícones, e
   carregar os 2,1 MB do Fomantic inteiro para desenhar ícone seria pior que o CDN. As fontes vão
   junto (DEC-123), com o relativo correto para `dist/components/` (`../themes/...`).

2. **Recurso HTML não chama PHP**, então o layout escreve o caminho com a versão dentro. O risco é a
   versão do registro e a do layout divergirem, produzindo 404 silencioso — exatamente a falha dos
   ícones. Por isso existe teste que compara as duas.

3. **Teste que exige o arquivo no disco para cada entrada do registro**: `assets_externos_url()` cai
   no CDN em silêncio quando o local falta; a suíte transforma esse silêncio em falha.

## DEC-128 - 2026-08-30 - accepted

**Dependências Tailwind de sistema: declarada falha alto, automática degrada em silêncio (BATCH-150).**

O modal de alerta (`interface_alerta()`) aparecia sem estilo na tela de login do Photon (`/photon/signin/`): botão com texto branco sobre fundo transparente, sem sombra e sem limite de largura (7 de 12 classes sem regra). O CSS do modal existia compilado em banco e disco (4.694 B), mas não pertencia à compilação daquela página. O modal é injetado dinamicamente em runtime, e a compilação por recurso dependia de declaração manual em `tailwind_dependencies` em cada página — uma lista de exceções que bastou falhar em `acessar-sistema` para quebrar a interface.

Ao transformar os três modais de sistema injetados em runtime (`interface-alerta-modal-tailwind`, `interface-carregamento-dimmer-tailwind`, `interface-confirmacao-exclusao-modal-tailwind`) em dependências automáticas de toda página Tailwind no compilador (`tailwind_recursos_dependencies()`), a compilação estrita abortou todo o build do Photon com erro fatal, pois o projeto local traz os componentes em `pt-br` e não em `en`.

**Decisões:**

1. **Modais de sistema injetados em runtime são dependência automática de toda página Tailwind**: nenhuma página precisa declarar manualmente os componentes que o próprio core pode injetar por função global (`interface_alerta()`, dimmers ou confirmações).
2. **Distinção de severidade entre dependência declarada e automática**:
   - **Dependência declarada** pelo desenvolvedor continua **falhando alto** com erro fatal: a ausência indica erro de digitação, dependência quebrada ou caminho incorreto no manifesto/metadado.
   - **Dependência automática** injetada pelo framework é marcada como `opcional: true` e **degrada em silêncio**: quem a inseriu foi o sistema e não o autor da página. Em ambientes/idiomas onde o componente ainda não existe ou não foi sincronizado (ex: ausência de variantes `en`), a compilação segue sem abortar a esteira.
3. **Guarda de sincronia na suíte de testes**: teste unitário compara o mapa de injeção em runtime de `interface_componentes_incluir()` com a lista de modais automáticos do compilador, impedindo que um novo modal de sistema nasça sem estilo no Tailwind.

## DEC-129 - 2026-10-03 - accepted

- Contexto: req-215 (parte do core da REQ-096 do `conn2flow-site`). Na arquitetura "painel no Central, execução no cliente", o painel precisa de efeitos que só existem no site do cliente.
- Decisão: o canal assinado ganha a ação `rotina`. O Central pede uma rotina por nome; o cliente só executa o que o manifesto da cópia de execução declarou em `routines`. Tabelas do core continuam fora do canal de banco: o painel do Central as usa para se desenhar.
- Decisão: cópia de execução (`scope: distributed-execution`) só age quando o módulo (ou um de `active_with`) está contratado no `.env` da instalação.
- Consequência: regra de negócio de cada efeito fica no projeto (no `conn2flow-site`, a biblioteca `site-local`); o core só transporta e confere.
