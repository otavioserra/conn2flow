---
id: "BL-091"
title: "Avatar de Usuário Nativo (Perfil Dados Pessoais com Seletor de Arquivos UI 3.0 + Gravatar/Fallback + Topbar Admin e Editbar)"
status: "PROMOTED"
date: "2026-12-16"
author: "architect"
target_repo: "conn2flow"
summary_short: "Adiciona suporte nativo a avatar de usuário no Core: persistência em usuarios, seleção via widget de arquivos UI 3.0 em /perfil-usuario/ (Dados Pessoais), suporte opcional/fallback a Gravatar e exibição automática na Topbar do Admin e na Editbar."
summary_medium: "Hoje a tabela usuarios não armazena avatar, /perfil-usuario/ (Dados Pessoais) não permite escolher foto e a Topbar do Admin (admin-topbar-tailwind) exibe apenas um ícone genérico de pessoa.\nPropõe campo(s) de avatar no Core com helper canônico reutilizável por Core e projetos (ex.: conn2flow-site BL-097), seleção pela galeria de arquivos UI 3.0, opção/fallback de Gravatar e atualização automática na Topbar do Admin e no dropdown de usuário da Editbar."
---

# BL-091 — Avatar de Usuário Nativo (Dados Pessoais + Seletor de Arquivos UI 3.0 + Gravatar + Topbar Admin & Editbar)

