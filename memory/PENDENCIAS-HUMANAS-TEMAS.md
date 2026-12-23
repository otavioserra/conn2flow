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

Roteiro para o Engenheiro Chefe seguir no fim. Os lotes estão como homologados provisoriamente: nada aqui foi conferido por você. **Item novo desta frente entra neste arquivo.**

Lab desta frente: `https://v3.1-conn2flow.local/` (lá a Aparência já está ligada). Temas: **Original, Clássico, Claro e Escuro**. Onde o item diz "nos quatro temas", troque o tema e olhe a mesma tela. Largura normal e estreita (celular) quando fizer sentido.

## Conferir na tela

### Trocar o tema

- [ ] Menu do topo: escolher cada um dos quatro temas e recarregar. O tema escolhido continua. (REQ-373, 399, 400)
- [ ] `/perfil-usuario/`, aba Personalizações: trocar o tema ali. A tela muda e o menu do topo mostra a mesma escolha. (REQ-373, 399)
- [ ] Voltar ao **Original**: o painel fica como era antes dos temas. (REQ-373)

### Lista e diálogos

- [ ] `/admin-paginas/` nos quatro temas: tabela, busca, filtros, selos, botões e menu lateral legíveis. (REQ-389, 392, 420)
- [ ] Na mesma lista, pedir para excluir um registro de teste: o foco começa em **Cancelar**, o Tab não sai do diálogo, o Esc fecha sem excluir e o foco volta ao botão. (REQ-396 / BATCH-406)
- [ ] Na mesma lista em tela estreita, selecionar registros: ver se o botão "Excluir selecionados" passa da borda (já visto nos três primeiros temas). (BATCH-399)

### Formulário e validação

- [ ] `/admin-paginas/adicionar/` no Claro e no Escuro: campo em foco bem diferente do campo parado, no conteúdo e no menu lateral. (REQ-399, 420)
- [ ] Em `admin-paginas`, `admin-templates` e `publisher-pages`, ao adicionar e ao editar: enviar com o nome vazio (e, em páginas e publicador, com o caminho vazio). O envio para, o foco vai ao campo, aparece a mensagem e nada é gravado. (REQ-401 / BATCH-411)
- [ ] Nas mesmas telas, preencher certo e gravar: grava normalmente. Página antiga sem `/` no fim do caminho agora é barrada ao editar, com mensagem: ver se isso incomoda. (REQ-401)

- [ ] `/publisher-pages/adicionar/`, publicador com prefixo: apagar o nome deixa o caminho vazio e o envio é barrado; digitar `/` continua valendo. Em `/publisher/`, prefixo vazio grava vazio, não `/`. (polimento)

### Editor HTML e prévias

- [ ] `/admin-paginas/editar/` no Escuro: botões, painéis e a janela "Editar Elemento" seguem o tema; o conteúdo da página não muda de cor. Gravar e conferir a página publicada. (REQ-393 / BATCH-403)
- [ ] Prévias de modelo no Escuro (formulários, busca, galerias, menus, destaques, cookies), trocando o tema com a tela aberta: fundo branco e texto legível. (REQ-400)

### Dashboard e Lousa

- [ ] `/dashboard/` nos quatro temas: cartões e widgets legíveis; cartão com cor própria mantém a cor; cartão com imagem e sem cor mostra a imagem. (REQ-400, 418)
- [ ] No modo de edição do cartão com imagem, no Escuro: o contorno tracejado dá para ver? (calculado abaixo do ideal) (REQ-418)
- [ ] Na Lousa, com a sua conta: arrastar, redimensionar e girar cartões; recarregar e ver se ficou gravado. (REQ-367 / BATCH-377)
- [ ] Lousa numa página com a barra de edição do site: arrastar continua fluido. (REQ-367, ganho medido só em bancada)
- [ ] No Dashboard, abrir a janela de escolher imagem: segue o tema. (REQ-419)

### Barra de edição do site (Editbar)

- [ ] Uma página pública, logado, no Escuro: abrir os menus e os quatro painéis (adicionar, exibição, configurações, backups). Texto legível e sem retângulo branco cobrindo a página. (REQ-400, 416)
- [ ] Alterar algo pela barra e **salvar**: grava. (REQ-416)
- [ ] No Escuro, ao salvar: o aviso "Salvando página…" aparece escuro e legível; no Claro, igual a antes. (polimento)
- [ ] No celular, "Código da página": o ✕ aparece no canto do painel e fecha. (polimento)

### Janela de imagens

- [ ] No editor de páginas e no perfil, abrir o seletor de arquivos no Escuro: segue o tema; o botão de selecionar continua legível com o mouse em cima. (REQ-417, 419)

### Leitor de PDF e avisos

- [ ] Uma página com PDF: navegar pelas páginas com mouse e teclado; o botão sob o mouse fica visível e o PDF não muda de cor. Nenhuma tela do painel usa o leitor hoje. (REQ-395, 398)
- [ ] Aviso de manutenção e aviso de sessão expirada no painel, num tema escuro e num claro: seguem o tema, recebem o foco e o devolvem. (REQ-394, 396)

### Telas sem prova no Lab

- [ ] `/equipe/`, `/admin-plugins/editar/`, `/dashboard-pages/clonar/` e `/dashboard-pages/editar/` no Clássico e no Escuro: legíveis. (BATCH-402, 407)

### Forms

- [ ] `/forms/`, editar um formulário de teste: os tipos CPF, CNPJ, CPF/CNPJ, CEP, DNI/NIE e EIN estão no seletor, salvam e continuam após recarregar (português e inglês). (REQ-367)
- [ ] No formulário publicado: a máscara aparece ao digitar e ao colar; número inválido mostra o erro e não envia. (REQ-367)

### Avatar

- [ ] `/perfil-usuario/`: trocar a foto (galeria ou envio): muda no topo e na barra do site; sem foto e sem Gravatar aparece o ícone, sem erro no console. (REQ-371, 373)

### Cache depois de atualizar

- [ ] Depois de uma atualização do Core num site com projeto próprio: a mudança de JavaScript aparece com um recarregar comum, sem Ctrl+F5. (polimento)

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

- [ ] Na release, a Aparência vem ligada por padrão (`ADMIN_APPEARANCE_ENABLED`) ou continua desligada? (REQ-373)
- [ ] Quando fazer a release. A CI não foi executada nesta entrega, e um teste (`req373-ponte-utilities`) pode estourar o tempo em máquina lenta. (nota de consolidação, REQ-415)
- [ ] Equipe: corrigir o botão que mostra `#acao#` e a tela que não segue o tema? Precisa de requisição. (BATCH-407)

## Depois da união dos ramos

A confirmar com você: o Lab unificado. A mensagem ditada parece dizer `conn2flow.local`.

- [ ] Confirmar o Lab unificado. Até a união, não publicar o Core desta frente sozinho em `conn2flow.local` nem no distribuído: reverte o trabalho do Sistema ainda sem commit. (nota de consolidação)
- [ ] Unir com o Sistema, publicar no Lab unificado e repetir: cadastro, preferências do perfil, menu do topo e Dashboard. (parecer da REQ-373)
- [ ] No Lab unificado, abrir um módulo distribuído: carrega uma vez só. (REQ-371)
- [ ] No Lab unificado, conferir em `/admin-cron/` que as tarefas agendadas seguem rodando. (REQ-386)

## Passou para outra frente

- REQ-390 (recuperação das quatro tabelas sem idioma, BATCH-400): frente do **Sistema**, por sua decisão de 2026-12-23. As decisões pendentes estão no [BATCH-400](implementation/BATCH-400.md).
