---
title: "Trocar o token OAuth antigo por um token pessoal (PAT)"
description: "Passo a passo para quem publica projetos: gerar a chave, colocá-la no environment.json, testar, revogar e entender os erros."
section: guides
sources:
  - gestor/modulos/perfil-usuario/perfil-usuario.php
  - gestor/bibliotecas/usuario.php
  - gestor/controladores/api/api.php
  - cli/src/Support/ProjectApiClient.php
  - ai-workspace/en/scripts/lib/api-token-kind.sh
verified_at: 8304c48c6
---

# Trocar o token OAuth antigo por um token pessoal (PAT)

Se você publica um projeto (deploy) usando um token gerado na página `oauth-authenticate`, este guia é para você. Troque esse token por um **token pessoal**, chamado na tela de **chave de API**. A sigla em inglês é PAT. O token pessoal começa com `c2f_pat_`.

> [!IMPORTANT]
> O fluxo antigo foi **encerrado**. **Crie a chave de API antes de atualizar o Core da instalação** e só depois atualize.

## O que muda, conforme a versão do Core da instalação

| Core da instalação | Token antigo | Página `oauth-authenticate` |
| --- | --- | --- |
| Versão que traz o encerramento, ou posterior | recusado na emissão, na renovação e no uso. Não há chave para reabrir | responde **410** |
| Anterior | continua funcionando, inclusive a renovação automática | continua ativa |

A CLI e os scripts aceitam os dois tipos, porque publicam para instalações de versões diferentes. Com o token antigo, mostram um aviso curto, uma vez por execução, no canal de erros. Se o token antigo for recusado, a mensagem manda criar uma chave e não há nova tentativa.

> [!WARNING]
> Se você atualizar o Core pela API usando o token antigo, o servidor passa a recusá-lo no meio da atualização, assim que os arquivos novos entram. Coloque a chave no `environment.json` **antes** de começar.

**App:** no encerramento ele pede um novo login; basta entrar de novo. **Módulo distribuído:** segue sozinho, sem ação sua. Os dois têm contrato próprio e não usam chave de API. Não coloque uma chave de API dentro de um aplicativo.

## Ordem certa

1. Gere a chave de API na instalação.
2. Coloque-a no `environment.json`.
3. Teste sem publicar.
4. Só então atualize o Core ou publique.

Se a instalação for antiga demais para ter a aba **Chaves de API**, atualize o Core por um caminho que não dependa do token antigo, ou gere a chave logo depois da atualização: o login no painel não muda.

## Por que trocar

- O token antigo não diz para que serve: um token de administrador vale para ler, escrever e publicar.
- A chave de API tem nome, escopos (o que ela pode fazer), validade, data do último uso e botão para revogar só ela.
- A chave não precisa de renovação automática: não há `refresh_token` para guardar.

## Antes de começar

- Você precisa de uma conta com perfil autorizado a emitir chaves. Por padrão, só **administradores** (configuração `AUTH_API_ALLOWED_PROFILES`).
- Quem já publica pela API pode autorizar outros perfis em **Ambiente > API**, com a própria senha. Ninguém autoriza o próprio perfil. Sem nenhuma conta que publique, o ajuste é feito no servidor, em `AUTH_API_ALLOWED_PROFILES` do `.env`.
- Uma chave criada antes de o perfil ser autorizado não passa a publicar (o limite fica em `AUTH_API_PROFILES_PAT_CUTOFF`). Crie outra depois da autorização.
- Se a aba **Chaves de API** não aparece, ou se a tela responde "Seu perfil não está autorizado a emitir chaves de API.", peça a chave a um administrador ou atualize a instalação.

## Passo a passo na tela

1. Entre no painel da instalação que recebe o deploy.
2. Abra **Meu Perfil** e clique na aba **Chaves de API**. O endereço direto é `/perfil-usuario/?aba=api-tokens`.
3. Clique em **Gerar nova chave de API**.
4. Em **Nome da chave**, escreva para que ela serve e onde fica. Exemplo: `deploy - notebook da agência`.
5. Em **Expira em (dias)**, escolha **90**. É uma sugestão para chaves de deploy. A lista oferece 30, 90, 180, 365 e **Sem expiração**.
6. Em **Escopos**, marque só o necessário. **Leitura** já vem marcada: para deploy, desmarque-a e marque **Publicação**.
7. Clique em **Gerar chave**.
8. Clique em **Copiar**. A chave aparece **uma única vez**.

