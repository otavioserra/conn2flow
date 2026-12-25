---
id: "BL-173"
title: "Sobras do fechamento do BL-171 e do BL-172"
status: "DRAFT"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
summary_short: "Busca perdida no publisher-index, recursos não repassados no publisher-highlights, página vazia em inglês e comandos que não pedem a confirmação de destino remoto."
---

# BL-173: sobras do fechamento do BL-171 e do BL-172

- **Busca perdida no `publisher-index`:** `publisher-index.widget.js` descarta a busca ou a ordenação feita enquanto outro pedido está em andamento (`if (carregando) return;` em `requisitar`). Reproduzido no navegador: ordenar e buscar em seguida envia só a ordenação, e a lista não corresponde ao texto digitado. Sugestão: guardar o último pedido e refazê-lo ao terminar. O `pages-index.widget.js` tem uma trava parecida, ainda não testada.
- **CSS do bloco de destaques:** em `publisher-highlights.widget.php`, quando há publicações, a última chamada de `publisher_highlights_widget_montar_saida()` não repassa `css_compiled` nem `html_extra_head`; as outras duas repassam. Visto por leitura; o efeito na tela não foi testado.
- **Página vazia em inglês:** `forms-submissions-process`, do módulo `forms-submissions`, vem vazia em inglês. Em português tem só o texto "Processando...".
- **Confirmação de destino remoto:** `update:conflicts` e `project:recover*` não pedem `--confirmar-remoto`, como já fazem os demais comandos que alcançam um servidor. Decidir se comandos de leitura também devem pedir.
- **Extensão do VS Code:** `update:resolve` em projeto remoto passou a exigir `--confirmar-remoto`, e a extensão ainda não envia a flag. Em projeto local nada muda; em remoto ela recebe a recusa em JSON. Adaptar o consumidor, no repositório dele, para pedir a confirmação à pessoa e só então enviar a flag.
- **Auditoria com confirmação incerta:** o vínculo administrativo e o 2FA registram falha comum quando o banco não confirma a gravação e não se sabe o que ficou. A publicação pela API já usa um evento próprio (`publicacao-incerta`).
- **`css:rebuild --project=ID --gestor=/pasta`** ignora o projeto sem avisar e trabalha na pasta. A trava de banco externo continua valendo. Recusar a combinação ou avisar.
- **Marcador `#id#` dentro do texto de um prompt:** ao abrir a tela, o texto do prompt que contém `#id#` tem esse trecho trocado pelo id do registro, e a gravação seguinte guarda o texto trocado. Anterior à REQ-439.
- **Campo `html` do Publisher:** ao abrir o editor, um marcador de variável escrito no conteúdo aparece já com o valor, e a gravação seguinte guarda o valor no lugar do marcador. Anterior à REQ-439.
- **Avisos ao abrir publicação da documentação:** `publisher-pages.php:1352` percorre `$template_map` nulo e gera avisos no log. A tela abre normal. Código anterior a este lote.
- **Link simbólico no deploy pelo Linux** (revisão da REQ-440, gravidade baixa): `deploy-project-v2.sh:305` usa `pwd` para achar o caminho do projeto dentro do repositório. Se a pasta for um link simbólico, ele pode diferir da raiz informada pelo git, e o caminho relativo sai vazio. Sugestão: `pwd -P`. Visto por leitura, não reproduzido.
