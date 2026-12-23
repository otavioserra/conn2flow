---
id: "BATCH-386"
req: "REQ-376"
title: "Autorização administrativa: estudo dos modelos, matrizes e plano de migração"
status: "implemented-pending-homologation"
date: "2026-12-23"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-374-sistema"
topology: "dupla"
autonomy: "autonomo_monitorado"
---

# BATCH-386 — REQ-376 / BL-113: quem é administrador e como provar

Estudo só de leitura, primeiro item da REQ-376. Nenhum código, banco, permissão ou credencial foi alterado; nenhum banco ou Lab foi consultado; nenhum teste foi executado.

- **Linhas do Core:** commit `8304c48c6` (`git show HEAD:<caminho>`), sem as alterações locais das REQs 374, 385, 378 e 375. O que só existe na worktree está marcado **(worktree)**.
- **Vizinhos:** `conn2flow-site` `5c580aa49`, `lumix` `6e625ac`, `transformamp` `9815686`.
- **[V]** = lido no código. **[I]** = inferido, falta provar em execução.
- Abreviações: `gestor.php` = `gestor/gestor.php`; `usuario.php` e `autenticacao.php` = `gestor/bibliotecas/`; `protocolo.php` = `gestor/bibliotecas/modulo-distribuido-protocolo.php`.

## Resumo para decidir

**O problema.** Hoje, administrador é quem tem o perfil `administradores`. O perfil é um número gravado na conta. Quem consegue trocar esse número, por qualquer caminho, cria um administrador. Não há segunda conferência, motivo registrado nem proteção geral do último administrador.

**A recomendação é o modelo B, com quatro condições.** B mantém uma conta por pessoa e cria uma lista separada de quem pode administrar aquela instalação. Para administrar, a pessoa precisa das duas coisas: estar na lista **e** ter a permissão no perfil.

**Por que não A** (tabelas separadas para clientes e administradores). A isola mais, mas só se também separar login, sessão, recuperação e acesso ao banco. No código atual isso significa rever 109 linhas em 20 arquivos do Core e 67 em 32 arquivos do Site que tratam `usuarios` como tabela única. O mesmo número de conta passaria a existir nas duas tabelas, tornando ambíguo o dono de páginas, pedidos e arquivos. Quem é cliente e administrador precisaria de duas contas.

**B simples não basta.** O teste de B mostrou quatro furos. Ele só resolve o problema se:

1. **O perfil administrativo inteiro depender da lista.** Se só algumas telas dependerem, um cliente trocado para `administradores` ainda abre formulários, contatos e publicações.
2. **Conta de administrador só for alterada por administrador.** Senão, basta trocar o e-mail ou a senha dele.
3. **A lista tiver um lacre calculado com segredo fora do banco.** Assim, uma linha inserida direto no banco não vale.
4. **App e painel distribuído não abrirem as telas do sistema.** O login do app não pede segundo fator hoje.

**Cuidado que muda o desenho:** o prefixo `admin-` não serve para separar administrador de cliente. O plano `cloud-nano`, vendido no Site, inclui `admin-paginas`, `admin-layouts`, `admin-templates` e `admin-arquivos`. Bloquear por prefixo tiraria acesso de cliente pagante.

**Risco principal da mudança:** trancar o administrador fora. Por isso o plano começa só observando, exige administrador confirmado antes de bloquear e mantém uma saída pelo servidor.

Faltam **sete respostas** do operador, na seção 8.

---

## 1. Como o Core reconhece administração hoje

### 1.1 Decisão de acesso

| Ponto | Onde | O que decide |
| --- | --- | --- |
| Página e AJAX do painel | `gestor.php:3353-3361` → `gestor_permissao()` 2123 → `gestor_permissao_modulo()` 1965 | Módulo da página ligado ao perfil da conta (2078-2107). Página marcada `sem_permissao` não passa por aqui |
| Operação dentro do módulo | `gestor_acesso()` `gestor.php:2361` | Módulo + operação. **Operação não cadastrada equivale a ter o módulo** (2449-2453) |
| Onde operações são conferidas | 61 linhas em 12 arquivos | `admin-atualizacoes`, `admin-plugins`, `admin-arquivos`, `admin-cron`, `variables`, `modulos-operacoes`, `usuarios` e `usuarios-perfis` não chamam `gestor_acesso()`: ter o módulo é ter tudo |
| `admin-environment` | `admin-environment.php:1182` | Chama `gestor_acesso('salvar')`, mas `salvar` não está na semente de operações: cai na regra do módulo |
| Perfil da conta | `gestor_usuario()` `gestor.php:2276-2328` | Lido do banco a cada requisição. Troca de perfil vale na requisição seguinte |

Quatro fatos com efeito no desenho [V]:

- **O status do perfil não é conferido** nas duas funções centrais (`gestor.php:2085`, `2410`): perfil inativo continua concedendo.
- **O status da conta própria não é conferido na sessão web** (`gestor.php:1870-1920`; o próprio comentário em `usuario.php:1628` diz isso). A tela de usuários compensa apagando sessões (`usuarios.php:905`, `922`). Mudança por outro caminho não encerra a sessão.
- **Permissão é ligada ao nome textual do perfil, sem idioma.** O número do perfil muda por idioma: a semente cria `administradores` em inglês e em português.
- **Página sem módulo** libera qualquer conta autenticada (`gestor.php:1973`).

### 1.2 Quem é "administrador", conforme o trecho

| Critério | Onde | Observação |
| --- | --- | --- |
| Nome `administradores` | 22 linhas em 9 arquivos (seção 4.3); metade em `protocolo.php` (406, 409, 653, 680, 763, 811, 988-1034) | Libera acesso direto ao Central, reconexão e todos os módulos distribuídos |
| Nome, no último administrador | `usuario-exclusao.php:126-133` | **Só na autoexclusão.** `usuarios_status()` 893 e `usuarios_excluir()` 913 não conferem |
| Número do perfil em `AUTH_API_ALLOWED_PROFILES` | `usuario.php:843-873`; emissão em `perfil-usuario.php:1777`, `4731`, `4744` | Padrão `1`, número que depende da ordem da semente e do idioma |
| Conta nº 1 | Demo (`demo.php:231`, `demo-snapshot.php:228`, `demo-sqlite.php:24`), instalador (`Installer.php:1360`, `1396`) e padrão de `auth-cookie-generator.php:73` | No Site, `host-manager-domain.php:1228` também trata a conta 1 como dona |
| Perfil `0` | `lumix/gestor/project/hooks/controllers/dashboard.hooks.php:15`, `43` | Trata o operador delegado (número 0) como administrador **para o layout do painel** |