## Qual escopo usar

| Para quê | Escopos | Observação |
| --- | --- | --- |
| Deploy, recover, atualização do sistema, rollback e conflitos (`/_api/project/*`, `/_api/system/*`) | **Publicação** | Exige perfil de administrador |
| Integração que só consulta registros | **Leitura** | |
| Integração que cria ou altera registros | **Escrita** | Inclui leitura |
| Assistente de IA (servidor MCP) | **Assistente de IA: leitura**, **escrita** ou **exclusão** | Escolha o menor que resolva |

A chave nunca pode mais do que o seu perfil. Use uma chave para cada uso e para cada máquina: assim você revoga uma sem parar as outras.

## Onde colocar a chave

Abra o seu `dev-environment/data/environment.json` e ache o projeto dentro de `devProjects`. Coloque a chave em `api.access_token` e deixe `api.refresh_token` vazio:

```json
{
  "devProjects": {
    "meu-projeto": {
      "url": "https://exemplo.com/",
      "api": {
        "access_token": "c2f_pat_COLE_A_SUA_CHAVE_AQUI",
        "refresh_token": ""
      }
    }
  }
}
```

> [!CAUTION]
> A chave é uma senha. Não envie o `environment.json` para o Git, para e-mail nem para conversas. Não coloque a chave na URL: a API recusa com 400.

## Testar sem publicar nada

Liste os conflitos de entrega do projeto. O comando só lê e exige o mesmo acesso do deploy:

```bash
php cli/c2f.php update:conflicts meu-projeto
```

Se aparecer a lista (mesmo com zero itens), a chave funciona. Se o aviso sobre o token antigo aparecer, o projeto ainda não está usando a chave. No painel, a coluna **Último uso** da chave passa a mostrar a data.

## Revogar

Na aba **Chaves de API**, clique em **Revogar** na linha da chave e confirme. Quem usa essa chave perde o acesso na hora. Revogue se a chave vazou, se a máquina foi trocada ou se a pessoa saiu da equipe. Depois gere outra e atualize o `environment.json`.

Uma chave marcada como **Chave antiga** foi criada antes dos escopos. Ela continua valendo: nos módulos padrão, com os escopos gravados; em outras rotas da API, com o que o aviso da linha mostra. Mesmo assim, vale a pena gerar outra com escopos e revogar a antiga.

## Erros

| Código | O que significa | O que fazer |
| --- | --- | --- |
| **401** | A credencial não vale: expirada, revogada, de usuário inativo, digitada errado ou um token do OAuth antigo. **Chave de API não é renovada** | Gere outra chave e troque `api.access_token`. Com token antigo, os scripts tentam renovar uma vez; se for recusado, crie uma chave de API |
| **403** | A credencial vale, mas não pode: falta o escopo ou o perfil, ou é o token do app ou do módulo distribuído fora do seu alcance (o do app não publica; o do módulo distribuído não usa a API geral) | Gere uma chave com o escopo certo, em uma conta com perfil suficiente |
| **410** | Você usou um endereço encerrado: a página `oauth-authenticate` ou um endereço em `/_api/oauth/` (menos `/_api/oauth/refresh`, usado pelo app) | Use uma chave de API no cabeçalho `Authorization: Bearer` |

O 410 vale em instalações com o Core que traz o encerramento. Em versões anteriores, esses endereços continuam como antes.

## Se algo falhar (contingência por canal)

O autenticador antigo não é reaberto em nenhum caso.

| Canal | Sintoma | O que fazer |
| --- | --- | --- |
| Deploy | 401 ou 403 | Gere outra chave no perfil. Sem acesso ao painel, o operador usa o acesso ao servidor (SSH, onde houver) |
| App | Pede login ou a sessão não renova | Entre de novo no app |
| Módulo distribuído | O painel volta ao login | Reconecte a instalação |
| Integração de terceiro | 401 ou 410 | Emita uma chave com o menor escopo que resolva e envie por `Authorization: Bearer` |

## Veja também

- [Atualize e publique um projeto](deploy-a-project.md)
- [API OAuth2](../reference/api/oauth.md)
- [Referência de API](../reference/api/index.md)
