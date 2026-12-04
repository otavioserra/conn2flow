---
id: "BATCH-344"
title: "Seletor de arquivos no iframe distribuído"
status: "implemented-pending-review"
date: "2026-12-04"
author: "executor"
target_repo: "conn2flow"
summary_short: "Delega o seletor de arquivos ao cliente e audita resíduos de módulos migrados no SnapPhoton."
summary_medium: "REQ-335 em topologia dupla e autonomia monitorada. Core, overlay 3D e validação nos Labs."
---

# BATCH-344 — REQ-335

[Requisição aprovada](../human-requests/req-335.md) · Topologia `dupla` · Autonomia `autonomo_monitorado`.

- Core em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-335-seletor-arquivos-iframe-distribuido` a partir da `main` local em `fa137947b`, com a REQ-334 homologada. A worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req335` preserva o trabalho concorrente da REQ-332 na raiz.
- Site em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-site`. Branch `feat/req-335-picker-overlay` a partir de `f4ffc008`, com o overlay transacional da REQ-187. A worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-site-req335` preserva as alterações em andamento na raiz. O operador autorizou a publicação do overlay nos Labs.

## Execução

- [x] Ler o contrato, isolar as branches e mapear os pontos de entrada.
- [x] Implementar a ponte do Core e ligar o importador 3D.
- [x] Concluir testes, minificação e build do overlay.
- [x] Publicar e validar nos Labs.
- [x] Conferir e remover apenas os arquivos legados identificados no SnapPhoton.
- [x] Consolidar evidências e commits seletivos.

## Implementação

- O iframe do Central usa a origem da instalação autenticada. A moldura local aceita a abertura apenas da janela do iframe configurado para o Central e recebe a seleção apenas de seu próprio iframe `admin-arquivos`.
- Um identificador vincula a resposta ao pedido atual. A moldura monta a rota local e aceita apenas os parâmetros usados no seletor. O widget valida o MIME, mantém o identificador do arquivo e salva a URL pública absoluta do cliente para que a imagem renderize também ao reabrir o formulário.
- O importador 3D consome a mesma ponte para selecionar a URL local. Os fluxos diretos continuam usando seus modais locais.
- Core `414e3371`. Overlay `517f251a`. A minificação oficial verificou 77 fontes com zero derivados desatualizados. O gerador do Site confirmou zero diferenças e zero pendências no overlay após o build.

## Publicação e preservação

| Alvo | Core via SSH | Overlay do Site |
| --- | --- | --- |
| `conn2flow-site-local` | Seis etapas concluídas com saída 0 | HTTP 200, snapshot `api-20261204-200543-bc0f` |
| `conn2flow-site-distribuido-lab` | Seis etapas concluídas com saída 0 | HTTP 200, snapshot `api-20261204-200559-1a6c` |
| `snapphoton-local` | Seis etapas concluídas com saída 0 | Host Manager, execução 7 concluída, snapshot `api-20261204-200751-9323` |

O SHA-256 do `distributed-frame.min.js` coincidiu nos três destinos e na origem. O importador minificado do overlay teve o mesmo SHA-256 no build, no distribuído e no SnapPhoton.

O aplicador de overlay substituiu o `config-project.php` próprio do SnapPhoton. A tentativa de republicar pelo CLI do Lumix parou na compilação local por falta da dependência Tailwind no checkout de restauração. A API oficial do projeto aceitou um ZIP parcial contendo somente o arquivo de `3740993` do Lumix, conferido contra o hash anterior ao overlay. O snapshot de correção `api-20261204-201027-3542` registrou um arquivo escrito, zero retiradas e saúde HTTP 200. O hash do arquivo voltou a `fd2500989606f3a160b941cc371d78e955b18bc8c39d165320dcf0b81ce95a39`, e o importador atualizado permaneceu instalado. A origem limpa do pacote foi `C:/Users/otavi/OneDrive/Documentos/GIT/lumix-req335-restore`. A renovação imprimiu um token de acesso temporário no log do Lab, revogado na sequência com HTTP 200.

## Limpeza DEC-136

A verificação cruzou o inventário do Lab, o Core, os 15 módulos próprios e os arquivos declarados pelo overlay. O backup ficou em `/var/tmp/conn2flow-req335-modulos-20261204T170237.tar.gz`.

- Diretórios do cliente retirados em `modulos/`: `3d-catalog-groups`, `3d-catalog-items`, `gateways-pagamentos`, `host-manager`, `host-user-manager`, `publisher-social-media`, `social-apps`, `social-connections`, `stripe-products`, `subscriptions-config`, `subscriptions-service-stages`, `subscriptions-service-types`, `subscriptions-status` e `subscriptions/tests`.
- `subscriptions.admin.php` e `subscriptions.php` pertencem ao overlay ativo e foram preservados. A verificação imediatamente após a remoção manteve os hashes de 68 diretórios de módulos protegidos e de 546 arquivos do overlay e da configuração. A inspeção após publicar e restaurar a configuração confirmou os 15 módulos próprios e a ausência dos 14 diretórios retirados.
- A limpeza removeu caminhos do disco. A comparação excluiu diretórios cujo papel como resíduo migrado não foi comprovado.

## Validação

- Core Vitest 777/777. Site Vitest 133/133, incluindo o retorno do seletor ao importador 3D no commit `40a38534`.
- Core PHPUnit em Linux e MariaDB privado por socket. Passaram 2.255 testes e 26.375 asserções, incluindo `TailwindRecursosTest`, sem falhas, avisos ou skips. Permaneceram cinco depreciações de PHP e quatro do PHPUnit. O aviso no teste MySQL de `PublisherIndexWidgetTest` também ocorreu na base `fa137947b`. A fixture passou a registrar a biblioteca de banco que o bootstrap já carrega no commit `e277c935`.
- Chromium autenticado confirmou o seletor e o preview no Central. No Lab Distribuído e no SnapPhoton, selecionou o arquivo do próprio cliente, preencheu a imagem e conferiu a renderização pública dos dois produtos gravados. O formulário de Produtos está em `/products/add/`. O caminho `/products/adicionar/` da requisição retorna 404 no Central.
- O teste do importador 3D verificou a URL retornada pela ponte. Nos Labs, a versão publicada foi conferida por hash. A validação de navegador cobriu Produtos. Os bancos dos dois clientes estavam sem catálogos 3D ativos para abrir o importador pelo preview do catálogo.

[Roteiro Chromium](../validation/req335-lab.cjs) · [Resultados Chromium](../validation/req335-lab.json) · [Critérios de aceite](../validation/VALIDATION-CHECKLIST.md#batch-344--req-335)

## Revisão

REQ-335 / BATCH-344 aguarda revisão do Macro-Arquiteto e homologação do operador. O Core está na branch `feat/req-335-seletor-arquivos-iframe-distribuido` e o Site na branch `feat/req-335-picker-overlay`. As raízes e worktrees estão registradas no início do lote. Os dois produtos `REQ335 Picker` permanecem nos Labs como evidência da gravação e da página pública.

A worktree temporária do Lumix foi removida após conferir o deploy de restauração. As worktrees do Core e do Site contêm os commits desta entrega para revisão.
