# Index — temas

| ID | Title | Executive summary | Relative link | Status |
| --- | --- | --- | --- | --- |
| BL-095 | UI 3.1 proposta • Aparência por usuário e piloto Clássico | Entregar Original e Clássico sob ativação de laboratório. Uma única árvore HTML, gravação validada e retorno ao Original. | [source](<BL-095-fundacao.md>) | PROMOTED |
| BL-096 | Cobertura do Clássico no painel completo | Após BL-095, inventariar por módulo as páginas administrativas e os componentes renderizados por PHP e JS. Migrar por grupos, incluindo CRUD, tabelas, diálogos, editores, gráficos, estados vazios, widgets, lousa e distribuídos. | [source](<BL-096-cobertura.md>) | PROMOTED |
| BL-097 | Claro e Escuro para a família Atual | Após BL-095, converter superfícies, elevação, bordas, foco, estados e controles nativos. Claro inclui a lateral clara. Escuro cobre também menus flutuantes, gráficos, autofill e esqueletos. | [source](<BL-097-tons.md>) | PROMOTED |
| BL-098 | Aparência no acesso público | Após BL-095, habilitar por projeto um seletor discreto em acessar-sistema, recuperação e 2FA. Aplicar o mesmo valor antes da pintura e respeitar a escolha explícita do visitante. | [source](<BL-098-acesso.md>) | PROMOTED |
| BL-099 | Variantes de recursos por projeto e contexto | Exigir caso estrutural comprovado. Prototipar mapeamento de um componente em dois idiomas, sem duplicar páginas. Ver contrato no plano. | [source](<BL-099-variantes.md>) | BACKLOG |
| BL-100 | Guia de autoria e verificação da UI temática | Publicar contrato dos tokens, exemplos Tailwind, guia de migração, galeria de estados e teste de novas cores literais com exceções justificadas para marca e dados. | [source](<BL-100-kit.md>) | PROMOTED |
| BL-101 | Compatibilidade contínua entre temas e Core | Detectar regressões de temas antes de atualizar o Core ou publicar um projeto. | [source](<BL-101-temas.md>) | BACKLOG |
| BL-153 | Logo de projeto com o nome do padrão sem fundo claro no Escuro | P3 visual da REQ-428 na tela de acesso. | [source](<BL-153-logo-projeto-nome-padrao-escuro.md>) | PROMOTED |
| BL-158 | Menus editados online sem proteção na atualização | A tabela menus tem preserve_on_user_modified vazio: a atualização sobrescreveria um menu editado no painel. | [source](<BL-158-menus-editados-sem-protecao.md>) | BACKLOG |
| BL-159 | Textos fixos em português no perfil-usuario.php | Rótulos da troca de forma de acesso estão escritos no PHP, só para inglês ou português. | [source](<BL-159-textos-fixos-perfil-usuario.md>) | BACKLOG |
| BL-160 | Dicas do admin-environment com idiomas trocados | Oito dicas tip-* têm o texto em inglês no pt-br e em português no en. | [source](<BL-160-dicas-admin-environment-idiomas-trocados.md>) | BACKLOG |
| BL-161 | Versão de ai_prompts e ai_modes parece não passar de 1 | Leitura do gerador indica que a versão dos prompts e modos de IA nunca sobe. Não testado. | [source](<BL-161-versao-prompts-e-modos-ia.md>) | BACKLOG |
| BL-162 | Ligar ou desligar idioma não refaz o sitemap | O sitemap só lista idiomas ativos, mas a troca de idiomas não o gera de novo. | [source](<BL-162-sitemap-nao-refaz-ao-trocar-idioma.md>) | BACKLOG |
| BL-163 | Painel em espanhol incompleto no Core | Menu lateral, seletor de idioma da topbar e a maior parte das variáveis do Core não têm espanhol. | [source](<BL-163-painel-em-espanhol-incompleto.md>) | BACKLOG |
| BL-164 | Sim e Não fixos em usuarios-perfis.php | A lista de perfis mostra Sim e Não escritos no PHP, em qualquer idioma. | [source](<BL-164-sim-nao-fixo-usuarios-perfis.md>) | BACKLOG |
| BL-165 | Aviso Undefined array key es no admin-paginas | Num idioma sem entrada em resources do módulo, o PHP avisa chave indefinida ao montar o seletor de tipo. | [source](<BL-165-admin-paginas-chave-es-indefinida.md>) | BACKLOG |
| BL-166 | Campo contexts fora dos campos preservados dos temas | A atualização preserva name, css e status de um tema editado online, mas não contexts. | [source](<BL-166-contexts-fora-dos-campos-preservados.md>) | BACKLOG |
| BL-167 | Dois testes falham quando rodados isolados | DocsBuildReq178Test e ChoquesUtf8mb4Req358Test não carregam as próprias classes quando rodam sozinhos. | [source](<BL-167-testes-falham-isolados.md>) | BACKLOG |
| BL-168 | gestor_css_camadas_ordem lê o CSS como texto | A ordem das camadas supõe a saída do Tailwind; @layer em comentário ou aninhado daria erro. | [source](<BL-168-ordem-de-camadas-css-le-texto.md>) | BACKLOG |
| BL-169 | Página 403 real sem logo nem tema | A resposta 403 do Core não mostra o logo do projeto nem aplica tema. | [source](<BL-169-pagina-403-sem-logo-nem-tema.md>) | BACKLOG |
| BL-170 | Oscilação em req429-acessibilidade.spec.js | O teste da linha 94 falha às vezes, com e sem a correção desta onda. | [source](<BL-170-oscilacao-req429-acessibilidade.md>) | BACKLOG |

## Directories

- [evolucao](<evolucao/index.md>)
- [onda-3](<onda-3/index.md>)
- [onda-4](<onda-4/index.md>)
- [onda-5](<onda-5/index.md>)
