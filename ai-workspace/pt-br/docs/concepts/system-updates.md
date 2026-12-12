---
title: "Atualizações do sistema"
description: "Como o Conn2Flow se atualiza com segurança: bootstrap, trava de deploy, camadas e choques de entrega, retirada controlada de recursos, snapshots e rollback."
section: concepts
order: 110
sources:
  - gestor/controladores/atualizacoes/atualizacoes-recursos-retirada.php
  - gestor/bibliotecas/instalacao-manifesto.php
  - gestor/modulos/admin-atualizacoes/admin-atualizacoes.php
  - gestor/controladores/atualizacoes/atualizacoes-migracoes.php
  - gestor/controladores/atualizacoes/atualizacoes-sistema.php
  - gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php
verified_at: 7237e464
---

# Atualizações do sistema

Atualizar uma aplicação em produção sem sobrescrever arquivos do cliente, sem apagar dados editados no painel e com um plano B caso algo dê errado exige mais do que extrair um arquivo ZIP por cima da pasta atual.

No Conn2Flow, o processo de atualização (`atualizacoes-sistema.php`) foi projetado para rodar tanto via **CLI** quanto pelo **fluxo web**, combinando verificação de integridade, trava de concorrência, controle por camadas, snapshots automáticos e verificação de saúde pós-deploy.

## Como o fluxo de atualização funciona

No modo completo, o atualizador executa as etapas nesta ordem:

1. **Obtenção e validação:** baixa o pacote de release ou usa um artefato local, verifica o checksum SHA-256 (quando há arquivo de checksum), extrai para uma área de *staging* e valida a presença de arquivos críticos.
2. **Bootstrap (auto-atualização):** substitui primeiro o próprio script de atualização e o reexecuta já na versão nova, garantindo que o restante do processo use a lógica mais recente.
3. **Aplicação:** aplica os arquivos respeitando camadas e pastas protegidas e, em seguida, executa a atualização do banco de dados.

No **fluxo web**, esse mesmo ciclo é dividido em quatro etapas vinculadas por um identificador de sessão: `start`, `deploy`, `db` e `finalize`.

### Pastas protegidas e opções de CLI

Durante a cópia de arquivos, o atualizador **nunca sobrescreve** as pastas de dados e estado local: `contents/`, `logs/`, `backups/`, `temp/`, `autenticacoes/` e `installation/`.

Na linha de comando, você pode controlar o comportamento da atualização com as seguintes flags:

- `--dry-run`: simula todo o processo sem alterar arquivos nem banco.
- `--backup`: copia a instalação inteira para `backups/atualizacoes/full/<data>/` (exceto as pastas protegidas) antes de mexer em qualquer arquivo.
- `--only-files` e `--only-db`: executam apenas uma das partes (são mutuamente exclusivas).
- `--confirmar-retirada`: remove, sem pedir decisão, o que o core deixou de entregar (arquivos e registros). Sem ela, tudo fica e vira choque pendente (veja abaixo).

Na etapa de banco, o atualizador segue as regras de `schema-metadata.json`, incluindo a preservação de campos editados no painel. Veja mais em [recursos](resources.md).

> [!WARNING]
> Executar apenas a etapa de arquivos (`--only-files`) pode deixar recursos SQL na versão antiga. Sempre que a atualização alterar páginas, layouts ou componentes, conclua também a atualização do banco e a reconstrução do CSS derivado.

## Trava de deploy

Para impedir que duas atualizações rodem ao mesmo tempo e corrompam a instalação, toda atualização — exceto `--dry-run` — adquire uma trava compartilhada em `temp/deploy.lock` (a mesma usada no deploy de projeto por API).

- Se já houver outro deploy em andamento, o CLI recusa a execução com **código de saída 8**, e o fluxo web recusa o `start` com status `locked`, informando quem detém a trava.
- Se a trava estiver vencida (por exemplo, um processo anterior que morreu inesperadamente), a nova execução assume a trava e registra um aviso no log.
- No CLI, o processo de bootstrap adquire a trava e passa o token ao processo filho via `--lock-token`. No web, `start` adquire a trava e `finalize` ou `cancel` a liberam.

