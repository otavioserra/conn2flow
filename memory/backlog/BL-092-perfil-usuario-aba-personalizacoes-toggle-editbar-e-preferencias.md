---
id: "BL-092"
title: "Perfil do Usuário (/perfil-usuario/): Nova Aba 'Personalizações' com Toggle da Editbar e Preferências Unificadas por Usuário"
status: "PROMOTED"
date: "2026-12-16"
author: "architect"
target_repo: "conn2flow"
summary_short: "Cria a aba 'Personalizações' em /perfil-usuario/ centralizando preferências reais por usuário (usuarios_preferencias), começando pela chavinha para ativar/desativar a Editbar nas páginas públicas, além de Gravatar, largura do painel, animações reduzidas, idioma e preferências do Dashboard."
summary_medium: "Permite ao usuário ativar ou desativar a Editbar nas páginas públicas diretamente em uma nova aba 'Personalizações' em /perfil-usuario/ (ativa por padrão para quem tem permissão), unificando também outras preferências por usuário já persistidas em usuarios_preferencias (admin_content_width, dashboard_densidade, dashboard_widgets_primeiro, dashboard_widgets_modo), além de avatar_usar_gravatar, ui_reduzir_animacoes e idioma do painel."
---

# BL-092 — Nova Aba "Personalizações" em `/perfil-usuario/` (Toggle Editbar + Preferências por Usuário)

- **Status:** `PROMOTED` → [REQ-364](../human-requests/req-364.md) (`BATCH-374`).
- **Prioridade:** **P1 — UX & Controle por Usuário**
- **Repositório Alvo:** `conn2flow` (`C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`)
- **Data:** 2026-12-16

---

## 1. Citação Literal do Engenheiro Chefe Humano

> "Inclui mais uma coisa aí: eu queria que lá no perfil de usuário a gente criasse uma nova aba e colocasse lá Personalizações, ou alguma coisa do gênero. Porque esse lugar é onde a gente vai ativar e desativar certos controles. Por padrão, o edit bar ele vem ativo, mas tem hora que eu vou querer desativar ele, então eu acho que seria esse lugar, uma chavinha para ativar e desativar. E aí você pode dar uma olhada no sistema, o que é perfil de usuário, e pode incluir aí outras opções. Dá uma pesquisada geral de coisas que muda por usuário, que ativa e desativa, e coloca mais nessa mesma aba aí, tá bom?"

---

## 2. Preferências Mapeadas em `usuarios_preferencias` e Escopo Promovido

1. **Barra de Edição do Site (`editbar_ativa`, nova, padrão `'1'`):** chavinha UI 3.0 para ativar/desativar a Editbar (`#c2f-site-toolbar`) nas páginas públicas (exibida apenas para usuários com permissão de Editbar; respeitada em `gestor/gestor.php`).
2. **Avatar & Privacidade (`avatar_usar_gravatar`, nova, padrão `'1'`):** chavinha UI 3.0 para usar Gravatar automaticamente como fallback quando não houver foto personalizada.
3. **Aparência & Acessibilidade do Painel:**
   - `admin_content_width` *(existente)*: Largura do conteúdo (`normal` | `expanded` | `full`), sincronizada com a Topbar.
   - `ui_reduzir_animacoes` *(nova, padrão `'0'`)*: chavinha para reduzir animações da UI 3.0 no painel (em conjunto com `prefers-reduced-motion`).
   - **Idioma da interface** *(existente na Topbar)*: seletor sincronizado com a Topbar.
4. **Dashboard (preferências já existentes em `usuarios_preferencias`):**
   - `dashboard_densidade` (`p` | `m` | `g`): densidade dos cartões.
   - `dashboard_widgets_primeiro` (`0` | `1`, admin): abrir Dashboard direto na aba Widgets/Lousa.
   - `dashboard_widgets_modo` (`grade` | `lousa`, admin): modo padrão dos Widgets (Grade ou Lousa).