### 1.3 Outros canais

| Canal | Como reconhece | Onde |
| --- | --- | --- |
| **Gestor delegado (host antigo)** | `id_hosts` + `gestor_perfil`; sem perfil próprio, herda o do dono | `gestor.php:1992-2074`; `autenticacao.php:1398-1436`. `gestor_acesso()` **ignora** esse caminho. As tabelas `hosts` e `usuarios_gestores_perfis*` não são criadas pelas migrations do Core: caminho legado |
| **Membro de equipe** | Permissão do membro **∩** a do titular, recalculada na hora | `usuario.php:1805`; bloqueio em 1634. O titular distribui tudo que tem, menos `equipe` e `perfil-usuario` (1831-1847), **inclusive módulo de sistema** |
| **REST** | OAuth ou PAT + escopo + perfil | `api.php:175-300`. Rotas atendidas por hook só passam por `gestor_acesso()` se o token for PAT granular (1738) |
| **Deploy e atualização por API** | Número do perfil + escopo `deploy` | `api.php:209-221` |
| **MCP** | PAT + escopo + `gestor_acesso()` | `mcp.php:381-408` |
| **App** | Senha → token `mobile`. **Sem segundo fator** | `api-auth.php:242-330` |
| **Distribuído, dono do site** | Token do Central + perfil da conta **no Central** | `modulo-distribuido.php:815`; `autenticacao.php:1356`. Ao abrir o iframe, cria sessão web no Central com método `distributed` (`protocolo.php:1347`) |
| **Distribuído, delegado** | Módulo e operações assinados; sem conta no Central | `protocolo.php:1277`; `gestor.php:1969`, `2278`, `2363` |
| **CLI** | Acesso ao servidor ou chave SSH | `auth-cookie-generator.php` cria sessão para qualquer conta; nome não encontrado cai na conta 1 |
| **Cron** | Sistema operacional, sem pessoa | `gestor/cron.php`. Disparo manual pelo painel usa o módulo `admin-cron` |
| **Instalador** | Grava a conta 1 e dá o perfil `administradores` se estiver vazio | `Installer.php:1360-1396`. Falha vira só aviso (1399) |
| **Plugins e hooks** | Código confiável, com o mesmo poder do Core | Plugin pode semear módulos em qualquer perfil (`atualizacao-plugin-banco-de-dados.php:342`) e inserir conta nova (350-352) |

### 1.4 Quem consegue trocar o perfil de uma conta

| Caminho | Onde | Recusa destino privilegiado? |
| --- | --- | --- |
| Tela de usuários | `usuarios.php:145` (criar), `466` (editar) | **Não.** Vale também para a própria conta |
| Permissões do perfil | `usuarios-perfis.php:253`, `720`, `800` | **Não.** Quem tem o módulo amplia o próprio perfil |
| Equipe | `usuario.php:2118`, `2166`, `2200` | Sim: só perfil daquela equipe |
| Cadastro público e convite | `cadastro-publico.php` **(worktree)** | Sim (REQ-374) |
| Troca de plano (Site) | `user-subscription.php:229-259` | **Não.** Protege quem já é administrador, mas não confere o destino |
| Primeira ativação da assinatura (Site) | `hooks-usuario-ativacao.php:173-181` | Sim, na ativação inicial |
| Host Manager (Site) | `host-manager-domain.php:1280-1330` | **Não.** O comentário diz que promover consumidor "segue livre" |
| Cliente de agenda → usuário (Site) | `scheduling-clients.site.php:13-49`, tela em `scheduling-clients.php:34-41` | **Não.** Lista todos os perfis ativos |
| Atualização e sementes | `usuarios` é só inserção (`atualizacoes-banco-de-dados.php:697`, `916`) | Não troca conta existente. **Pode** acrescentar módulo a um perfil |

---

## 2. Matriz perfil × canal

"Sistema" = classe S da seção 3. "Com vínculo" = conta incluída na lista de administradores daquela instalação.

| Quem | Hoje | A (tabelas separadas) | B (lista de concessões) |
| --- | --- | --- | --- |
| **Administrador, painel** | Tudo do perfil | Mantém, com conta nova na tabela administrativa e outro login | Mantém **com vínculo**. Sem vínculo, só área pessoal |
| **Administrador que também é cliente** | Uma conta | Duas contas; vínculos com pedidos e assinaturas ficam na de cliente | Uma conta |
| **Gestor delegado (host antigo)** | Herda o perfil do dono | Precisa ser classificado conta a conta | Mantém conteúdo. Perde sistema: herança não concede |
| **Membro de equipe** | Até tudo que o titular tem | Titular administrativo teria de ter equipe em outra tabela | Mantém conteúdo. Perde sistema (pergunta 3) |
| **Perfil personalizado com módulo de sistema** | Acesso ao módulo | Conta teria de migrar | Mantém **com vínculo**; sem ele, só área pessoal |
| **Cliente com `admin-paginas` etc. (`cloud-nano`)** | Acesso restrito ao que é dele | Precisa de exceção: cliente usando tela administrativa | **Mantém**, porque são telas de conteúdo |
| **Consumidor** | Área própria | Mantém | Mantém |
| **Conta inativa** | API recusa. Sessão web só cai se for apagada | Recusar explicitamente | Vínculo não vale para conta inativa; conferido a cada requisição |
| **Instalador** | Conta 1 + perfil | Cria conta administrativa | Cria conta, perfil **e vínculo**; sem vínculo, a instalação falha com erro |
| **CLI por servidor/SSH** | Total | Mantém | Mantém. `auth:cookie` abre sessão da conta escolhida, sujeita ao vínculo dela |
| **Cron** | Total, sem pessoa | Mantém | Mantém. Disparo manual pelo painel exige vínculo |
| **PAT comum** | Escopo ∩ perfil (granular) | Tokens de administrador precisam ser reemitidos | Mantém conteúdo. Token do dono sem vínculo perde sistema |
| **PAT de deploy** | Número do perfil + `deploy` | Reemitir | `deploy` + vínculo ativo do dono |
| **PAT do Host Manager** | PAT legado do administrador do cliente | Provisionar em outra tabela | Mantém se o provisionamento também criar o vínculo. **Senão, a atualização remota para** |
| **App** | Leitura e escrita conforme o perfil | Login do app teria de escolher a tabela | Mantém conteúdo. Nunca sistema |
| **Distribuído, dono** | Nome `administradores` no site do cliente | Nova identidade no cliente e no Central | Exige vínculo **no site do cliente**. No Central continua sendo cliente |
| **Distribuído, delegado** | Módulo e operações assinados | Mantém | Mantém; módulos do catálogo não são de sistema |