## Migrações com dois donos

A pasta `db/migrations` convive com dois donos independentes — **core** e **projeto** —, cada um rastreado pelo seu próprio manifesto (`db/.c2f-migrations-core.json` e `db/.c2f-migrations-projeto.json`).

Antes de mover o *staging*, o `atualizacoes-migracoes.php` remove de `db/migrations` apenas as migrações do core que o novo artefato deixou de entregar. A atualização do core nunca apaga migrações do projeto e registra no log eventuais choques de versão ou nome de classe. Ao terminar a etapa de banco, tanto no CLI quanto no web, a pasta `db/` permanece preservada no lugar com as migrações dos dois donos e seus manifestos.

## Camadas e choques de arquivos

Para saber o que pode ser atualizado com segurança e o que foi personalizado, cada entrega registra caminho e SHA-256 dos arquivos entregues em `installation/manifests/<camada>.json`. A precedência entre camadas é sempre:

`projeto` > `plugin:<id>` > `core`

Antes de aplicar os arquivos do *staging*, a atualização do core toma três cuidados:

- **Arquivo sobreposto por projeto ou plugin:** não sobrescreve. A versão nova do core vai para `backups/overrides/<versão>/` e gera um choque do tipo `sobreposto`.
- **Arquivo editado direto no servidor:** se o conteúdo no disco não bate com o que nenhuma camada entregou, ele é preservado e vira um choque `editado`.
- **Arquivo que o core deixou de entregar:** por padrão, nada sai sozinho. O arquivo intacto fica no disco e vira um choque `retirado`; o editado localmente fica e vira um choque `retirado-editado`. Só `--confirmar-retirada`, pedido explícito do operador, remove direto os arquivos intactos.

Na primeira entrega (quando ainda não existe manifesto), o sistema se comporta como no fluxo tradicional e grava a linha de base.

Os choques são gravados em `installation/choques/` e, após a etapa de banco, refletidos na tabela `atualizacoes_choques` (um choque ainda pendente não é duplicado nas atualizações seguintes). Você pode inspecionar a lista, ver o diff e decidir por arquivo — **sobrescrever**, **manter** ou **mesclar** — pela aba **"Choques das entregas"** em `admin-atualizacoes`, pela API ou pela CLI (`c2f update:conflicts` e `c2f update:resolve`). Num choque de retirada, **sobrescrever** aceita a retirada e **manter** deixa o arquivo. Escolher **manter** vira regra para as entregas futuras daquele arquivo, e uma camada que entrega exatamente o mesmo conteúdo anterior não gera novo choque.

## Retirada controlada de dados no banco

Assim como acontece com arquivos, a sincronização do banco sabe identificar quando um recurso deixou de ser entregue pelo seu dono:

- Cada entrega grava, por dono (`core` ou ID do projeto), as chaves naturais entregues em `installation/manifests/recursos-<dono>.json`.
- **Manter por padrão:** na entrega seguinte, registros que saíram da lista do mesmo dono **não são retirados automaticamente**. Cada um vira um choque de registro `retirado` (`db:<tabela>?<chave>`), pendente até o operador decidir: **sobrescrever** aceita a retirada e **manter** deixa o registro.
- **Proteção a edições online:** um registro com `user_modified=1` sempre vira um choque `retirado-editado`, mesmo com a retirada confirmada.
- **Confirmação explícita:** com `--confirmar-retirada`, os registros não editados saem direto: recebem `status='D'` em tabelas com coluna de status, ou são apagados quando não há status.
- **Escopo estrito:** a regra vale apenas para tabelas de chave natural (páginas, layouts, componentes, variáveis, templates…). O core só trata registros sem `project`, e o projeto só trata os seus. Registros criados manualmente no painel nunca entraram em um manifesto e, portanto, nunca são tocados por essa rotina.
- **Restauração automática:** o manifesto guarda em `retirados` cada chave marcada e o `status` anterior. Se o mesmo dono voltar a entregar aquela chave no futuro, o registro volta ao `status` original. Apenas itens retirados pela própria rotina entram nessa lista — registros desativados manualmente não são reativados.
- **Controles:** a primeira entrega de um dono em uma tabela apenas grava a linha de base. `--dry-run` simula sem alterar o banco; `--no-resource-removal` (em `atualizacoes-banco-de-dados.php`) desliga a rotina. A lista imperativa `deletar` do `schema-metadata.json` continua disponível para remoções pontuais.

