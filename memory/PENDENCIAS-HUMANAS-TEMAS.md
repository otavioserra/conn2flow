---
id: "PENDENCIAS-HUMANAS-TEMAS"
title: "Pendências humanas — frente de Temas"
status: "waiting-human-check"
date: "2026-12-23"
author: "executor"
target_repo: "conn2flow"
summary_short: "Roteiro único, por tela, da conferência humana final da frente de Temas e do pacote pré-release."
---

# Pendências humanas — Temas

Roteiro para o Engenheiro Chefe seguir no fim. Os lotes estão como homologados provisoriamente: os itens marcados foram conferidos por você no v3.1 em 23/12/2026; os demais continuam abertos. **Item novo desta frente entra neste arquivo.**

> **Antes de conferir: basta recarregar a página.** Desde o deploy de 23/12/2026 (15:34), o v3.1 usa a versão nova dos arquivos JS e CSS do Core; não precisa de janela anônima nem de Ctrl+F5.

Lab desta frente: `https://v3.1-conn2flow.local/` (lá a Aparência já está ligada). Temas: **Original, Clássico, Claro e Escuro**. Onde o item diz "nos quatro temas", troque o tema e olhe a mesma tela. Largura normal e estreita (celular) quando fizer sentido.

## Conferir na tela

### Trocar o tema

- [x] Menu do topo: escolher cada um dos quatro temas e recarregar. O tema escolhido continua. (REQ-373, 399, 400)
- [x] `/perfil-usuario/`, aba Personalizações: trocar o tema ali. A tela muda e o menu do topo mostra a mesma escolha. (REQ-373, 399)
- [x] Voltar ao **Original**: o painel fica como era antes dos temas. (REQ-373)

### Lista e diálogos

- [x] `/admin-paginas/` nos quatro temas: tabela, busca, filtros, selos, botões e menu lateral legíveis. (REQ-389, 392, 420)
- [x] Na mesma lista, pedir para excluir um registro de teste: o foco começa em **Cancelar**, o Tab não sai do diálogo, o Esc fecha sem excluir e o foco volta ao botão. (REQ-396 / BATCH-406)
- [ ] Na mesma lista em tela estreita, selecionar registros: ver se o botão "Excluir selecionados" passa da borda (já visto nos três primeiros temas). (BATCH-399)

### Formulário e validação

- [x] `/admin-paginas/adicionar/` no Claro e no Escuro: campo em foco bem diferente do campo parado, no conteúdo e no menu lateral. (REQ-399, 420)
- [ ] Em `admin-paginas`, `admin-templates` e `publisher-pages`, ao adicionar e ao editar: enviar com o nome vazio (e, em páginas e publicador, com o caminho vazio). O envio para, o foco vai ao campo, aparece a mensagem e nada é gravado. (REQ-401 / BATCH-411)
- [ ] Nas mesmas telas, preencher certo e gravar: grava normalmente. Página antiga sem `/` no fim do caminho agora é barrada ao editar, com mensagem: ver se isso incomoda. (REQ-401)

- [ ] `/publisher-pages/adicionar/`, publicador com prefixo: apagar o nome deixa o caminho vazio e o envio é barrado; digitar `/` continua valendo. Em `/publisher/`, prefixo vazio grava vazio, não `/`. (polimento)

### Editor HTML e prévias

- [ ] `/admin-paginas/editar/` no Escuro: botões, painéis e a janela "Editar Elemento" seguem o tema; o conteúdo da página não muda de cor. Gravar e conferir a página publicada. (REQ-393 / BATCH-403)
- [ ] Prévias de modelo no Escuro (formulários, busca, galerias, menus, destaques, cookies), trocando o tema com a tela aberta: fundo branco e texto legível. (REQ-400)

### Dashboard e Lousa

- [x] `/dashboard/` nos quatro temas: cartões e widgets legíveis; cartão com cor própria mantém a cor; cartão com imagem e sem cor mostra a imagem. (REQ-400, 418)
- [ ] No modo de edição do cartão com imagem, no Escuro: o contorno tracejado dá para ver? (calculado abaixo do ideal) (REQ-418)
- [x] Na Lousa, com a sua conta: arrastar, redimensionar e girar cartões; recarregar e ver se ficou gravado. (REQ-367 / BATCH-377)
- [ ] Lousa numa página com a barra de edição do site: arrastar continua fluido. (REQ-367, ganho medido só em bancada)
- [x] No Dashboard, abrir a janela de escolher imagem: segue o tema. (REQ-419)

