---
title: "Atualize e publique um projeto"
description: "Entenda o pipeline local, o deploy pela API, como confirmar que o conteúdo chegou ao ar e o checklist essencial de pós-deploy."
section: guides
sources:
  - cli/src/Commands/ProjectUpdateAllCommand.php
  - cli/src/Commands/ProjectDeployCommand.php
  - ai-workspace/en/scripts/projects/deploy-project-v2.sh
  - gestor/controladores/api/api.php
  - gestor/bibliotecas/cron.php
  - gestor/bibliotecas/sitemap.php
  - gestor/bibliotecas/comunicacao.php
verified_at: 7237e464
---

# Atualize e publique um projeto

Neste guia, você vai acompanhar o fluxo completo para atualizar um projeto no ambiente local, publicar alterações pela API oficial, confirmar que o conteúdo realmente chegou ao banco de dados e revisar as configurações essenciais de pós-deploy.

## Antes de começar

Cada projeto é identificado por um `<id>` nas configurações de desenvolvimento. Antes de rodar qualquer comando, **confira se o destino desse `<id>` é local ou remoto** para evitar publicar no ambiente errado.

## Passo 1: Atualize o projeto no ambiente local

Na raiz do Core, o comando `project:update-all` executa oito etapas sequenciais: minificação do JavaScript, sincronização do Core, banco (com os recursos do core), recursos do projeto, arquivos, validação final do banco, `css:rebuild` e publicação de assets. No fim, uma conferência lista os arquivos do destino que divergem da origem.

```sh
php cli/c2f.php project:update-all <id>
```

Você pode ajustar o comportamento em dois cenários específicos:
- Passe `--contents=Não` para omitir a pasta de conteúdo durante a sincronização.
- Em projetos SSH marcados com `local=true`, o pipeline autoriza automaticamente as etapas remotas locais; para qualquer outro destino remoto, é obrigatório passar `--confirmar-remoto`.

> [!NOTE]
> A etapa de CSS pode falhar e emitir um aviso sem interromper o retorno final do pipeline — o mesmo vale para a publicação de assets, que pode seguir com entrega via controlador PHP. Não confie apenas na mensagem final: confira sempre os logs e rode a auditoria de CSS abaixo.

Para validar o CSS do projeto após a atualização:

```sh
php cli/c2f.php css:audit --project=<id>
```

## Passo 2: Publique o projeto (deploy)

Para empacotar e enviar o projeto pela [API de projeto](../reference/api/project.md), execute o comando de deploy (que aciona internamente o script `deploy-project-v2.sh`):

```sh
php cli/c2f.php project:deploy <id>
```

Se o projeto não estiver marcado com `local: true` no `environment.json`, o comando para antes de fazer qualquer coisa. Depois de conferir o destino e a autorização para publicar, repita com `--confirmar-remoto`:

```sh
php cli/c2f.php project:deploy <id> --confirmar-remoto
```

Se precisar fazer o caminho inverso e trazer dados do destino de volta para o ambiente local, use `project:recover`. Todos os comandos de sincronização por etapa estão detalhados na [CLI de projetos](../reference/cli/project.md).

## Passo 3: Confirme que o conteúdo realmente chegou

Uma mensagem de sucesso no terminal indica apenas que as etapas terminaram — não garante, por si só, que a página publicada mudou. Depois de publicar uma alteração de conteúdo, confira sempre três pontos:

1. **O dado compilado:** verifique se o texto novo aparece em `gestor/db/data/PaginasData.json` do projeto. Ter editado o arquivo de recurso não basta.
2. **O log do banco:** na etapa de validação final, procure a linha `SYNC_FIM tabela=<tabela> +i ~u =s`, que mostra inserções (`+i`), atualizações (`~u`) e registros sem mudança (`=s`). Ver `~0` em uma tabela que você alterou é sinal de investigação. Se aparecer `SKIP_NO_CHECKSUM_CHANGE`, a tabela nem foi comparada — nesse caso, use `--tables=<tabela> --force-all` no atualizador para forçar a comparação.
3. **A página no ar:** abra a URL ou inspecione a resposta HTTP e confirme que o conteúdo novo está sendo entregue.

> [!WARNING]
> O `project:update-all` roda sob uma trava de deploy por destino: um segundo pipeline para o mesmo destino espera a trava (30 minutos por padrão, ajustável com `--lock-wait=<minutos>`) ou falha na hora com `--no-wait`. Mesmo assim, valide com o ambiente ocioso: conferências feitas enquanto outro deploy roda podem dar resultados enganosos.

> [!CAUTION]
> Publicar a partir de uma fonte incompleta não retira nada sozinho: o que o dono deixa de entregar vira choque de retirada pendente e só sai do banco com decisão explícita (ou com `--confirmar-retirada`). Mesmo assim, revise esses choques antes de aceitá-los. Entenda esse mecanismo em [atualizações do sistema](../concepts/system-updates.md).

## Passo 4: Checklist de pós-deploy

Depois de colocar o projeto no ar, revise três pontos operacionais que ficam fora do escopo automático do deploy:

- **Rotinas agendadas (cron):** o pipeline não cria agendamentos para `gestor/cron.php` no servidor. Configure os ticks no agendador conforme a [referência cron](../reference/libraries/cron.md).
- **Sitemap:** o deploy pela API regenera o `sitemap.xml` inteiro logo após atualizar o banco; já a sincronização por SSH **não** regenera o sitemap automaticamente. Veja os detalhes na biblioteca [sitemap](../reference/libraries/sitemap.md). Lembre-se também de que as páginas servidas em produção vêm sempre do banco de dados, conforme explicado em [recursos](../concepts/resources.md).
- **Envio de e-mails (SMTPS):** se o projeto dispara e-mails, configure SMTPS com **TLS implícito na porta 465**. A [biblioteca de comunicação](../reference/libraries/comunicacao.md) ativa a criptografia mesmo quando `EMAIL_SECURE=false`; configurações com STARTTLS na porta 587 não funcionam nesse fluxo.