---

## 3. Operações administrativas propostas

Três classes, declaradas no manifesto do módulo e lidas por uma função única. **O nome do módulo não define a classe.**

| Classe | O que entra | Exigência |
| --- | --- | --- |
| **S — Sistema** | O que muda quem manda, o que executa ou como a instalação funciona | Vínculo ativo + permissão do perfil + escopo, quando houver token |
| **C — Conteúdo e operação** | Páginas, publicações, formulários, pedidos | Como hoje. **Se o perfil for administrativo, também exige vínculo** |
| **P — Pessoal** | Próprio perfil, próprias sessões, painel inicial | Login |

**Perfil administrativo** é o `administradores` ou qualquer perfil que contenha ao menos um módulo S. Conta com esse perfil e sem vínculo fica apenas com P. Essa regra é o que impede o consumidor promovido por engano de ver contatos e formulários.

| Operação S | Módulos ou rotas | Guarda adicional |
| --- | --- | --- |
| Contas de terceiros | `usuarios` | Senha recente para e-mail, senha, status ou perfil de quem tem vínculo |
| Perfis e permissões | `usuarios-perfis`, `modulos`, `modulos-grupos`, `modulos-operacoes` | Senha recente; prévia da REQ-380 |
| **Conceder e revogar administração** | Tela nova e CLI | Operação própria, senha recente, motivo, sem agir sobre si mesmo |
| Ambiente, segredos e chaves | `admin-environment` | Senha recente em chaves, `AUTH_API_ALLOWED_PROFILES` e métodos de login |
| Código e atualização | `admin-atualizacoes`, `admin-plugins`, `/_api/project/*`, `/_api/system/*` | Escopo `deploy` na API |
| Rotinas | `admin-cron` | Execução automática não depende de pessoa |
| Comunicação da instalação | `admin-comunicacao` | — |
| Textos do sistema | `variables` | — |
| Uso de IA da instalação | `admin-ia`, `admin-modos-ia` | Confirmar com a lista de clientes que usam |
| Host Manager e outros módulos centrais de projeto | Declarados pelo projeto | Manifesto do projeto |

Ficam em **C**: `admin-paginas`, `admin-layouts`, `admin-componentes`, `admin-templates`, `admin-arquivos`, `admin-categorias`, `admin-prompts-ia`, `dashboard-pages`, `menus`, `forms*`, `galleries`, `publisher*`, `pages-index`, `contatos`, `cookie-consent`.

- `admin-layouts` e `admin-componentes` alteram HTML e scripts vistos por administradores. São C por compatibilidade com clientes, mas o acesso **sem restrição de dono** merece entrar em S numa etapa posterior.
- A lista de `cadastro_publico_modulos_privilegiados()` **(worktree)** é propositalmente mais larga, porque decide quem pode se cadastrar sozinho. As duas devem morar juntas, sem virar uma só.
- **Módulo sem classe declarada:** tratado como C e registrado na observação. Os do Core são todos declarados; um teste deve falhar se faltar algum.

**Onde guardar.** Uma função, `admin_vinculo_ativo($id_usuarios)`, e uma decisão, `admin_autorizar($usuario, $modulo, $canal)`, chamadas dentro de: `gestor_permissao_modulo()`, `gestor_acesso()`, `autenticacao_distribuido_verificar_permissao_modulo()` e `usuario_api_rota_privilegiada_autorizada()`. Rotas de API atendidas por hook precisam da mesma decisão em `api_handle_modulo()`, pois hoje podem não passar por `gestor_acesso()`. Menu e botões apenas refletem a decisão.

---

## 4. Comparação A × B

### 4.1 Eixos do BL-113

| Eixo | A — tabelas independentes | B — identidade única + concessões | Vantagem |
| --- | --- | --- | --- |
| **Login** | Dois logins ou uma tela que descobre a tabela. Permite cookie e endereço próprios | Um login. A administração é conferida depois | A no isolamento; B no uso |
| **E-mail compartilhado** | Mesmo e-mail em duas contas: qual senha vale, qual recuperar | Uma conta | B |
| **Recuperação** | Pode ser independente; dobra telas e e-mails | Mantém. Quem toma o e-mail toma a conta: depende da REQ-377 | A, se for de fato separada |
| **Suporte** | Atendente precisa saber qual das duas contas | Uma ficha com indicação de acesso administrativo | B |
| **App** | Escolher tabela no login e no token | Sem mudança de contrato; barrar S | B |
| **API e PAT** | `sub` e `id_usuarios` deixam de ser únicos; reemitir tokens | Token igual; confere vínculo do dono | B |
| **Distribuído** | Mudar operador local, conta do Central e chamadas | Trocar comparação por nome pela função única | B |
| **Plugins e projetos** | `gestor_usuario()` passa a poder devolver dois tipos de conta | Contrato de `gestor_usuario()` preservado | B |
| **Migração** | Mover contas, refazer vínculos, sessões e tokens | Acrescentar uma tabela; nada é movido | B |
| **Reversão** | Difícil após o primeiro registro novo | Voltar para observação; tabela fica | B |
| **Esquecimento no código** | Área nova nasce fechada para clientes | Módulo novo sem classe nasce como hoje | **A** |
| **Banco com escrita indevida** | Só protege com usuário de banco separado | Lacre recusa linha forjada, mas não impede trocar senha ou e-mail | Empate sem banco separado |
| **Esforço relativo [I]** | **4 a 6** | **1** | B |

### 4.2 Pontos afetados

