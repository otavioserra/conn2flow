---
id: "PLAN-UI-TEMAS"
title: "Conn2Flow • Temas do painel e variantes de recursos"
status: "proposed"
date: "2026-12-17"
author: "architect"
target_repo: "conn2flow"
summary_short: "Plano de evolução compatível da UI 3.0, com piloto Clássico, quatro aparências e extensão opcional por projeto."
---

# PLAN-UI-TEMAS — Conn2Flow • Temas do painel e variantes de recursos

**R3 • 17/12/2026 • Temas e composição de recursos.** UI 3.1 é o nome de trabalho do contrato visual. Entrada em [REQ-373](req-373.md). Manter no Core apenas requisitos técnicos reutilizáveis e exemplos públicos ou fictícios, inclusive em prompts, evidências e índices.

## Experiência e prioridade

Verificar se usuários da geração anterior reconhecem o painel ao localizar um módulo, consultar uma lista e editar um registro. Registrar quais sinais visuais faltam. Se o problema for a posição de um comando, abrir uma decisão de navegação separada. Não trocar o comportamento de toda a aplicação para reproduzir uma cor.

| Opção | Família / tom | Resultado esperado |
| --- | --- | --- |
| Original (padrão) | Atual / misto | Mesmas medidas e cores atuais, lateral escura e área de trabalho clara |
| Clássico | Clássica / original | Menu branco, base cinza azulada, ações azuis, cartões definidos, divisores e hierarquia da 2.x |
| Claro | Atual / claro | Menu e área de trabalho claros, seleção visível por contraste, ícone e contorno |
| Escuro | Atual / escuro | Superfícies em camadas, texto claro, estados e foco calibrados, controles nativos coerentes |

“Misto” descreve a composição. Na interface basta “Original”. Um único seletor Aparência após Largura e antes de Idioma no menu da conta. Usar select nativo aprimorado por c2fControles, nomes traduzidos e indicação textual da escolha. Na aba Personalizações oferecer miniaturas do mesmo painel, prévia local, Aplicar, Cancelar e Restaurar original. A topbar aplica imediatamente. Não criar seis combinações nem gravar tema e tom separadamente. Um identificador aponta para a combinação suportada. A opção automática pode ser avaliada depois, sem alterar o padrão.

## Evidência do código

Leitura estática do Core em d153c723 com alterações locais. Comparar novamente na base de execução. Última tag local 2.x por versão, gestor-v2.10.13 (5b4348ab, 25/09/2026). A árvore já tinha os dois layouts. A atribuição em gestor/modulos/dashboard/dashboard.json distingue a página convencional da 3D.

- Na tag, gestor/resources/pt-br/layouts/layout-administrativo-do-gestor/ contém os controles de menu, a versão em segmento azul, fundo #F4F5FA, branco, divisores #dee2e6 e gradiente #2185d0 a #1678c2. Em gestor/modulos/dashboard/resources/pt-br/components/dashboard-cards/ aparecem cantos de 8px e texto #2c3e50. Extrair proporções e cores por função. Ajustar o azul de texto se o contraste exigir. Não importar seletores ui, JS, ícones ou animações da versão antiga.
- Hoje layout-administrativo-tailwind usa bg-slate-100, text-slate-800 e lateral bg-slate-900. admin-topbar-tailwind já inclui largura e idioma. gestor/assets/global/admin-tailwind.js controla abertura, largura e responsividade. Manter Lucide, foco, atalhos, transições, redução de movimento e DOM. Migrar dashboard-cards-tailwind, sem reativar dashboard-cards.
- gestor/assets/interface/controles.css já define --c2fc-acao, derivados, disponibilidade e tipografia. Inventariar os consumidores antes de criar tokens. As classes literais em HTML e as criadas por JS/PHP não mudam apenas redefinindo :root.
- gestor/bibliotecas/admin-topbar.php lê e grava largura diretamente. gestor/bibliotecas/usuario-preferencias.php já oferece catálogo, normalização, leitura, gravação e cache por usuário. gestor/modulos/perfil-usuario/perfil-usuario.php tem uma lista de chaves própria. Evitar uma segunda implementação da persistência. Conferir também os gravadores genéricos do dashboard.