### Barra de edição do site (Editbar)

- [ ] Uma página pública, logado, no Escuro: abrir os menus e os quatro painéis (adicionar, exibição, configurações, backups). Texto legível e sem retângulo branco cobrindo a página. (REQ-400, 416)
- [ ] Alterar algo pela barra e **salvar**: grava. (REQ-416)
- [ ] No Escuro, ao salvar: o aviso "Salvando página…" aparece escuro e legível; no Claro, igual a antes. (polimento)
- [ ] No celular, "Código da página": o ✕ aparece no canto do painel e fecha. (polimento)

### Janela de imagens

- [x] No editor de páginas e no perfil, abrir o seletor de arquivos no Escuro: segue o tema; o botão de selecionar continua legível com o mouse em cima. (REQ-417, 419)

### Leitor de PDF e avisos

- [ ] Uma página com PDF: navegar pelas páginas com mouse e teclado; o botão sob o mouse fica visível e o PDF não muda de cor. Nenhuma tela do painel usa o leitor hoje. (REQ-395, 398)
- [ ] Aviso de manutenção e aviso de sessão expirada no painel, num tema escuro e num claro: seguem o tema, recebem o foco e o devolvem. (REQ-394, 396)

### Telas sem prova no Lab

- [x] `/equipe/` no Clássico e no Escuro: legível. (BATCH-402, 407)
- [ ] `/admin-plugins/editar/`, `/dashboard-pages/clonar/` e `/dashboard-pages/editar/` no Clássico e no Escuro: legíveis. (BATCH-402, 407)

### Forms

- [x] `/forms/`, editar um formulário de teste: os tipos CPF, CNPJ, CPF/CNPJ, CEP, DNI/NIE e EIN estão no seletor, salvam e continuam após recarregar (português e inglês). (REQ-367)
- [x] No formulário publicado: a máscara aparece ao digitar e ao colar; número inválido mostra o erro e não envia. (REQ-367)

### Avatar

- [x] `/perfil-usuario/`: trocar a foto (galeria ou envio): muda no topo e na barra do site; sem foto e sem Gravatar aparece o ícone, sem erro no console. (REQ-371, 373)

### Cartão "Dados cadastrais"

- [ ] `/perfil-usuario/`, aba **Dados pessoais**, no Escuro: os cantos de baixo do cartão "Dados cadastrais" fecham arredondados e a tabela não passa da borda. Já está no v3.1. (REQ-423)

### Perfil no celular

- [ ] No Lab v3.1, abrir `/perfil-usuario/`, aba **Dados pessoais**, no celular (393 px de largura ou menor) e arrastar a tela para os lados. A tela não anda para o lado, a foto fica acima do texto e os botões aparecem inteiros; o rótulo longo ocupa duas linhas. (REQ-423)

### Várias abas do painel

- [ ] Logo depois de entrar, abrir de 3 a 6 abas do painel de uma vez. Nenhum cartão fica com erro. (REQ-424)
- [ ] Repetir depois de mais de 3 horas sem usar o painel: nenhum cartão fica com erro. (REQ-424)

### Idioma em duas abas

- [ ] Abrir uma lista (por exemplo, categorias) em português numa aba e em inglês noutra. Voltar à primeira, mudar de página e buscar: ela continua em português. (REQ-424)
- [ ] Trocar o idioma de propósito pelo menu do topo e recarregar: a escolha nova continua valendo. (REQ-424)
- [ ] Com uma conta de administrador, conferir várias abas e idioma em **Usuários**, **Equipe**, **Categorias**, **Páginas** e nos cartões do **Dashboard**, que a conta de ensaio não alcança. (REQ-424)

### Cache depois de atualizar

- [ ] Depois de uma atualização do Core num site com projeto próprio: a mudança de JavaScript aparece com um recarregar comum, sem Ctrl+F5. (polimento)

## Onda 8 (REQ-428 e REQ-429)

Publicada no v3.1 em 24/12/2026 ([BATCH-438](implementation/BATCH-438.md) e [BATCH-439](implementation/BATCH-439.md)). No `.env` do Lab, `ADMIN_APPEARANCE_ENABLED=true` e `ACCESS_APPEARANCE_ENABLED=true` já estão ligados.

