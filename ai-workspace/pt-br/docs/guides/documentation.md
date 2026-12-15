---
title: "Como escrever e publicar a documentação"
description: "Conheça a estrutura da documentação bilíngue do Conn2Flow, o frontmatter obrigatório, a auditoria contra o código e o processo de publicação no site."
section: guides
order: 90
sources:
  - cli/src/Support/Docs
  - cli/src/Commands/DocsAuditCommand.php
  - cli/src/Commands/DocsExtractCommand.php
  - cli/src/Commands/DocsBuildCommand.php
verified_at: 8a228ba4
---

# Como escrever e publicar a documentação

Neste guia, você vai aprender como a documentação oficial do Conn2Flow é organizada, escrita, auditada contra o código-fonte e publicada no site público (`/docs/`).

A documentação tem **uma única fonte de verdade**: os arquivos Markdown em `ai-workspace/<idioma>/docs/`, no repositório do Core. O site público é gerado automaticamente a partir deles — nada é escrito nem mantido direto pelo painel administrativo.

A regra fundamental é simples: **o código é a autoridade**. Uma página só é considerada válida quando foi conferida contra o código-fonte real, e o commit dessa conferência fica registrado no cabeçalho do próprio arquivo.

## Onde cada documento mora

Toda a documentação segue a mesma árvore de diretórios para `pt-br` e `en`:

```
ai-workspace/<idioma>/docs/
├── index.md          página inicial das docs
├── guides/           passo a passo orientado a tarefas
├── concepts/         como o sistema funciona e por quê
├── reference/
│   ├── libraries/    uma doc por gestor/bibliotecas/<nome>.php
│   ├── modules/      uma doc por gestor/modulos/<id>/
│   ├── api/  cli/  hooks/
└── whats-new/        novidades por versão
```

Algumas regras de organização garantem que o build e a navegação multilíngue funcionem sem atrito:

- **Caminhos idênticos nos dois idiomas:** `pt-br/docs/guides/x.md` precisa ter o par exato `en/docs/guides/x.md`. É esse espelhamento que vincula as traduções e define a URL pública (`/docs/guides/x/`).
- **Escrita simultânea:** redija as duas versões na mesma passagem, com o contexto técnico fresco na cabeça — não deixe para "traduzir depois".
- **Arquivos legados:** arquivos com nome em MAIÚSCULAS na raiz de `docs/` são acervo legado. Ao migrar um assunto para a árvore acima, remova o arquivo legado correspondente.

## Frontmatter obrigatório

Cada arquivo Markdown abre com um bloco YAML entre `---`. O exemplo abaixo mostra todos os campos suportados e o papel de cada um:

```yaml
---
title: "Biblioteca modelo.php"
description: "Uma frase: aparece nos índices, no compartilhamento e no llms.txt."
section: reference          # guides | concepts | reference | whats-new (igual à pasta)
order: 20                   # posição no menu (padrão 100)
visibility: public          # public (padrão) | restricted (reservado)
label: "Modelos HTML"       # opcional: rótulo curto no menu (bibliotecas)
module: menus               # opcional: id do módulo documentado
sources:                    # obrigatório em reference/: o código que a doc descreve
  - gestor/bibliotecas/modelo.php
verified_at: 86350986
---
```

Os campos `sources` e `verified_at` tornam a defasagem mensurável: sempre que um arquivo listado em `sources` é modificado após o commit de `verified_at`, a página sobe automaticamente no ranking de prioridades do `docs:audit`.

No menu lateral gerado pelo `docs:build`:
- Docs de módulos usam o **nome do módulo** registrado na tabela `modulos` (`nome` em `gestor/db/data/ModulosData.json`, no idioma da doc).
- As demais páginas usam `label` ou, na ausência dele, `title`.
- Páginas de bibliotecas e módulos exibem no topo o caminho do código a partir da raiz do Gestor (`bibliotecas/<lib>.php`, `modulos/<id>/`).

### Seletor de perfil do leitor (`index.md`)

A página inicial das docs pode oferecer um seletor de perfil: o leitor escolhe uma trilha e a página passa a mostrá-la primeiro, em destaque. Para ligar o seletor, o `index.md` raiz associa cada perfil a um título `###` da própria página:

```yaml
profile_business: negocios-e-operacao
profile_agencies: agencias-e-criadores
profile_developers: desenvolvedores-e-arquitetos
```