## R3 • Identidade visual e propriedade do recurso

A R3 substitui a proibição ampla da R2. O contrato separa três decisões independentes.

| Decisão | Ferramenta | Responsável pela compatibilidade |
| --- | --- | --- |
| Aparência e marca | Recurso themes, valores públicos e regras próprias isoladas | Autor do tema |
| HTML, conteúdo, composição e layout | Sobrescrita pelo projeto no mesmo ID lógico ou recurso próprio | Projeto que escolheu a substituição |
| Operação, dados e comportamento | Módulo e hooks registrados | Autor do módulo e integrador |

Em gestor/resources/pt-br/pages.json, pagina-raiz-do-sistema atende / com layout-pagina-simples. Um projeto pode substituir HTML e layout sob o mesmo ID. A página inicial após login em gestor_perfil_pagina_inicial é outra funcionalidade. Trocar a aparência preserva a rota, o módulo e o HTML efetivo.

O recurso componentes já permite composição de HTML. Reutilizar gestor_componente para alterações parciais. Só estudar outro ponto de extensão se houver uma lacuna comprovada. Para uma tela radicalmente distinta, manter a substituição completa. Não obrigar uma rota ou módulo adicional. O projeto assume manutenção dos contratos afetados quando a base evolui. Guardas independentes e novas formas de resolver HTML são estudos posteriores. Não editar o arquivo original do Core para personalizar um projeto.

O Core mantém comportamento, acessibilidade, estrutura responsiva e os pontos públicos de aparência. Temas de projeto, Original e Clássico usam o mesmo mecanismo. Um tema pode definir valores e regras próprias com prefixo e escopo do tema ou módulo para elementos próprios. Uma extensão desconhecida não ganha significado no Core. A ausência do consumidor não quebra o restante do tema. Em componentes compartilhados usar somente pontos públicos. Evitar regras globais, disputa de especificidade e substituição de CSS do Core. Uma lacuna compartilhada vira proposta genérica. Não bloquear ou retirar recursos legados.

### Tipo de recurso escolhido para o piloto

Usar diretamente themes como semente dinâmica versionada. Não representar o tema por componente fictício. A autoria abaixo é proposta de contrato compatível com o leitor de arquivos por ID.

~~~text
gestor/resources/
  themes/
    themes.json
    original/original.css
    classic/classic.css
  pt-br/themes/
    themes.json
    classic/classic.css
  en/themes/
    themes.json
~~~

Somente a raiz é necessária para um tema universal. Cada pasta de idioma é opcional. Repetir apenas os campos ou arquivos específicos. Um tema exclusivo de um idioma é válido se completo e explicitamente restrito àquele idioma. As mensagens da interface continuam em variables.json. Manter identidade, proprietário, contexto, ID, idioma e versão no contrato de resolução. Nunca combinar registros de proprietários diferentes por coincidência de nome.

1. Registrar a base e a parcela por idioma como fontes declarativas no Sistema de Recursos. Em gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php, o laço language_agnostic escolhe raiz **ou** idiomas por configuração. caminhoMetadadosDinamicos e processarRegistroDinamico tratam metadata_file e file:css. Não presumir que uma declaração percorra os dois escopos. Provar a alternativa de dois conjuntos declarativos, base e variações locais, com chaves naturais distintas, ou composição equivalente comprovada. Ver tables_config.json. Para futuros projetos verificar project_tables_config.json e ausência de semente. Sem SQL avulso ou cópia de pastas.
2. A escolha pessoal salva o identificador estável. Resolver autorização, projeto, contexto e idioma no servidor. Materializar somente a base permitida e a parcela correspondente ao idioma efetivo. Valores locais explícitos prevalecem sobre a base. Sem variação, manter a base. Sem base e fora do idioma exclusivo, aplicar padrão permitido do projeto e depois Original. Não regravar a escolha. Mudança de idioma não herda a variação anterior. Estilos globais sem idioma não são replicados manualmente.
3. Versionar a semente, gerar os Data.json, sincronizar SQL respeitando project e user_modified. Conferir se o checksum cobre IDs, conteúdo e ativos pertinentes e se uma mudança local invalida a combinação correta. Incluir identidade, revisão das duas fontes, idioma e contexto no cache. Verificar que o CSS entra realmente na entrega do documento e que o Tailwind conhece as dependências. Sem leitura de pastas na requisição.
4. Provar com fixture uma base global, uma variação em pt-br, ausência em en e um tema exclusivo de en. Alternar pt-br → en → pt-br. Comparar classes, propriedades computadas, escopo, persistência e fallback. A fixture pode testar valores exclusivos de marca sem expô-los em outras telas. Nenhum projeto real é modificado no piloto.