| | Core | Site | Lumix |
| --- | --- | --- | --- |
| Linhas/arquivos que tratam `usuarios` como tabela (A) | 109 / 20 | 67 / 32 | 11 / 7 |
| Chamadas a `gestor_usuario()` (A, revisar) | 100 / 37 | 100 / 54 | 46 / 24 |
| Migrations com coluna que aponta para conta (A) | 36 arquivos | 38 arquivos | 4 arquivos |
| Comparações por nome `administradores` (B) | 22 / 9 | 17 / 10 | 7 / 4 |
| Uso de `AUTH_API_ALLOWED_PROFILES` (B) | 15 / 4 | 0 | 0 |

`transformamp` não tem ocorrência PHP dessas buscas no código versionado.

**Pontos de B no Core:** as quatro funções da seção 3; `api_handle_modulo()`; emissão de PAT (`perfil-usuario.php:4731`, `4744`); `api_auth_resolver_perfil()` (`api-auth.php:158`); `protocolo.php`; último administrador (`usuario-exclusao.php:126`); gravadores (`usuarios.php`, `usuarios-perfis.php`, `usuario.php` da equipe); instalador e Demo. **No Site:** provisionamento e PAT (`orchestrator-provisioning.php:415-460`), `host-manager-domain.php`, troca de plano, clientes de agenda. **No Lumix:** `gestor.hooks.php:159-178` e `dashboard.hooks.php`.

### 4.3 Como reproduzir as contagens

```bash
# Na worktree conn2flow-req374; para os vizinhos, trocar R.
R=.
EXC="':!*/tests/*' ':!*/vendor/*' ':!gestor/db/migrations'"
ALVO="'gestor/*.php' 'gestor-instalador/*.php' 'cli/*.php' 'cli/src'"
conta(){ eval "git -C $R grep -nE \"\$1\" HEAD -- $ALVO $EXC" | wc -l
         eval "git -C $R grep -lE \"\$1\" HEAD -- $ALVO $EXC" | wc -l; }
conta "(tabela' *=> *'usuarios'|[\"']usuarios[\"'] *,|(FROM|INTO|UPDATE|JOIN) usuarios( |\"|\$|'))"
conta "gestor_usuario\(\)"
conta "gestor_acesso\("
conta "['\"]administradores['\"]"
conta "AUTH_API_ALLOWED_PROFILES|usuario_api_perfis_privilegiados"
git -C $R grep -lE "'(id_usuarios[a-z_]*|user_id|usuario_id)'" HEAD -- gestor/db/migrations | wc -l
```

São contagens de texto: incluem comentários e a definição da função, e podem perder SQL montado em partes. Servem para comparar tamanho, não como lista de tarefas.

---

## 5. Simulação: consumidor recebe perfil privilegiado

Nada foi executado; é a leitura do caminho no código. "B" já inclui as quatro condições.

| Passo | Hoje | A | B |
| --- | --- | --- | --- |
| **1. Tela de usuários** | `usuarios.php:466` aceita qualquer perfil. `:520` apaga as sessões. No novo login, `gestor.php:2092` encontra os módulos → **administrador** | A tela de clientes não cria administrador. Mas quem administra clientes continua podendo mudar os direitos deles | A gravação exige vínculo de quem edita. Mesmo gravado, `administradores` sem vínculo → **só área pessoal** |
| **2. SQL direto em `usuarios`** | `gestor_usuario()` lê o perfil novo na **requisição seguinte**, com a sessão aberta → **administrador imediato** | A coluna de perfil do cliente não vale na área administrativa. Quem escreve na outra tabela com o mesmo acesso ao banco → **administrador** | Perfil sozinho não vale. Linha forjada na lista cai no lacre. **Restam** trocar senha ou e-mail de um administrador real |
| **3. Troca de plano** | `user-subscription.php:229-259` grava o perfil do plano sem conferir o destino. Se um plano apontar para `administradores` → **administrador**, sem encerrar sessão | Plano só alcança a tabela de clientes | Conta fica sem administração. O assinante perde as telas de conteúdo até o plano ser corrigido: falha visível, não invasão |
| **4a. Semente em `usuarios`** | Só insere; não altera conta existente (`atualizacoes-banco-de-dados.php:916`) → sem efeito | Igual | Igual |
| **4b. Semente que dá módulo S a `consumidores`** | Chave perfil+módulo é inserida → **todos os consumidores ganham o módulo** | Barrado se a área administrativa só aceitar a outra tabela | `consumidores` passa a contar como perfil administrativo e, sem vínculo, fica só com P. **Seguro, mas derruba o conteúdo de todos** |

**O que o caso 4b exige:** o atualizador deve recusar semente que dê módulo S a perfil não administrativo, com aviso, em vez de deixar o problema aparecer para os clientes.

**Depois de desfazer a troca:** o perfil é relido a cada chamada, então o acesso cai junto. PATs criados no intervalo continuam existindo. Por isso a revogação precisa encerrar credenciais, não só mudar o perfil.

---

## 6. Plano de migração do modelo B

Só descrição. Nenhuma migration foi escrita.

### 6.1 Esquema em texto

Tabela `usuarios_administracao`, uma linha por concessão, nunca apagada:

| Campo | Uso |
| --- | --- |
| identificador; conta | Conta em `usuarios`. **Sem senha, e-mail ou segredo** |
| instalação | Identificador fixo gravado no `.env`, não o domínio. Copiar só o banco não transporta administradores |
| estado e vigente | `ativo` ou `revogado`; índice único garante uma concessão vigente por conta e instalação |
| origem | `instalador`, `cli`, `painel`, `confirmacao` ou `host-manager` |
| autor, motivo, início | Quem concedeu, por quê e quando |
| encerramento | Quem revogou, motivo e quando |
| versão e lacre | HMAC dos campos com segredo do servidor. Mesmo princípio de `usuarios_tokens` (`gestor.php:1868`) |

Limite do lacre: quem escreve no banco pode recolocar uma linha antiga válida. Trilha em arquivo de log fora do banco ajuda a detectar.

**Regra:** conta ativa **e** vínculo vigente com lacre válido **e** perfil ativo com a permissão **e** escopo ou canal permitido. Erro de leitura em modo bloqueio recusa.

### 6.2 Fases