## Descida de arquivos do servidor

Quando arquivos mudaram no servidor e você precisa trazê-los de volta para o repositório local, o endpoint `/_api/project/files` compara o disco com os manifestos e permite baixar divergências.

O comando `c2f project:recover-files` usa o mesmo motor de três decisões quando o arquivo do projeto também foi alterado localmente: a cópia baixada entra como versão nova e as decisões ficam registradas em `temp/recover-files/.../relatorio.json`. Arquivos pertencentes ao core e a plugins ficam disponíveis apenas para análise, sem serem aplicados automaticamente ao projeto local.

## Snapshot, verificação de saúde e rollback

Antes de modificar o ambiente, o atualizador cria um snapshot incremental em `backups/atualizacoes/snapshots/exec-<id>/` contendo:

- apenas os arquivos que serão sobrescritos ou removidos, a lista dos arquivos novos e os manifestos;
- um dump completo do banco (`banco.sql.gz`, gerado via `mysqldump`) feito antes da etapa de banco.

### Verificação automática pós-atualização

Ao concluir a aplicação, o sistema verifica se surgiu algum erro fatal novo em `logs/php-error.log` e testa se a raiz do site responde com código HTTP abaixo de `500`:

- Aguarda **3 segundos** antes de testar, dando tempo para o OPcache do PHP-FPM renovar o código em memória.
- Faz a requisição para `https://<domínio>/` usando o DNS normal e, se não conseguir conectar, tenta novamente via `127.0.0.1`.
- Você pode apontar outro endereço de verificação com `--health-url=<url>` e `--health-ip=<ip>` (ou pelas variáveis `ATUALIZACOES_SAUDE_URL` e `ATUALIZACOES_SAUDE_IP` no `.env`), útil quando há um Nginx em porta interna.
- Se nenhuma tentativa conseguir estabelecer conexão, o teste HTTP gera apenas um aviso e não reprova a atualização (já que o servidor pode escutar somente no IP público).

### Volta automática e rollback manual

Se a verificação detectar falha, **os arquivos são restaurados automaticamente** e o processo encerra com **código de saída 6**. O banco de dados nunca volta sozinho — restaurar o banco exige decisão explícita do operador.

Os dois comandos abaixo restauram um snapshot específico. Use o primeiro quando só os arquivos precisam voltar; use o segundo apenas quando você decidiu também devolver o banco ao dump feito antes da atualização:

```bash
# Restaura apenas os arquivos do snapshot informado
php gestor/controladores/atualizacoes/atualizacoes-sistema.php --rollback=exec-<id>

# Restaura arquivos e também o dump do banco (decisão explícita do operador)
php gestor/controladores/atualizacoes/atualizacoes-sistema.php --rollback=exec-<id> --com-banco
```

Você também pode usar `--no-health` para pular a verificação ou `--no-rollback` para desativar a volta automática de arquivos. O sistema mantém os **5 snapshots mais recentes**.

O deploy de projeto via API segue o mesmo mecanismo de snapshot (com prefixo `api-…`). Além da execução local no servidor, o rollback pode ser disparado da máquina de desenvolvimento com [`c2f update:rollback`](../reference/cli/update.md) ou via `POST /_api/project/rollback`. A atualização completa também pode ser iniciada em segundo plano pela API com as mesmas opções e acompanhada via `run-status` — consulte a [API do sistema](../reference/api/system.md).
