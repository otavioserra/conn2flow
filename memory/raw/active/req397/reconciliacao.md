# REQ-397: reconciliação das 113 rotas e dos 812 estados

Gerado por `reconcilia.py` a partir de `dados.json` (extrato dos brutos da Onda 3, feito por `extrai.py`). Nada foi medido de novo no Lab.

## Rotas

| Categoria | Rotas |
| --- | --- |
| execução real | 104 |
| somente montagem | 5 |
| fora de escopo | 4 |
| sem nenhuma prova | 0 |
| **total** | 113 |

Sem prova no Lab: 5, todas em "somente montagem". Montagem não conta como execução real.

- Execução real: 450 coletas (416 em 1440 e 393 e 34 com zoom de 200%), todas em 200, com a URL final igual à pedida, idioma e parâmetros inclusos.
- Módulo e ação: a coleta não gravou `moduloId` nem `moduloOpcao`. O título exibido, porém, bate com a fonte da rota nas 450: 424 pelo nome da página e 26 pelo título escrito no HTML dela, com as variáveis do módulo.
- Registro: 43 rotas recebem parâmetro (registro ou arquivo). O que se conferiu foi o parâmetro na URL final, não o registro desenhado na tela.

| Rota | Categoria | Motivo |
| --- | --- | --- |
| `/admin-arquivos/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-arquivos/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-arquivos/emissao-teste/` | fora de escopo | registro que só existe no banco do Lab, no layout antigo; não há fonte no repositório. |
| `/admin-atualizacoes/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-atualizacoes/detalhe/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-categorias/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-categorias/adicionar-filho/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-categorias/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-categorias/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-componentes/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-componentes/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-componentes/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-comunicacao/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-cron/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-environment/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-ia/adicionar/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-ia/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-ia/listar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-layouts/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-layouts/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-layouts/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-modos-ia/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-modos-ia/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-modos-ia/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-paginas/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-paginas/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-paginas/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-paginas/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-plugins/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-plugins/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-plugins/editar/` | somente montagem | a tabela `plugins` do Lab está vazia; cadastrar exige ZIP e grava em disco. **Sem prova no Lab** |
| `/admin-plugins/executar/` | somente montagem | proibida por GET pela regra da frente (o GET só desenha a tela; quem instala é o POST do botão). Montada na REQ-389, sem conferência de identidade. **Sem prova no Lab** |
| `/admin-plugins/teste/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-prompts-ia/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-prompts-ia/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-prompts-ia/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-templates/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/admin-templates/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/admin-templates/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/admin-templates/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/cookie-consent/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/cookie-consent/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/cookie-consent/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/cookie-consent/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/dashboard-3d/` | fora de escopo | cena 3D, com motor de cores próprio. |
| `/dashboard-pages/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/dashboard-pages/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/dashboard-pages/clonar/` | somente montagem | as 10 páginas de lousa do Lab estão com status D: 302 para a lista. **Sem prova no Lab** |
| `/dashboard-pages/editar/` | somente montagem | as 10 páginas de lousa do Lab estão com status D: 302 para a lista. **Sem prova no Lab** |
| `/dashboard-site-toolbar/` | fora de escopo | Editbar em iframe sobre a página pública (REQ-372). |
| `/dashboard-testes/` | fora de escopo | página de teste no layout antigo (Fomantic). |
| `/dashboard/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/equipe/` | somente montagem | sem cota de sub-usuários, a rota responde 302 para `/dashboard/` (`equipe.php:49`). **Sem prova no Lab** |
| `/forms-search/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/forms-search/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/forms-search/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/forms-search/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/forms-search/view/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/forms-submissions/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/forms-submissions/view/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/forms/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/forms/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/forms/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/forms/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/forms/view/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/galleries/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/galleries/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/galleries/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/galleries/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/menus/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/menus/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/menus/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/menus/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/modulos-grupos/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/modulos-grupos/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/modulos-grupos/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/modulos-grupos/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/modulos-operacoes/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/modulos-operacoes/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/modulos-operacoes/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/modulos/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/modulos/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/modulos/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/modulos/variaveis/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/pages-index/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/pages-index/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/pages-index/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/pages-index/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/perfil-usuario/` | execução real | pt-br e en, 1440 e 393, zoom 200%; URL com registro conferida, registro exibido não registrado |
| `/publisher-highlights/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/publisher-highlights/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/publisher-highlights/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/publisher-highlights/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/publisher-index/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/publisher-index/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/publisher-index/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/publisher-index/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/publisher-pages/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/publisher-pages/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/publisher-pages/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/publisher-pages/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/publisher/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/publisher/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/publisher/clonar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/publisher/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/restrict-area/` | execução real | pt-br e en, 1440 e 393 |
| `/usuarios-perfis/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/usuarios-perfis/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/usuarios-perfis/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/usuarios/` | execução real | pt-br e en, 1440 e 393, zoom 200% |
| `/usuarios/adicionar/` | execução real | pt-br e en, 1440 e 393 |
| `/usuarios/editar/` | execução real | pt-br e en, 1440 e 393; URL com registro conferida, registro exibido não registrado |
| `/variables/` | execução real | pt-br e en, 1440 e 393, zoom 200% |

## Estados (só pt-br; 404 em 1440 e 408 em 393)

| Situação | Estados |
| --- | --- |
| alcançado no Lab | 778 |
| excluído | 6 |
| só montagem local | 24 |
| não existe na tela | 4 |
| **total** | 812 |

Dos 778, **713 têm a URL final conferida** e 65 não: vêm de coletas que não a gravaram e não foram repetidos na coleta consolidada, interrompida a pedido do operador.

O que cada um dos 778 provou, pela definição do estado em `estados.json`:

| Prova | URL conferida | sem URL | Total |
| --- | --- | --- | --- |
| componente do estado conferido | 401 | 43 | 444 |
| ação feita, exigência que podia já valer antes dela | 122 | 12 | 134 |
| ação feita, resultado não conferido | 126 | 6 | 132 |
| resposta segurada (carregando) | 50 | 4 | 54 |
| só espera: nenhuma ação, nenhuma conferência | 14 | 0 | 14 |

Os 28 pendentes da Onda 3:

| Rota | Situação agora | Estados |
| --- | --- | --- |
| `/admin-plugins/` | só montagem local | 6 |
| `/dashboard-pages/` | só montagem local | 6 |
| `/dashboard-pages/editar/` | só montagem local | 12 |
| `/equipe/` | não existe na tela | 4 |

Sem URL final, por rota e largura: `/admin-arquivos/` 1 (393), `/admin-environment/` 1 (393), `/forms-submissions/` 1 (1440), `/perfil-usuario/` 1 (393), `/publisher-index/adicionar/` 4 (393), `/publisher-index/editar/` 14 (393), `/publisher-pages/` 4 (393), `/publisher-pages/adicionar/` 13 (393), `/publisher-pages/editar/` 14 (393), `/usuarios-perfis/` 4 (393), `/usuarios-perfis/adicionar/` 1 (393), `/usuarios-perfis/editar/` 1 (393), `/usuarios/` 4 (393), `/usuarios/adicionar/` 1 (393), `/usuarios/editar/` 1 (393).