| Fase | O que acontece | Só avança se |
| --- | --- | --- |
| **0. Correções sem mudança de modelo** | Itens da seção 9 que independem desta decisão | Requisição própria |
| **1. Simulação em leitura** | Comando de CLI lista: contas com perfil administrativo, perfis que contêm S, membros de equipe com S, PATs com `deploy`, módulos sem classe. Mostra quem manteria e quem perderia. Não grava | Operador revisou a lista de cada instalação |
| **2. Estrutura e observação** | Cria a tabela vazia. O sistema decide como hoje e registra o que B recusaria: conta, módulo, canal, dia. Sem dados pessoais | Tabela e registro funcionando |
| **3. Confirmação** | Concessões feitas uma a uma, com motivo. **Nenhuma automática por nome de perfil** | Ao menos um administrador confirmado conseguiu entrar e abrir Usuários e Ambiente |
| **4. Bloqueio nos Labs** | Liga em um Lab por vez | Testes da REQ-376 e período combinado sem recusa inesperada |
| **5. Demais instalações** | Uma por vez, com autorização própria | Vínculo provisionado antes de ligar |
| **6. Limpeza** | Remove comparações por nome e o uso do número do perfil para deploy | Todas as instalações em bloqueio |

O modo (`observacao` ou `bloqueio`) fica no `.env`. O sistema **se recusa a ligar o bloqueio** sem administrador confirmado e utilizável.

### 6.3 Primeiro administrador

- **Instalação nova:** o instalador cria conta, perfil e vínculo na mesma transação e nasce em bloqueio. Falha interrompe a instalação; hoje é só aviso.
- **Tenant do Host Manager:** `ensure_admin_profile` passa a criar também o vínculo, antes de emitir o PAT. O lacre exige o segredo do cliente: melhor chamar a CLI do próprio tenant do que repetir a regra em SQL.
- **Atualização:** concessão pela CLI. Onde não há acesso ao servidor, tela de uso único, visível só enquanto não existir vínculo, para quem já tem acesso administrativo efetivo, com senha recente e aviso por e-mail aos demais candidatos.
- **Demo:** recebe o vínculo no empacotamento.

### 6.4 Último administrador e concorrência

"Último" significa o último **utilizável**: conta ativa, vínculo vigente, perfil ativo com acesso a Usuários e Perfis.

1. Toda operação que possa reduzir esse número usa a mesma função: revogar, inativar ou excluir conta, autoexclusão, trocar perfil, editar permissões e desativar perfil.
2. Ela abre transação, obtém uma trava única da instalação, **reconta depois da trava**, grava e confirma. Dois administradores revogando um ao outro: o segundo é recusado.
3. MariaDB/MySQL usam trava de linha ou `GET_LOCK`, já usado em `usuario.php:2041`. SQLite precisa de transação de escrita imediata, pois não tem `GET_LOCK`.
4. Trava não obtida recusa a operação.

SQL direto não passa por essa função. A saída é a CLI no servidor, com motivo registrado.

### 6.5 Ao revogar

Na mesma transação: encerrar vínculo, apagar `usuarios_tokens` e `oauth2_tokens` da conta e revogar PATs com `deploy`. Os demais PATs perdem S imediatamente, pois o vínculo é conferido a cada chamada. Contexto distribuído aberto dura até vencer: conferir o vínculo ao abrir e, no site do cliente, a cada quadro. Reativar conta **não** devolve vínculo nem PAT.

### 6.6 Reversão

| Situação | Ação |
| --- | --- |
| Recusa inesperada | Voltar para `observacao`. Efeito imediato, sem perder concessões |
| Ninguém entra | CLI no servidor concede com motivo |
| Voltar o Core | A tabela fica sem uso; o Core anterior a ignora e **volta à regra antiga do perfil** |
| Troca do segredo do servidor | Refazer os lacres pela CLI antes de voltar ao bloqueio |

### 6.7 Efeito nas outras requisições

| REQ | O que muda |
| --- | --- |
| **377 (segundo fator)** | Passa a ter alvo claro: exigir de quem tem vínculo, não de quem tem certo nome de perfil. Deve cobrir o login do app. Sem ela, B ainda depende de uma senha |
| **379 (central de segurança)** | Mostrar "você administra esta instalação", desde quando e por quem. PATs com `deploy` ganham destaque |
| **380 (usuários e perfis)** | Filtro "administração efetiva" e prévia usam `admin_autorizar()`. A proteção do último administrador é a da seção 6.4, sem segunda implementação |

Ordem sugerida: 376 até a fase 3 → 377 → bloqueio → 380 e 379. Com um fator fraco, ligar o bloqueio já traz ganho; só não deve ser tratado como conclusão.

---

## 7. Riscos e recomendação

**Recomendação: B, com as quatro condições do resumo.** Sem elas, B melhora pouco e dá falsa segurança.

### Onde a recomendação foi contestada

| Argumento contra B | Resultado |
| --- | --- |
| "Uma conta só: invadir a do cliente é invadir a do administrador" | **Procede.** A também sofre se usar mesmo e-mail e mesma recuperação. Mitigação: REQ-377 e senha recente em ação S |
| "Conferir só algumas telas deixa outras abertas" | **Procede.** Originou a regra do perfil administrativo inteiro |
| "Módulo novo esquecido nasce aberto" | **Procede em parte.** A é melhor aqui. Mitigação: classe obrigatória no Core por teste |
| "Quem escreve no banco vence" | **Procede para os dois.** O lacre reduz; não elimina |
| "Administrador navega no site público com sessão poderosa" | **Procede.** A com endereço próprio é melhor. Pode ser acrescentado a B depois |
| "A é mais limpo para começar do zero" | Verdade para produto novo; aqui há 36 + 38 + 4 migrations apontando para contas |

### Riscos de B

| Risco | Gravidade | Mitigação |
| --- | --- | --- |
| Trancar todos fora | Alta | Recusar bloqueio sem administrador utilizável; volta por `.env`; CLI |
| Tirar tela de cliente pagante | Alta | Classe por declaração, observação e caso `cloud-nano` em teste |
| Parar atualização remota dos clientes | Alta | Provisionar vínculo antes de ligar |
| Classe errada em módulo de projeto | Média | Observação e revisão por projeto |
| Mais consultas por requisição | Baixa | Memorizar só durante a requisição; nunca na sessão |

### O que mudaria a recomendação para A