O valor é a âncora do título (o texto em minúsculas, sem acento, com hífens). O rótulo do botão é o texto do título, e os primeiros links da trilha (até cinco) viram os atalhos recomendados exibidos nas demais páginas. Com menos de dois perfis válidos, o seletor não aparece; uma âncora que não existe gera aviso no build.

Na página publicada, a escolha fica no `localStorage` do navegador. Nenhuma página fica escondida: sem JavaScript, a página inicial aparece exatamente como o Markdown a escreveu, e todas as páginas continuam acessíveis pela URL direta.

## Fluxo recomendado para escrever uma página

1. **Leia o código antes de qualquer texto antigo.** Em bibliotecas, leia o arquivo inteiro, procure os chamadores (`grep -rn "nome_da_funcao(" gestor`) e revise os testes. Em módulos, leia `<id>.php`, `<id>.json`, o JS, o widget (`<id>.widget.php`), os `resources/` (páginas, templates e `ai_modes`), as migrations e os hooks.
2. **Descreva o comportamento real**, inclusive detalhes inesperados: diferenciação de maiúsculas/minúsculas, substituição apenas na primeira ocorrência, valores padrão e o que acontece quando um parâmetro falta. Se o código contradisser o próprio docblock, documente o comportamento do código e sinalize a divergência.
3. **Registre o que é legado.** Funções sem chamadores, chamadas a recursos inexistentes e opções inativas são informações valiosas para quem mantém o sistema.
4. **Inclua exemplos reais** extraídos do próprio Core sempre que existirem.
5. **Atualize o rastro de auditoria:** preencha `sources` e registre o commit atual em `verified_at` (obtido com `git rev-parse --short HEAD`).

Para chamar a atenção do leitor no site, use os blocos de alerta padrão do Markdown (convertidos em caixas coloridas no build):

```markdown
> [!NOTE]
> Informação complementar.

> [!TIP]
> Atalho ou boa prática.

> [!IMPORTANT]
> Algo que muda o resultado.

> [!WARNING]
> Risco de erro.

> [!CAUTION]
> Risco de segurança ou perda de dados.
```

Links internos entre páginas devem ser sempre **relativos ao arquivo `.md`** (por exemplo, `../modules/menus.md`). O `docs:build` traduz esses caminhos para as URLs finais do site e **interrompe o build com erro** se o arquivo de destino não existir.

## Blocos de referência extraídos do código

As páginas em `reference/libraries/` terminam com um bloco gerado automaticamente a partir das assinaturas PHP:

```markdown
<!-- c2f:extract:start -->
…lista de funções com assinatura e linha…
<!-- c2f:extract:end -->
```

Use a CLI para manter esses blocos sempre sincronizados:

- `php cli/c2f.php docs:extract modelo` — regenera o bloco da biblioteca `modelo.php` nos dois idiomas.
- `php cli/c2f.php docs:extract --all --check` — verifica todos os arquivos e falha se algum bloco estiver desatualizado.
- `php cli/c2f.php docs:extract 2fa --create` — cria o esqueleto inicial da doc para uma biblioteca ainda sem documentação.

Nunca edite manualmente o conteúdo dentro dos marcadores `c2f:extract`. Todo o texto fora do bloco é autoral, e a auditoria avisa caso alguma função presente no código não esteja explicada no texto.

## Auditoria contínua: `docs:audit`

Para descobrir quais páginas estão desatualizadas, com links quebrados ou sem par de idioma, execute o comando de auditoria conforme a necessidade:

```bash
php cli/c2f.php docs:audit            # ranking (30 primeiros)
php cli/c2f.php docs:audit --limit=0  # lista completa
php cli/c2f.php docs:audit --json     # saída estruturada para ferramentas
php cli/c2f.php docs:audit --strict   # retorna exit 1 se houver erro (ideal para CI)
```

O ranking pontua **10 pontos por erro** e **3 pontos por aviso**, verificando automaticamente:
- validade do frontmatter;
- existência do par de idioma;
- caminhos de `sources` inexistentes;
- fontes modificadas depois do `verified_at`;
- links relativos quebrados;
- blocos extraídos desatualizados;
- funções sem explicação no texto;
- bibliotecas e módulos ainda sem documentação.

Na rotina de manutenção da documentação:

1. Rode `docs:audit` e selecione os itens do topo do ranking.
2. Leia o código-fonte de cada item e atualize os dois idiomas.
3. Rode `docs:extract --all` e `docs:audit` novamente até o item sair do ranking.
4. Gere o site localmente com `docs:build` e confira o resultado visual no navegador.

## Publicação no site: `docs:build`

Para transformar o Markdown em recursos do projeto e pré-visualizar o resultado sem gravar nada antes da hora, rode primeiro com `--dry-run` e depois execute a geração real:

```bash
php cli/c2f.php docs:build --project=conn2flow-site-local --dry-run
php cli/c2f.php docs:build --project=conn2flow-site-local
```

Entenda como o `docs:build` trabalha nos bastidores:

- **Configuração:** lê a chave `docs` do manifesto do módulo `documentation` do projeto (`gestor/modulos/documentation/documentation.json`) ou, se ele não existir, recorre a `gestor/docs.config.json`. Essa configuração define idiomas, caminho base, layout, qual publisher recebe cada seção e o ID do menu lateral. Quando o módulo existe, as páginas geradas pertencem a ele, os templates `docs-article` e `docs-sidebar` são procurados primeiro nos recursos do módulo e cada execução grava `documentation.status.json` na pasta do módulo (exibido no painel). A regeneração acontece sempre pela CLI, em ambiente de desenvolvimento.
- **Saída gerada:** o Markdown vira HTML com classes Tailwind e é gravado como **recursos do sistema** do projeto: publicações (`publisher_pages`), páginas com `publisher_id`, o menu da barra lateral e o arquivo `llms.txt`.
- **Sincronização local e produção:** após gerar os recursos, rode `project:update-all` para sincronizar o banco e reconstruir o CSS no ambiente **local**. O deploy para produção é sempre acionado pelo operador.

### Publicação da memória de engenharia do Core (seção `sdd`)

A seção é opcional e fica desligada por padrão. Quando a configuração define `"sdd": {"enabled": true}`, o mesmo build inclui os documentos públicos da memória de engenharia do Core (`memory/`, ou `sdd/` em repositórios antigos) em `/docs/mdd/` (o segmento muda com `sdd.slug`), sob o publisher configurado para a seção `sdd`. Os ids das páginas continuam `docs-sdd-*`. Essa fonte é publicada apenas em `pt-br` e deriva título, descrição (em texto puro, sem marcação Markdown) e ordem diretamente do conteúdo, sem frontmatter.

O subdiretório `archive/` de cada pasta aparece como um subgrupo "Arquivo" no final do menu da pasta; `backlog/`, as memórias de engenharia e os índices derivados são ignorados. Antes de gravar páginas e `llms.txt`, o build sanitiza caminhos locais, IPs, e-mails, hosts e nomes privados — arquivos contendo credenciais ou chaves são excluídos automaticamente com aviso no relatório. Revise sempre os avisos do `--dry-run` antes de publicar.

Desligar a seção (`"enabled": false`, ou remover a chave) faz o build parar de gerar e de atualizar as páginas `docs-sdd*`, mas **não as retira**: as pastas, as entradas em `pages.json` e `publisher-pages.json` e o grupo da seção no menu lateral ficam como estão. Retirar essas páginas é uma decisão separada, tomada pelo operador.

O grupo da seção no menu lateral tem uma chave própria, `sdd.keep_menu` (padrão `true`). Enquanto `sdd.enabled` decide se as páginas `docs-sdd*` são geradas, `"keep_menu": false` só tira o grupo "MDD" do menu `docs-sidebar` gerado, com a seção ligada ou desligada. As páginas continuam publicadas e acessíveis pelo endereço; nenhuma é retirada por essa chave.

> [!IMPORTANT]
> O `docs:build` sobrescreve todas as páginas de documentação a cada execução e retira as páginas `docs*` cujo Markdown deixou de existir (exceto as da seção `sdd` desligada). Qualquer edição feita diretamente pelo painel administrativo será perdida — faça correções sempre nos arquivos Markdown e confira a lista do `--dry-run` antes de gravar.

## Veja também

- [Biblioteca modelo.php](../reference/libraries/modelo.md): exemplo completo de referência de biblioteca.
- [Módulo menus](../reference/modules/menus.md): exemplo completo de documentação de módulo.