### Como provar e localizar regressões

A função gestor_css_procedencia_assinatura em gestor/bibliotecas/gestor.php já trata CSS derivado como dependente da base e do compilador. O script ai-workspace/en/scripts/projects/deploy-project-v2.sh continua com aviso se update-resource-data.sh estiver ausente e aborta se o script existir e falhar. Não inferir falha de produção pela leitura do fonte.

| Verificação | Evidência e interpretação |
| --- | --- |
| Origem e pacote | Caminho, proprietário, tipo, idioma, módulo, ID e hash dos arquivos do Core antes/depois. Distinguir personalização intencional de HTML, escrita indevida por tema e substituição física de arquivo |
| SQL | Comparar autoria html/css, project, user_modified e identidade. Separar alterações de autoria de regeneração esperada de css_precompiled e css_compiled |
| Compilação | Verificar assinatura, baseline, versões, dependências e cache. Bloquear aprovação do tema se a compilação falhou ou os derivados não correspondem |
| Navegador | Medir regras vencedoras, estilos computados, dimensões e screenshots. Se a autoria está íntegra e a regra errada vence, investigar a cascata |
| Retorno | Core limpo → tema ativo → Original → nova sincronização. Repetir com cache frio e quente e conferir que o Core e outro projeto permanecem independentes |

Cada tema deve testar contra a versão do Core em uso e, antes de atualizar, contra a candidata. Registrar par de versões, contrato, páginas, estados, diferenças e reversão. O piloto começa com fixture externa local na mesma versão. A automação de matriz entre releases é posterior. Reprovar incompatibilidade em vez de publicar ajuste silencioso. A aprovação visual é humana.

## Contrato de apresentação

1. Resolver na composição do documento o contexto admin, acesso, público ou embed. Aceitar apenas perfis cadastrados e habilitados naquele contexto. Preferência válida do usuário autenticado prevalece sobre padrão permitido do projeto e depois Original. Ausência, chave antiga, banco indisponível ou recurso desabilitado preservam renderização segura. Não reescrever preferências na leitura.
2. Renderizar data-c2f-appearance no html antes do CSS, com escopo explícito do documento. Exemplo de IDs estáveis propostos, original, classic, light e dark. Ausência de atributo mantém a UI atual. Não alterar o framework_css. Diálogos e menus montados no body devem herdar o valor. Editbar em página pública usa escopo próprio. Conteúdo autoral, editor, impressão e e-mail permanecem independentes.
3. Estender --c2fc-* com papéis de fundo, superfície, lateral, texto, texto secundário, borda, seleção, campo, foco, sobreposição, sombra e raio. Manter tokens de ação compatíveis, estados de erro/sucesso independentes e marca preservada. Consumir em classes estáticas Tailwind com var() ou estilos c2fc compartilhados. Exemplo proposto, bg-[var(--c2fc-superficie)]. Evitar classes concatenadas, inversão global, substituição indiscriminada de slate e !important. Medir a cascata real com o CSS compilado e personalizações de projeto.
4. Fontes separadas por tema, compiláveis em uma folha versionada com seletores isolados para os perfis habilitados. Troca local por atributo sem baixar HTML ou recompilar. Em mudança rápida serializar a gravação, reverter ao último valor confirmado em erro, anunciar falha e manter foco. Na navegação seguinte o servidor decide. Não colocar resposta personalizada em cache público. Registrar bytes e requisições antes/depois.
5. Iframes são documentos independentes. Para os próprios, resolver também no servidor quando possível. No canal existente de gestor/assets/global/distributed-frame.js negociar suporte no ready e reenviar na troca. Mensagem versionada leva somente o ID permitido. Validar origem exata, janela, tipo e valor nos dois lados, sem curinga. Sem suporte, manter padrão local. Não enviar para terceiros, login externo ou pagamento.
6. No acesso público, gestor/modulos/perfil-usuario/perfil-usuario.json liga acessar-sistema a layout-pagina-sem-permissao-tailwind. Propor controle sol/lua com nome acessível e opção Original. Persistência anônima opcional em cookie próprio de valor enumerado, restrito ao site, com expiração e estratégia de cache explícitas. Preferência autenticada nunca é copiada para visitante ao sair. Site institucional e portal aderem separadamente.