### Já provado por máquina (não precisa repetir)

- [x] Seletor no acesso público sem piscar, cookie `Secure` e `SameSite=Lax`, conta não passa para o visitante (Lab e Playwright).
- [x] Segundo fator com sessão real e QR igual ao do Original (só no ambiente local).
- [x] Fonte `.woff2` local entregue com 200 e ETag; endereço externo recusado.
- [x] Tamanho do texto e contraste nos quatro temas, 4 telas e 2 larguras, sem rolagem lateral; selo de versão de 6,07 a 9,83:1.
- [x] Rádios das listas com a cor de ação; nenhum erro de console ou HTTP.

### Só você pode olhar

**`/acessar-sistema/` (sem estar logado)**

- [ ] Alternar **Claro**, **Escuro** e **Original**: ver se o seletor agrada e se o logo do projeto aparece bem no Escuro. (REQ-428)
- [ ] Errar a senha no Escuro: a mensagem é legível.
- [ ] Entrar com e-mail e senha de uma conta real do Lab e sair: o login volta à escolha do visitante.
- [ ] Recuperação de senha e cadastro: mesma escolha, texto legível.

**Segundo fator**

- [ ] No Lab, no Escuro, ler o QR com o celular e concluir a entrada.

**`/perfil-usuario/` → Personalizações**

- [ ] Escolher 112% e 125% e ligar **Contraste elevado**: julgar se o tamanho e o reforço estão bons. (REQ-429)
- [ ] No celular de verdade, com 125%, a tela não anda para o lado.

**`/admin-paginas/` no Escuro**

- [ ] Os rádios usam a cor de ação do tema. (REQ-429)

### Ainda sem prova

- [ ] Captcha real e login social até o provedor. (REQ-428)
- [ ] Instalação em subpasta.
- [ ] Firefox, Safari, leitor de tela e espanhol.
- [ ] Limites conhecidos para você julgar: no Original, partes montadas por JavaScript não ganham contraste; algumas letras em px não crescem. Precisam de requisição?

### Decisões da Onda 8

- [ ] Fazer o push da branch `feat/req-428-429-temas-onda-8` (commits locais).
- [ ] Ligar ou não `ACCESS_APPEARANCE_ENABLED` fora do Lab (o padrão continua desligado).

## Onda 9 (REQ-430 e REQ-436)

**Publicada no v3.1 em 24/12/2026** ([BATCH-440](implementation/BATCH-440.md) e [BATCH-446](implementation/BATCH-446.md)): dois deploys, o 2º autorizado para corrigir o CSS de páginas publicadas. Será preciso entrar de novo no painel.

### Conferir na tela

**`/admin-environment/`, aba Temas**

- [ ] Escolher o **Tema padrão do painel** e o **Tema padrão do site**, salvar e recarregar: a escolha continua.
- [ ] Escolher **Visual do projeto (sem tema)** no site: a página pública volta ao visual do layout.
- [ ] Desligar e religar **Temas no painel**, **Temas nas telas de acesso** e **Temas no site público**: cada um vale sozinho e os avisos fazem sentido.

**Página pública, logado**

- [ ] Trocar o tema do painel para o Escuro: só a barra do site muda; a página continua com o tema do site.

**`/acessar-sistema/` no Escuro**

- [ ] O logo do projeto está legível, sem distorção; no Original nada mudou. (REQ-436)

### Sem prova

- [ ] Salvar pelo editor com a folha de estilo nova.
- [ ] Gravação e e-mail dos formulários (as provas não enviaram ao servidor).
- [ ] Página 403 com usuário real.
- [ ] Firefox, Safari, leitor de tela, aparelho físico e instalação em subpasta.
- [ ] Sitemap depois de ligar ou desligar um idioma (hoje não se refaz, [BL-162](backlog/temas/BL-162-sitemap-nao-refaz-ao-trocar-idioma.md)).

### Decisões da Onda 9

- [ ] Qual será o tema padrão do site no Lab.
- [ ] Push da branch `feat/req-430-431-temas-onda-9` (commits locais).
- [ ] União com a frente do Sistema; até lá, nada desta branch vai a `conn2flow.local` nem ao distribuído.

