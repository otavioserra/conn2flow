---
id: "BATCH-374"
req: "REQ-364"
status: "implemented-pending-homologation"
date: "2026-12-16"
branch: "feat/req-364-avatar-usuario-e-personalizacoes"
commit: "e4dab0e0"
topology: "orquestrador-multi-subagente"
autonomy: "autonomo_monitorado"
---

# BATCH-374 — Avatar de usuário nativo e aba Personalizações em `/perfil-usuario/`

- **REQ:** [req-364.md](../human-requests/req-364.md) (promove BL-091 e BL-092). Par no Site: `conn2flow-site` REQ-263 / BATCH-251 (renumerada de REQ-258).
- **Raiz e cadeia:** ver [BATCH-373](BATCH-373.md). Fontes em `e4dab0e0`; correções da revisão e do Chromium em `337bbf8e` e `f99e1f7d`; derivados em `8d32166f`, `be23a1c3` e `caf78aa0` (ponta `feat/req-366-ui3-tooltip-flutuante-e-editor-html`).
- **Repasse:** Implementador D (Opus 5.5): dono de `perfil-usuario/**`, Topbar (`admin-topbar.php`, componente `admin-topbar-tailwind`, `admin-topbar.js`), `gestor/gestor.php`, `gestor/bibliotecas/gestor.php`, biblioteca nova e migration; recebeu o dashboard depois da REQ-363.

## Preflight (FEAT-028)

`mdd req preflight REQ-364`: found 19, planned-creation 2, ambiguous 5 (caminhos sem pasta), 0 erros.

## Entrega

- Migration `20261216180000_add_avatar_to_usuarios.php` (`usuarios.avatar VARCHAR(512) NULL`, idempotente), aplicada nos 2 Labs.
- `gestor/bibliotecas/usuario-preferencias.php`: `usuario_preferencia_obter/salvar` (allowlist de chaves e valores, id da sessão), `usuario_editbar_ativa()`, `gestor_usuario_avatar()` (arquivo seguro → Gravatar SHA-256 `?s=160&d=404` → nenhum), `gestor_usuario()` com `avatar`, `avatar_url`, `avatar_origem`; checagens de schema com cache por requisição.
- `/perfil-usuario/`: bloco de avatar (galeria `admin-arquivos` para quem tem acesso, upload GD 320×320 para os demais, Remover), aba Personalizações (`#personalizacoes`): Editbar, Gravatar, largura, reduzir animações, idioma, densidade e widgets do Dashboard. Endpoints POST com CSRF.
- `gestor.php`: `editbar_ativa='0'` não injeta `#c2f-site-toolbar` nem `dashboard.toolbar.js`; `data-c2f-reduced-motion="1"` no `<html>`.
- Topbar e Editbar com avatar e fallback silencioso; avatar da Editbar atualiza ao vivo (host → iframe `c2f-toolbar:avatar`, origem validada).
- Revisão independente (Opus): 1ª passada "aprovar com ressalvas" — #1 (um admin podia apagar a foto de outro usuário via galeria) corrigido com recusa de `avatares/`, prefixo `u<id>-` e checagem de referência antes do `unlink`; #3 testes de endpoint (`PerfilUsuarioAvatarEndpointsReq364Test`, 48 testes); #5 cache de schema; #9 503 no Demo. 2ª passada: aprovado.

## Validação

- Vitest 1339/1339; PHPUnit LF no `ssh lab` 2896/0; `UsuarioAvatarPreferenciasReq364Test` 34/34 no Linux, inclusive o re-encode real com GD (pulado no Windows).
- Chromium nos 2 Labs (1280/393/375 e distribuído 1280/390):

| CA | Medida | Resultado |
|---|---|---|
| CA-1 | migration aplicada; contrato exposto e consumido pelo Site (REQ-263) | atende |
| CA-2 | galeria → Topbar, prévia e Editbar mudam sem reload (F3 corrigido); Remover volta ao ícone, 0 imagens quebradas; galeria aceita nome com vírgula (F5) e recusa `avatares/` (HTTP 400) | atende |
| CA-3 | Gravatar `d=404` sem imagem quebrada; toggle persiste | atende (ver nota) |
| CA-4 | aba Personalizações; Editbar desligada some da página pública e volta ao religar; preferências persistem após reload | atende |
| CA-5 | testes verdes, derivados e allowlist atualizados, só Labs | atende |

## Pendências

1. Homologação visual humana.
2. Nota LGPD (achado #10): com Gravatar ligado por padrão, o hash SHA-256 do e-mail vai ao Gravatar em cada página para quem não tem foto; o `d=404` gera "Failed to load resource 404" no console (sem imagem quebrada). Decisão do humano se o padrão deve continuar `'1'`.
3. Menores para acabamento: nomes curtos 8.3 do Windows (`AVATAR~1/…`) escapam da recusa de `avatares/` nos Labs Windows (produção é Linux; correção por `realpath`); prévia do avatar depende do `admin-topbar.js` em layouts de cliente (#8).

## Adendo — correção pós-validação do Site (2026-12-16)

- **Achado** (Chromium da REQ-263 do `conn2flow-site`, CA-2): `gestor_usuario_avatar()` montava a URL do arquivo sobre
  `$_GESTOR['url-full']`, que não tem protocolo (`//host/`) e, nas rotas com idioma, termina em `en/`. A foto saía como
  `//host/en/<arquivo>` e o widget `logins` do Site a recusava.
- **Correção** `532bf207`: base `url-full-http-sem-lang` (fallback `url-raiz-sem-lang` > `url-raiz` > `/`); todos os
  consumidores (topbar, Editbar, dashboard, perfil) herdam. Teste `testGestorUsuarioAvatarUsaBaseAbsolutaSemIdioma`.
  Allowlist renovada.
- **Validação**: PHPUnit LF de referência no `ssh lab` **2897/0** (8 pulados); `manager:update-all` nos 2 Labs (exit 0,
  `css:rebuild`); Chromium: src `https://conn2flow.local/<arquivo>` sem `en/`, carregado, em `/`, `/en/`, `/dashboard/`,
  `/en/dashboard/` e `/en/perfil-usuario/` (1280 e 390).
- **Observação fora do escopo**: em `/es/logins/editar/` o jQuery sai de `/es/vendor/jquery/…` e `dist/interface/ia.js`
  lança `TypeError` (`refresh`/`on`); pt-br/en sem erro. Candidato a item próprio.