1. Exigência contratual ou legal de identidades administrativas separadas.
2. Decisão de pôr o painel em outro endereço **com outro usuário de banco**. Sem isso, A não entrega o isolamento que justifica o custo.
3. Observação mostrando muitos módulos de projeto impossíveis de classificar.
4. Poucos administradores que também são clientes **e** a decisão de reescrever conta, sessão e API por outro motivo.

### Não verificado

Quantidade real de administradores e perfis por instalação; planos que apontem para perfil privilegiado; uso real de `hosts`; instalações com equipe ligada no perfil administrativo; comportamento em execução. A fase 1 responde a essas dúvidas.

---

## 8. Decisões para o operador

| # | Pergunta | Recomendação | Se disser sim | Se disser não |
| --- | --- | --- | --- | --- |
| **1** | Manter **uma conta por pessoa** e criar uma lista separada de administradores (B)? | **Sim** | Ninguém troca de login; mudança gradual | Vamos para contas separadas (A): 4 a 6 vezes o trabalho, dois logins para quem também é cliente |
| **2** | Quem tem perfil de administrador, mas **não está na lista**, fica só com a área pessoal? | **Sim** | Promoção por engano não abre nada | Continua vendo contatos, formulários e publicações; só o sistema fica fechado |
| **3** | **Membro de equipe** fica proibido de administrar o sistema? | **Sim** | Quem precisar vira conta própria, fora da equipe | O titular poderia trocar a senha do membro e usar o acesso dele |
| **4** | Nas instalações atuais, cada administrador é **confirmado por você**, em vez de incluir todos automaticamente? | **Sim** | Leva alguns minutos por instalação e elimina administradores esquecidos | Mais rápido, mas mantém quem já não deveria ter acesso |
| **5** | App e painel distribuído ficam **sem acesso às telas do sistema**, mesmo para administrador? | **Sim** | Sistema só pelo painel da própria instalação ou por PAT de deploy | O login do app, hoje só com senha, abriria caminho ao sistema |
| **6** | Observar por **7 dias em cada Lab** antes de bloquear? | **Sim** | Dá para ver quem seria barrado antes de barrar | Bloqueio imediato, com mais chance de surpresa |
| **7** | A **fase 0** (corrigir já as falhas da seção 9) vira requisição própria, antes da mudança maior? | **Sim** | Falhas atuais fecham mais cedo | Elas ficam abertas até o bloqueio |

As respostas 1 a 5 definem o desenho. As 6 e 7 definem a ordem. Autorizar o desenho não autoriza produção.

---

## 9. Vulnerabilidades atuais encontradas

Nenhuma foi corrigida ou explorada. Gravidade estimada pela leitura.

| # | Gravidade | Achado | Evidência | Condição |
| --- | --- | --- | --- | --- |
| V1 | **Alta** | Quem tem o módulo `usuarios` promove qualquer conta, inclusive a própria, ou troca senha e e-mail de administrador | `gestor/modulos/usuarios/usuarios.php:145`, `466`, `481-485` | Perfil personalizado ou membro de equipe com o módulo |
| V2 | **Alta** | Quem tem `usuarios-perfis` acrescenta qualquer módulo ao próprio perfil | `gestor/modulos/usuarios-perfis/usuarios-perfis.php:253`, `720`, `800` | Idem |
| V3 | **Alta** | Converter cliente de agenda em usuário aceita qualquer perfil ativo, inclusive `administradores`; o e-mail do cliente define a senha | `conn2flow-site/gestor/modulos/scheduling-clients/scheduling-clients.php:176`; `scheduling-clients.site.php:31-49` | Ter o módulo. A operação não está no catálogo delegado, o que deve barrar o delegado [I] |
| V4 | **Média/alta** | Troca de plano grava o perfil do plano sem recusar destino privilegiado; o cadastro do plano também não recusa | `conn2flow-site/gestor/modulos/user-subscription/user-subscription.php:229-259`; `subscriptions-plans.php:1481`, `1727` | Plano configurado com perfil privilegiado |
| V5 | **Média** | Login do app não pede segundo fator, mesmo de administrador | `gestor/controladores/api/api-auth.php:242-330` | Senha conhecida. Alcance: API conforme o perfil |
| V6 | **Média** | É possível inativar ou excluir o último administrador pela tela de usuários | `usuarios.php:893`, `913`; proteção só em `usuario-exclusao.php:126` | Operador com o módulo |
| V7 | **Média** | Sessão web não confere conta inativa | `gestor/gestor.php:1870-1920`; `usuario.php:1628` | Inativação fora da tela, por SQL ou outro módulo |
| V8 | **Média** | Perfil inativo continua concedendo acesso | `gestor.php:2085`, `2410` | Perfil desativado sem trocar as contas |
| V9 | **Média** | Titular pode distribuir módulos de sistema à equipe | `usuario.php:1831-1847` | Equipe ligada em perfil que tenha esses módulos |
| V10 | **Baixa/média** | Deploy depende do número do perfil. Se o número 1 não for o administrador, a permissão vai para o perfil errado; o administrador em português pode ficar sem ela | `usuario.php:844`; semente `UsuariosPerfisData.json` | Ordem de criação dos perfis |
| V11 | **Baixa** | Renomear o administrador inicial muda o identificador; a atualização seguinte pode inserir de novo a conta-semente, ativa, com senha padrão pública e **sem perfil** | `usuarios.php:418-429`; `gestor/db/data/UsuariosData.json` | [I] Falta reproduzir |

V1, V2, V3, V4, V6, V7 e V8 podem ser corrigidas antes da decisão entre A e B, sem mudar o modelo.

# Implementação (Onda 5, REQ-422 / BATCH-432, 2026-12-23)

O estudo acima fica como foi aprovado. Daqui em diante está o que foi construído do modelo B, sempre em modo `observacao`: nada é recusado a mais do que antes, e as recusas que haveria são contadas. **Publicado só em `dev1-conn2flow.local`, em 23/12/2026**; ver "Publicação e provas no dev1", no fim. As seções anteriores a ela registram o que cada etapa tinha executado até ali.

## Fundação