- **Status:** `PROMOTED` → [REQ-364](../human-requests/req-364.md) (`BATCH-374`, em conjunto com [BL-092](BL-092-perfil-usuario-aba-personalizacoes-toggle-editbar-e-preferencias.md)). Decisões humanas fechadas em 2026-12-16: Opção A para Gravatar (automático como fallback + toggle + remoção a qualquer momento) e Opção A para usuários sem permissão em `admin-arquivos` (upload direto seguro via GD).
- **Prioridade:** **P2 — Experiência do Usuário & Identidade Visual**
- **Repositório Alvo:** `conn2flow` (`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`)
- **Par no Site:** `conn2flow-site` [BL-097](file:///C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-site/memory/backlog/BL-097-logins-header-alinhamento-seta-e-avatar-usuario.md)
- **Data:** 2026-12-16

---

## 1. Citação Literal do Engenheiro Chefe Humano

> "Aproveitando também, já que estamos mexendo nisso daí, eh acho importante também a gente lá no dados pessoais, etc, tal, acho que a gente já poderia colocar uma imagenzinha que o cara seleciona da galeria, né, de de de arquivo da do arquivos, né? A gente tem o widget aí de selecionar arquivo, né, de imagem, você pode achar ele dentro do catálogo dos 3D, se você encontrar aí, referência essa. E aí colocar o avatar, né? Eh, tanto no menu eh principal do administrador tem um avatarzinho, né? Quando você está no perfil usuário, aparece. Tem um íconezinho de uma pessoinha. Então, quando mudar automaticamente, já aparece aí. O mesmo lá no eh nesse mesmo menu que criou na home, né, onde está o azinho de administrador, se tiver a fotinha, coloca a fotinha da pessoa ali, tá? Inclusive ali você pode pôr o gravatar também, como vai fazer isso, entendeu? Ou outra maneira que você pode me sugerir"

---

## 2. Interpretação do Arquiteto & Diagnóstico Inicial

### Estado Atual no Core
1. **Banco de dados (`usuarios`):** não há coluna de avatar em `gestor/db/migrations/20250723165538_create_usuarios_table.php` nem migrations posteriores.
2. **Perfil do Usuário (`/perfil-usuario/` — aba Dados Pessoais):**
   - `gestor/modulos/perfil-usuario/resources/*/pages/perfil-usuario/perfil-usuario.html` exibe cards de conta/perfil/usuário, dados pessoais (primeiro nome, nome do meio, último nome, e-mail) e botões de alteração (Mudar Nome, E-mail, Usuário, Senha), mas ainda não tem card/seletor de Avatar.
3. **Topbar do Administrador (`admin-topbar-tailwind`):**
   - `gestor/bibliotecas/admin-topbar.php` e `gestor/resources/*/components/admin-topbar-tailwind/admin-topbar-tailwind.html` renderizam hoje o ícone fixo `<i data-lucide="user">` dentro de um círculo `size-8 rounded-full bg-slate-800` (e sem avatar no header do dropdown `#topbar-profile`).
4. **Editbar (`dashboard-site-toolbar`):**
   - `gestor/modulos/dashboard/resources/*/pages/dashboard-site-toolbar/dashboard-site-toolbar.html` também exibe um ícone SVG fixo de pessoa no botão `#c2f-user-dropdown-btn` e no cabeçalho do dropdown de usuário — ponto natural de paridade para exibir o avatar.
5. **Widget Seletor de Imagem UI 3.0:**
   - O Core já dispõe do seletor de arquivos/imagens UI 3.0 (`admin-arquivos/?paginaIframe=sim`, modal `<dialog>` UI 3.0 padronizado e usado em módulos como `3d-catalog` / `interface-modulo-arquivos`).

### Proposta Arquitetural (Sugestões para Alinhamento com o Humano)

1. **Modelo de Dados (Migration em `usuarios`):**
   - Adicionar coluna `avatar` (`VARCHAR(512) NULL DEFAULT NULL`) — armazena o caminho relativo/URL do arquivo selecionado na biblioteca de arquivos (ex.: `contents/uploads/...`), mantendo simplicidade e zero acoplamento forte caso o arquivo seja movido, ou `NULL` quando não definido.
   - Opcionalmente, `avatar_origem` (`VARCHAR(20) NULL DEFAULT 'auto'`) com valores `'arquivo'` | `'gravatar'` | `'iniciais'` (ou `'auto'` = arquivo > gravatar > iniciais/ícone).
2. **Helper Canônico no Core (`gestor_usuario_avatar()` + chave `avatar_url` em `gestor_usuario()`):**
   - Centraliza a resolução da URL do avatar em 1 único lugar para o Core (`admin-topbar`, `perfil-usuario`, `dashboard-site-toolbar`) e para todos os projetos (`conn2flow-site` / `logins-header`):
     1. Se o usuário escolheu imagem da galeria (`usuarios.avatar`), valida caminho seguro e retorna a URL local completa.
     2. Se Gravatar estiver habilitado (padrão ou opt-in — **decisão humana abaixo**), gera `https://www.gravatar.com/avatar/{sha256(strtolower(trim($email)))}?s=160&d=404` (usando SHA-256 conforme padrão atual do Gravatar) com fallback limpo no cliente (`onerror`) para iniciais/ícone caso o e-mail não tenha Gravatar cadastrado.
     3. Caso contrário, retorna `null` e a UI renderiza o fallback elegante (iniciais ou ícone `user`).
3. **Segurança e Permissões (Ponto Importante!):**
   - **Usuários com acesso ao `admin-arquivos` (ex.: Admin/Editor):** usam diretamente o seletor UI 3.0 da galeria de arquivos (`admin-arquivos/?paginaIframe=sim`).
   - **Usuários comuns / clientes sem permissão no módulo `admin-arquivos`:** se um cliente logado acessar `/perfil-usuario/`, ele **não** deve ver a galeria privada de arquivos do site inteiro!
     - *Sugestão:* quando o usuário tem permissão em `admin-arquivos`, mostrar o botão **"Escolher da Biblioteca de Arquivos"** (seletor UI 3.0); para usuários sem essa permissão (ou para todos como alternativa rápida), oferecer **upload direto de foto de perfil** (imagem quadrada sanitizada via GD / `c2f-gd-image-safety`, limite de tamanho, salva em pasta dedicada de avatares) **e/ou** **Gravatar / Iniciais**.
4. **Reflexo Automático na Interface:**
   - Ao salvar/remover o avatar em `/perfil-usuario/`, atualizar o registro no banco e a UI imediatamente (inclusive o avatar na `admin-topbar-tailwind` sem precisar relogar).
   - Atualizar `admin-topbar-tailwind` (botão + cabeçalho do dropdown `#topbar-profile`) e `dashboard-site-toolbar` (botão + cabeçalho do dropdown de usuário), com paridade PT-BR e EN.

---

## 3. Pontos em Aberto para Decisão Humana

1. **Política de Gravatar:**
   - *(A - Recomendado)* **Habilitado por padrão como fallback** (se não escolheu foto local, tenta Gravatar com `d=404` e cai automaticamente para iniciais/ícone se não existir) + opção "Não usar Gravatar" no perfil (por privacidade/LGPD, já que Gravatar faz request externo com hash do e-mail).
   - *(B)* **Opt-in explícito** (só ativa Gravatar se o usuário marcar "Usar Gravatar" no perfil).
2. **Usuários sem permissão em `admin-arquivos` (clientes finais):**
   - *(A - Recomendado)* Admin/quem tem acesso a `admin-arquivos` usa o seletor da Galeria de Arquivos UI 3.0; cliente comum pode fazer **upload direto simples** da própria foto (com validação GD/WebP/JPG/PNG) ou usar Gravatar/iniciais — sem expor a biblioteca de arquivos do site.
   - *(B)* Apenas seletor da Galeria de Arquivos nesta primeira etapa (ocultando o botão de galeria para quem não tem permissão em `admin-arquivos`, deixando Gravatar/iniciais para clientes).
3. **Empacotamento em REQ:**
   - Juntar `BL-090` (Editbar responsiva) + `BL-091` (Avatar no Core) em **1 REQ única (`REQ-363`)** ou dividir em **2 REQs menores** (`REQ-363` Editbar + `REQ-364` Avatar), executando após o fechamento da `REQ-362` na `main`?