## Dados, recursos e migração

A migration 20261004140000_create_usuarios_preferencias_table.php define chave de 100 caracteres, valor textual e índice único por id_usuarios e chave. Propor admin_appearance no catálogo e uma gravação por escolha explícita. Confirmar schema e escopo de usuário na instalação alvo, inclusive se projetos compartilham conta. Sem migração para a preferência pessoal, sem backfill e sem seed de escolha pessoal. Para o catálogo de temas avaliar armazenamento SQL e migração aditiva separadamente no primeiro checkpoint. Se a tabela faltar, renderizar Original e sinalizar indisponibilidade ao salvar. Se houver colisão de projetos, revisar o escopo antes da gravação.

A autoria continua em gestor/resources e gestor/modulos/<id>/resources, na raiz ou por idioma conforme o tipo. Ver resources.map.php e tables_config.json. Compilar os fontes pelo pipeline para os *Data.json e sincronizar com SQL. Conferir HTML/CSS no banco, procedência, idioma e proteção project/user_modified. Não ler pastas de temas em cada requisição. Versionar também CSS/JS estáticos e suas referências. Variáveis traduzem nomes e mensagens. Cores ficam em CSS, sem uma linha SQL por cor.

### Alternativas para HTML • estudo posterior

O [BL-099](../../backlog/temas/BL-099-variantes.md) avalia um filtro registrado pelo módulo para selecionar um componente ou região por ID autorizado. Não alterar a resolução atual de páginas nesta rodada. Para substituição integral manter a mesma chave lógica na camada do projeto. Reutilizar versão e checksum já existentes por recurso. Como extensão futura, guardar a revisão de origem da qual a personalização partiu e comparar base anterior, nova base e projeto no upgrade. Avisar o mantenedor sobre novos campos, slots, eventos, permissões ou dependências. Não mesclar automaticamente. [Guardas independentes](../../backlog/temas/evolucao/BL-102-guardas.md) são pesquisa futura.

## Sequência técnica do Core

| Etapa | Entrega | Condição de saída |
| --- | --- | --- |
| 1 | REQ-373 R3 | Original e Clássico no Lab, com prova de isolamento e preservação de HTML personalizado |
| 2 | BL-096 e BL-100 | Cobertura do Clássico e galeria de componentes |
| 3 | BL-097 | Claro e Escuro validados nas mesmas superfícies |
| 4 | BL-098 | Acesso público com adesão explícita |
| 5 | BL-099 e [BL-101](../../backlog/temas/BL-101-temas.md) | Extensões opcionais e validação recorrente de compatibilidade |

A [medição em Python](inventario.md) orienta o piloto. A [fila técnica](../../backlog/temas/evolucao/index.md) registra trabalhos posteriores. Apenas a primeira etapa integra a REQ-373.

Em 21/12 o operador solicitou a [onda 2](onda-2.md) em acionamento único com checkpoints. Após a sequência, retornar ao Master com base, evidências e pendências. Demais propostas aguardam promoção independente.

A variante estrutural é condicional e pode ser antecipada se o piloto provar necessidade. Não bloquear a entrega visual por essa extensão. Desativar o recurso e servir Original reverte a exposição sem apagar preferências. Registrar diffs, telas pendentes e aceite humano por onda. Nenhuma evidência visual, consulta a banco vivo ou medição de desempenho foi produzida nesta etapa de planejamento.