## Só você consegue

- [ ] iPhone físico: `/dashboard/` com os widgets preenchendo o cartão. (REQ-372 / BATCH-382)
- [ ] Safari (iPhone ou Mac): menus, foco, barra de edição e cartões no Escuro. Só foi testado no Chromium. (REQ-416 a 420)
- [ ] Firefox: foco visível, diálogos e barra de edição. (REQ-396, 416, 420)
- [ ] Leitor de tela (NVDA ou VoiceOver): diálogos de excluir e avisos são anunciados com nome. (REQ-394, 396)
- [ ] Celular Android: digitar CPF/CNPJ no formulário sem a máscara embaralhar o texto. (REQ-367)
- [ ] Imprimir uma tela do painel com o Escuro ligado, em impressora real. (REQ-400)
- [ ] Entrar com e-mail e senha numa conta real do Lab. (REQ-373)
- [ ] Pagamento embutido (`/subscription-checkout/payment/?inpage=1`), depois da REQ-270 do Site: a barra não aparece dentro do quadro e continua na página de fora. (REQ-372)

## Decisões

- [x] Número repetido, decidido: a REQ-423 / BATCH-433 da frente Core CLI, ainda não iniciada, será renumerada para REQ-426 / BATCH-436. A troca cabe àquela frente e ainda não foi feita. A REQ-423 de Temas, já em commits e testes, mantém o número.
- [ ] Na release, a Aparência vem ligada por padrão (`ADMIN_APPEARANCE_ENABLED`) ou continua desligada? (REQ-373)
- [ ] Quando fazer a release. A CI não foi executada nesta entrega, e um teste (`req373-ponte-utilities`) já estourou o prazo de 5 s (agora 30 s). (nota de consolidação, REQ-415)
- [ ] Com o texto do navegador a 150% numa tela de 320 px, o botão do usuário na barra do topo passa 16 px da borda (até 33 px no Linux). Já era assim antes da onda 6. Corrigir? Precisa de requisição. (REQ-423)
- [ ] Um formulário comum pode gravar a página no idioma trocado por outra aba (`admin-paginas.php:141`; lido no código, não executado). Corrigir? Precisa de requisição. (REQ-424)
- [x] Versão dos arquivos JS e CSS: decidido corrigir e **entregue** na união com o polimento. O `assets/asset-versions.json` do Lab agora junta as versões do Core e as do projeto, sem uma apagar a outra. (REQ-424, polimento)

## Depois da união dos ramos

A confirmar com você: o Lab unificado. A mensagem ditada parece dizer `conn2flow.local`.

- [ ] Confirmar o Lab unificado. Até a união, não publicar o Core desta frente sozinho em `conn2flow.local` nem no distribuído: reverte o trabalho do Sistema ainda sem commit. (nota de consolidação)
- [ ] Unir com o Sistema, publicar no Lab unificado e repetir: cadastro, preferências do perfil, menu do topo e Dashboard. (parecer da REQ-373)
- [ ] No Lab unificado, abrir um módulo distribuído: carrega uma vez só. (REQ-371)
- [ ] No Lab unificado, conferir em `/admin-cron/` que as tarefas agendadas seguem rodando. (REQ-386)
- [ ] Na união: a simulação de merge já acusa conflito, anterior à onda 6, em `perfil-usuario.json`, `perfil-usuario.min.js` e nos dois `perfil-usuario.precompiled.css` (pt-br e en). Regenerar os derivados em vez de unir à mão.

- [ ] ⚠️ **AO UNIR, TROCAR A CHAVE DA LISTA DE USUÁRIOS (o Git não avisa).** `gestor/modulos/usuarios/usuarios.php` (Sistema) precisa usar `interface_listar_sessao_chave()` em vez de montar a chave de sessão à mão, senão a lista de Usuários para com erro 503. Fazer a mesma troca em `tests/Fixtures/ContasPerfisReq380Processo.php`. Conferir: abrir **Usuários**, buscar e mudar de página em português e em inglês. (REQ-424)

## Passou para outra frente

- REQ-390 (recuperação das quatro tabelas sem idioma, BATCH-400): frente do **Sistema**, por sua decisão de 2026-12-23. As decisões pendentes estão no [BATCH-400](implementation/BATCH-400.md).