- **Biblioteca `administracao-vinculo.php`:** modo, classes de módulo (`S` governa a instalação, `C` é operação comum, `P` é pessoal), lacre HMAC, leitura do vínculo e a decisão `admin_autorizar()`.
- **Tabela `usuarios_administracao`:** migration `20261223210000`, que pode rodar de novo sobre a tabela existente. No máximo um vínculo em vigor por conta e instalação; o histórico fica.
- **Conceder, revogar e mudar o modo:** em `autoridade-administrativa.php`, com a trava, a transação e a proteção do último administrador que já existiam. O modo só liga com um administrador vinculado que consiga entrar. Voltar a `observacao` funciona sem o banco e limpa o escopo de prova.
- **`.env`:** `ADMIN_AUTORIZACAO_MODO`, `ADMIN_AUTORIZACAO_CONTAS` e `INSTALACAO_ID` não podem ser gravadas pela tela Ambiente nem por gravador genérico. Valor desconhecido no modo vale como bloqueio e vai para o log.

## Pontos de decisão

`admin_autorizar()` só é chamada depois do "sim" das regras de hoje: transforma "sim" em "não", nunca o contrário, e só em bloqueio.

| Ponto | O que muda em bloqueio |
|---|---|
| `gestor_permissao_modulo()` e `gestor_acesso()` | Módulo `S` exige vínculo. Perfil administrativo sem vínculo fica só com a área pessoal e o dashboard. Operador delegado pelo canal distribuído nunca abre `S` |
| `autenticacao_distribuido_verificar_permissao_modulo()` | O canal distribuído nunca abre `S` |
| `gestor_perfil_permissao_sql()` | Menus e listas escondem o que seria recusado. As consultas que decidem acesso não usam esse corte, para a recusa ser contada |
| `gestor_usuario()['perfil_slug']` | Fica vazio no perfil administrativo sem vínculo, como já ficava no perfil inativo. `administradores` fica vazio também para sessão do canal distribuído, membro de equipe e conta de host, mesmo com vínculo na conta ou no titular |
| `api_handle_modulo()` | Vale para todo token. A chave antiga, que não passava por RBAC nas rotas por gancho, recebe 403 em `S` sem vínculo |
| `api_authenticate_privilegiado()` e tela de chaves | Publicar pela API e oferecer o escopo `deploy` exigem vínculo |
| Pacote da Demo no dashboard | Exige `perfil_slug` de administrador e a decisão de um módulo `S` |
| Exclusão da própria conta | O vínculo termina na mesma transação que inativa a conta, antes do gancho em que o projeto limpa os dados. Se essa transação falhar, nada mudou e o projeto não foi chamado |

- **Canal real na API:** a credencial aceita fica em `$_GESTOR['api-identidade']`. Conta relida do banco deixou de ser tratada sempre como app: chave de API é `pat`, sessão do app é `app`, qualquer outro token é `distribuido`.
- **Contagem:** é gravada uma vez, no fim da requisição, em `api_rate_limits` (`OBS:` o que haveria, `REC:` o que houve), com as chaves em ordem. Não entra na transação de quem pediu a decisão. Só o uso conta: a página do próprio módulo, uma ação (AJAX ou formulário), a API e o canal distribuído. Menu, atalhos e consultas de permissão não contam.
- **Custo em observação:** no uso de um módulo, até três leituras por requisição: conta, vínculo e, em módulo `S`, a sessão. A lista de módulos `S`, com o filtro do projeto, é montada uma vez por requisição. Perguntas de exibição não leem nada novo.
- **Situação da conta e do perfil:** vem de `gestor_conta_ativa()` e `gestor_perfil_vigente()` quando existem, com os filtros do projeto.

## Evidências da fundação e dos pontos

| Verificação, depois das correções da R1 e da R2 | Resultado |
|---|---|
| Matriz de observação contra o HEAD, SQLite e MariaDB 11.8: 586 pedidos em 4 situações (sem vínculo, com vínculo, sem a tabela, sem tabela e sem contagem), com a topbar, mais 10 autoexclusões | 0 diferenças nos dois bancos |
| `AdministracaoVinculoReq376IntegracaoTest`, SQLite | 19 passaram |
| REQ-376 e vizinhos 323, 380, 404, 405, 410, 413, central de segurança, plugins e redirecionamento, MariaDB 11.8 | 72 passaram |
| Vizinhos no Windows (sessão, hierarquia, perfis, exclusão, API, módulos distribuídos, segurança, Demo, REQ-376) | 1048 executados: 972 passaram, 76 pulados, 0 falhas |
| Vizinhos da R2 no Windows (297, 406, api-crud, topbar, MCP, 131, 354, guarda estática) | 240 executados: 236 passaram, 4 pulados, 0 falhas |
| `DemoWasmBundleTest` | 2 falhas na última execução, antes da R1: falta `administracao-vinculo.php` e hashes em `cli/demo-wasm.allowlist`, derivado do fechamento |
| Suíte completa, Lab e navegador | Não executados |

`AdministracaoPontosProcesso.php` executa as funções reais do painel, do canal distribuído, da API e das telas. Os testes cobrem observação, bloqueio total, prova parcial e tabela ausente.

**Limites conhecidos:**

- Se o projeto falhar ao limpar os dados na exclusão da conta, ela volta ativa e sem o vínculo. Perde poder, nunca ganha: outro administrador concede de novo.
- A régua de "quem consegue entrar" usa os métodos de entrada do Core e não consulta o filtro `entrada.decidir`. Administrador que entra por login próprio de um projeto não é contado, e `admin:mode bloqueio` recusaria ligar.
- No escopo de prova, só as contas listadas e as equipes delas sofrem o bloqueio. É demonstração, não proteção.
- A recusa de semente conhece os módulos `S` do Core. Não cobre os que um projeto acrescenta pelo filtro `itens-sensiveis`, porque os atualizadores não carregam os filtros.
- O Site ainda compara `administradores` direto do banco em `usuarios-perfis.hooks.php:54` e `orchestrator-demo-import-runner.php:24`. Rever os dois antes de ligar o bloqueio fora do dev1.

## Achados das revisões R1 e R2

