# REQ-397: amostra por componente da Onda 4

Um exemplar por família. Colunas de tema em toda linha: recurso desligado, Original, Clássico, Claro, Escuro e projeto fictício (`ficticio:marca`). Idiomas pt-br e en; 1440 e 393 px, salvo indicação. Limites: texto 4,5:1, controle 3:1, rolagem lateral 0. Divergência numa linha abre a família inteira.

Onde: **M** = montagem local (PHP e arquivos do repositório, sem banco); **L** = Lab, indisponível nesta onda: nenhuma conta de teste é utilizável sem escrita de credencial. Vale a montagem. "Desligado" em M é o atributo ausente no navegador, não a flag do servidor.

| Família | Rota ou montagem | Caso comum | Interação | Exceção de isolamento | Suíte |
| --- | --- | --- | --- | --- | --- |
| Shell e topbar | M galeria, amostra; L `/dashboard/` | menu e barra em repouso | gaveta em 393, paleta (Ctrl K), menu do usuário | logotipo do projeto mantém as cores | req388, req389 |
| Perfil | M `perfil-usuario`; L `/perfil-usuario/` | dados da conta | abas segurança, sessões, tokens; escolha do tema sem salvar | miniaturas de aparência mostram o próprio tema | req389 |
| Lista | M `dashboard-pages/` | duas linhas, ativa e inativa | hover da linha | nenhuma | req397-amostra |
| Formulário | M `dashboard-pages/editar`, `clonar`, `admin-plugins/editar` | campos preenchidos | foco, erro de validação, campo desabilitado | HTML do autor no campo não muda | req397-amostra, req388 (estados) |
| Switch | M `dashboard-pages/editar`, galeria | ligado e desligado | foco e desabilitado | nenhuma | req397-amostra, req388 |
| Select | M `admin-plugins/`, `dashboard-pages/editar` | fechado | lista aberta, setas, Escape | nenhuma | req397-amostra, req388 |
| Abas | M `equipe` | Membros | Perfis; em 393 com três ou mais, seletor compacto | nenhuma | req397-amostra, req388 |
| Tabela | M `equipe` | duas pessoas, selos de situação | formulário de membro aberto | nenhuma | req397-amostra |
| Busca | M `admin-plugins/` | campo vazio | sem resultado, com a cena vazia | desenho da cena vazia | req397-amostra |
| Menus flutuantes | M galeria | fechado | aberto, setas, Escape, volta do foco | nenhuma | req388 |
| Alerta | M galeria e tela real | aviso, sucesso, erro | Escape, foco preso e devolvido | página pública sem tema | req388, req396 |
| Exclusão | M `admin-plugins/` e `dashboard-pages/editar` | diálogo aberto | Cancelar em foco, Escape, volta à linha | nenhuma; nunca confirmar | req397-amostra, req396 |
| Manutenção | M resposta 503 simulada | aviso aberto | teclado, fim automático, iframe | página pública e página de fora do iframe | req394, req396 |
| Cartões | M galeria, `dashboard` | cartões do painel | hover | nenhuma | req388, req389 |
| Widget e lousa | M `dashboard` | grade de widgets | edição, redimensionar, configurar | conteúdo do iframe do widget não muda | req389 |
| Editor | M `dashboard-pages/editar`, editor HTML | visualização | abas IA e código, editor visual, novo prompt | prévia do autor | req397-amostra, req393 |
| Prévia do autor | M editor HTML | página do autor no iframe | seleção de elemento, painel lateral | cores e bytes do conteúdo iguais em todo tema | req393 |
| QR | **sem montagem**: `perfil-usuario`, aba segurança, com 2FA em ativação (`#seg-2fa-qr`) | código sobre a caixa clara | nenhuma: ativar grava | módulos pretos sobre branco em todo tema | **falta**: a biblioteca vem de CDN e a montagem da REQ-389 não abre esse estado |
| PDF | M leitor com PDF.js local | barra e página | página, zoom, teclado, arquivo inválido | pixels do canvas e bytes do download iguais | req395, req398 |

Zoom de 200%: 720x450 com densidade 2 é **emulação** (req388, req393, req394, req395). Zoom real do navegador só em conferência manual, em uma rota por módulo afetado.

**O que `req397-amostra` não exercita:** hover, foco, campo desabilitado, erro de validação e zoom. Nas linhas em que a tabela os pede para esta suíte, eles ficam para as REQ-399 e REQ-400.

## Como rodar

Cada tema em blocos sequenciais, com `--reporter=line --workers=2 --output=<temporária>`:

    npx playwright test tests/E2E/req397-amostra.spec.js
    npx playwright test tests/E2E/req388-galeria.spec.js tests/E2E/req393-editor-html.spec.js tests/E2E/req394-avisos.spec.js
    npx playwright test tests/E2E/req395-leitor-pdf.spec.js tests/E2E/req396-foco-dialogos.spec.js tests/E2E/req398-leitor-pdf.spec.js
    C2F_TELA_COMPLETA=1 npx playwright test tests/E2E/req389-area-tema.spec.js

`req397-amostra` descobre os temas pela pasta `gestor/resources/themes`: Claro e Escuro entram sem mudar o arquivo. As outras suítes têm a lista de temas escrita nelas e precisam receber `light` e `dark` (ou o id adotado) nas REQ-399 e REQ-400; sem isso passam sem medir o tema novo.