| Achado | Destino |
|---|---|
| R1.1: em bloqueio, o último administrador que consegue entrar podia sair, se sobrasse outro com vínculo e sem entrada | Corrigido. Toda mudança que passa por `autoridade_executar()` com a proteção do administrador confere quem entra, com a régua de ligar o modo: revogar, suspender, excluir, autoexcluir, trocar, editar e desativar perfil. Quem já estava em zero não é impedido |
| R1.2: encerrar uma linha forjada a lacrava com o segredo do servidor | Corrigido. Só a linha que conferia recebe lacre novo; a outra é encerrada com lacre vazio |
| R1: semente e módulos `S` de projeto | Limite registrado acima |
| I1: autoexclusão dependia de uma segunda trava, depois da limpeza dos dados | Corrigido. Há uma trava só, antes do gancho, e o vínculo termina nela |
| I2: a contagem media exibição de menu | Corrigido em um ponto central, `admin_uso()`, com `admin_consultar()` nos laços de topbar, blocos do layout, lista do MCP e consulta de permissões |
| I3: `perfil_slug` seguia `administradores` em sessão distribuída, conta de host e membro de equipe | Corrigido, com o pacote da Demo exigindo decisão de classe `S` |
| M1: operador delegado abria `S` em bloqueio | Corrigido |
| M2: sessão ausente no banco passava por web | Corrigido: é leitura inválida e recusa. Sessão antiga sem método segue web |
| M3: situação da conta e do perfil ignorava os filtros do projeto | Corrigido |
| M4: lista de módulos `S` montada a cada pergunta | Corrigido, com o custo descrito acima |
| Comparações diretas no Site | Limite registrado acima |

## Revisão independente

| Revisor | Resultado |
|---|---|
| R1 (Opus 5.6) | Aprovado com correções |
| R2 (Opus 5.6) | Aprovado com correções e, na conferência final, aprovado |

Conferência final da R2:

| Ambiente | Resultado |
|---|---|
| MariaDB | 41 testes, 499 asserções, 0 falhas |
| Windows | 464 testes, 61 pulados, 8 falhas de ambiente causadas por `MSYS_NO_PATHCONV`; as 8 passaram sem a variável |

A suíte completa, o navegador e o Lab ainda não rodaram.

## CLI, instalador, Demo e atualizadores

- **Comandos:** `c2f admin:inventory`, `admin:grant`, `admin:revoke`, `admin:mode` e `admin:reseal`. Todos chamam `controladores/administracao/administracao-vinculos.php` no servidor da instalação, nesta máquina ou por SSH. O script só roda pela linha de comando e as regras continuam em `autoridade-administrativa.php`.
- **Proteções dos comandos:** o inventário não grava. As ações que gravam só acontecem com `--confirmar`, e o domínio precisa ter `.env` próprio. Projeto com `local=false` exige também `--confirmar-remoto`. Saída: 0 feito, 1 recusado por regra, 2 uso errado, 3 indisponível.
- **Instalador:** gera `INSTALACAO_ID`, grava o modo `observacao` e cria conta, perfil e vínculo na mesma transação. Se falhar, desfaz os três e interrompe a instalação. Instalar por cima não promove conta de outro perfil: avisa e indica os comandos. Pacote de Core anterior à REQ-376 segue como antes.
- **Demo:** o arquivo nasce com o vínculo da conta 1, com segredo e identificador públicos que só valem na Demo.
- **Atualizadores do Core e de plugins:** a linha nova de semente que daria módulo ou operação `S` a um perfil que não administra é recusada e vai para o log. O que já estava gravado não muda.

Testes: `AdministracaoCliReq376Test`, `InstaladorVinculoReq376Test`, `DemoVinculoReq376Test` e `SementeAdministracaoReq376Test`. Nenhum comando foi executado contra um Lab nesta etapa.

## Painel

- **Onde:** bloco "Vínculo administrativo" em Usuários › Editar, com situação, data, origem e motivo. Some para a própria conta, para membro de equipe e para operador sem vínculo. A primeira concessão da instalação só existe pela linha de comando.
- **Conceder e revogar:** exigem `POST`, CSRF, sessão web comum, operador com vínculo, motivo de 10 a 255 caracteres e a senha atual, pedida sempre. A autoridade confere tudo de novo sob a trava. Ninguém age sobre o próprio vínculo.
- **Mudanças da conta:** suspender, excluir, reativar ou tirar do perfil administrativo encerra o vínculo na mesma transação. Nenhuma edição devolve o vínculo.
- **Textos:** em pt-br e inglês, no manifesto do módulo.

Testes: `UsuariosVinculoReq376IntegracaoTest` e `usuarios-vinculo-req376.test.js`. A tela não foi conferida no navegador nesta etapa.

## Publicação e provas no dev1

Pipeline único da onda, em 23/12/2026 às 15:16. O consolidado é o BATCH-432, na árvore de governança.

| Verificação | Resultado |
|---|---|
| Regressão integrada, `main` mais Sistema, no Linux | PHPUnit 3646: 3526 passaram, 109 pulados, 11 erros antigos de teste. MariaDB 265 e Vitest 1537, sem falha |
| Correção vinda da regressão (`f96b8fc2b`) | A montagem da Demo não levava `administracao-vinculo.php`. Diff conferido pelo coordenador, sem parecer independente |
| Migration `20261223210000` | Aplicada; tabela vazia antes das provas |
| Prova com três contas sintéticas | 55 verificações, 0 falhas: recusa sem administrador, concessão, bloqueio parcial, volta para observação e revogação |
| Administrador real | Idêntico no fim, sem vínculo |
| Estado final | `observacao`, sem contas em bloqueio parcial; dois vínculos, ambos revogados |

A primeira execução da prova acusou 5 falhas porque o roteiro esperava 403. Página web recusada responde 302, como antes desta requisição. O roteiro foi corrigido; o produto não mudou.

**Limites:**

- **Bloqueio total** só foi provado em banco isolado.
- No dev1, o app já recebia 403 em `usuarios/` antes do bloqueio. A regra do canal do app está provada nos testes, não ali.
- **O bloco de Usuários › Editar não foi visto no dev1**, porque só aparece para quem tem vínculo ativo. Foi visto em ambiente isolado, a 393 px. Não há captura a 1280 px.

**Antes de ligar o bloqueio em outro ambiente:**

- conceder o vínculo a cada administrador que fica. Sem ele, a chave de API da conta também deixa de publicar;
- confirmar `admin-modos-ia` como módulo de sistema;
- abrir requisição no Site para o Host Manager conceder o vínculo ao criar o cliente;
- rever as duas comparações diretas do Site, em "Limites conhecidos";
- classificar os 53 módulos do Site que o inventário do dev1 lista sem classe;
- depois de restaurar um backup, rodar `admin:inventory`, porque ele devolve vínculos já revogados.
