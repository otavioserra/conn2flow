---
id: "BATCH-447"
req: "REQ-437"
title: "Integração final Sistema + Temas, Ondas 1 a 8 (relatório consolidado)"
status: "implemented-pending-homologation"
date: "2026-12-24"
author: "architect"
target_repo: "conn2flow"
branch: "feat/req-437-integracao-sistema-temas"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Sistema, Temas (Ondas 1 a 9) e REQ-438 unidos no Core e no Site, com regressão no Linux sem falhas e revisão aprovada; publicado só no dev1."
---

# BATCH-447: integração final Sistema + Temas

## 1. Resultado

**Sistema, Temas (Ondas 1 a 9) e a REQ-438 estão unidos no Core e no Site, só em commits locais, e publicados só no dev1.** As seções 3 a 9 tratam da primeira etapa (Ondas 1 a 8); a seção 10, da REQ-438 e da Onda 9. A regressão no Linux terminou sem falhas e o revisor independente aprovou. Nada foi publicado em outros Labs, enviado ao GitHub ou levado à produção.

| | Core | Site |
| --- | --- | --- |
| Worktree | `conn2flow-integ437` | `conn2flow-site-integ290` |
| Branch | `feat/req-437-integracao-sistema-temas` | `feat/req-290-integracao-sistema-temas` |
| Código validado | `d1d2a7ddf` | `39bba02fe` |
| Entradas | `origin/main`, Sistema `31b39eca4`, Temas `c2b235e24` | `origin/main`, `main` local `8a928a222`, Sistema `133381877`, Temas `d21973849` |

O par do Site é o BATCH-278, no repositório dele. A matriz de skills tem dois commits locais: `45e02b0` e `6df8390`.

## 2. Decisões

**Aguardam você**

1. **Homologação no dev1,** pelo roteiro único `memory/HOMOLOGACAO-DEV1.md` do repositório do Site (branch `feat/req-290-integracao-sistema-temas`).
2. **Levar a REQ-438 à produção antes do resto,** como versão de segurança. Os defeitos são anteriores à integração. Recomendo que sim.

**Resolvidas em 2026-12-24**

- **dev1:** autorizado e publicado duas vezes (seções 9 e 10).
- **REQ-438:** implementada e aprovada na segunda passada da revisão (`bfae7b29e`, [BATCH-448](BATCH-448.md)).
- **Onda 9 de Temas:** unida, com a REQ-431/BATCH-441 renumerada para REQ-436/BATCH-446.
- **`--target` escrito** em `manager:update-all`, `manager:sync-files` e `db:update` para destino remoto: feito em `221790298` e `1c8626072`.
- **Confirmação à pessoa** no `deploy_vps.py` e na extensão do VS Code: encaminhada em BL-070 (lumix) e FEAT-046 (conn2flow-ai-workspace). Até lá, os dois são recusados em destino remoto com este Core.

## 3. Decisões que tomei além do pedido

- **Critério da trava:** `project:deploy` publica por HTTPS, não por SSH. A flag é exigida em todo projeto sem `local: true`; os locais ficam dispensados.
- **ID escrito:** projeto remoto exige também o ID no comando. O projeto padrão remoto é recusado mesmo com a flag. O revisor provou que um erro de digitação publicaria no projeto padrão.
- **Mesma trava em `project:update-system`,** que também chega ao servidor.
- **Data "Desde" do vínculo administrativo:** tinha o mesmo erro de fuso das passkeys e foi corrigida junto.
- **Cores fixas nas telas do Sistema:** a sentinela de Temas acusou 231 valores. 57 deixaram de existir com as correções e 174 foram aceitos com motivo, lista que o revisor conferiu por amostra.

## 4. O que mudou além da união

- **Lista de Usuários:** usa a chave de sessão por idioma. Sem isso respondia 503.
- **QR do 2FA:** fica fora do tema também na troca de aplicativo.
- **Cadastro:** a consulta ao Gravatar não causa mais erro fatal sem `curl_exec`.
- **Passkeys:** hora convertida pelo banco, chave listada no resumo de segurança e campo do nome a 393 px de 77 para 277 px em pt-br.
- **VS Code:** seis tarefas passaram ao `c2f` com trava. As tarefas de deploy não enviam a flag, então publicar em remoto só é possível pelo terminal. A tarefa Manager Files agora termina com erro se não houver destino configurado; antes copiava para a pasta local.
- **Skills:** PayPal e Stripe só pelo cadastro de Gateways, e a nova regra do deploy.
- **`ChoquesUtf8mb4Req358Test`:** o defeito era do teste, que dependia de outro já ter carregado uma biblioteca.
- **Flags:** aparência do painel e do acesso, passkeys e 2FA de administrador seguem desligadas no `.env` de exemplo, e a autorização em `observacao`.

## 5. Provas

**Regressão no Linux, PHP 8.5.14**

| Suíte | Total | Passam | Pulados | Falhas |
| --- | --- | --- | --- | --- |
| PHPUnit Core | 4238 | 4095 | 143 | 0 |
| MariaDB Core | 293 | 293 | 0 | 0 |
| PHPUnit Site | 2103 | 2078 | 25 | 0 |
| MariaDB Site | 304 | 304 | 0 | 0 |
| Vitest Core | 2014 | 2012 | 2 | 0 |
| Vitest Site | 1035 | 1035 | 0 | 0 |

- **Repetição do Core sobre `1c8626072`,** com os commits do `--target`: PHPUnit 4269, 4126 passam e 143 pulados (31 testes novos); MariaDB 293 de 293; Vitest 2014, 2012 passam e 2 pulados. Nenhuma falha e nenhum teste perdido.
- A primeira rodada do PHPUnit do Core teve 1 erro, num teste que dependia da ordem dos arquivos. Foi corrigido e a suíte do Core foi repetida inteira. As outras valem para a versão anterior a essa correção, que só muda esse teste.
- Testes só do Windows: 12 de 12 e 46 de 46.
- **Telas (E2E), sem Lab:** Core 469 passam e 7 pulados; Site 55 de 55; telas da integração 9 de 9; demonstração 2 de 2.
- **`build.py --check`:** 0/0.

**Preservação (DEC-136).** Duas conferências independentes contra as sete pontas: nenhum arquivo sumiu. As únicas retiradas de dados já vinham do Sistema: 18 textos da tela Ambiente (aba PayPal e dicas). As 5 chaves `PAYPAL_*` também saíram do `.env` de exemplo. A operação `acesso-restrito-a-host-manager` mudou de módulo na Onda 7 e continua existindo.

**Revisão independente.** Quatro passadas. A primeira pediu a correção da trava; a segunda aprovou, condicionada à regressão acima; a terceira aprovou o `--target` com uma correção, feita em `1c8626072`; a quarta aprovou esse commit, com 3.183 execuções em destinos falsos.

## 6. Limites e pontos em aberto

- **Telas (E2E) que exigem Lab:** rodaram no dev1 e as 3 falharam, sem apontar regressão. `login-profile` abre `/gestor/`, que não existe nessa instalação. `publisher-highlights` exige um widget na página inicial. `publisher-index` parece clicar antes de a busca terminar; à mão, "carregar mais" foi de 12 para 24. Os testes precisam de ajuste.
- **Não provado:** aparelho real com passkey, módulos distribuídos num cliente em execução e PayPal em sandbox.
- **Queda isolada do PHP no Windows** em `req285-fontes`, uma vez. Não se repetiu em quatro rodadas; causa desconhecida.
- **Primeira rodada das telas do Site:** 1 falha e 5 não executados. A repetição completa passou.
- **Código de 2FA errado ou repetido:** a recusa funciona, mas o aviso não aparece na tela. Defeito anterior à integração, na REQ-438. Corrigir antes de ligar o 2FA.
- **Tema Original:** tem contrastes baixos (texto de exemplo, bordas, botão azul). O Claro e o Escuro não tiveram falha nas telas medidas.

## 7. Próximas etapas

1. **dev1: publicado em 2026-12-24** (seção 9). Falta a homologação.
2. **União da Onda 9: feita** (seção 10).
3. **`v3.1`, `conn2flow.local` e `distribuido`,** depois da Onda 9. O cadastro do v3.1 aponta para a árvore do Site do Sistema e precisa ser ajustado antes.
4. **Push, release e produção** só depois da homologação. Antes de produção, cada instalação que cobra por PayPal precisa ter a conta em Gateways.

## 8. Roteiro de homologação

Substituído pelo roteiro único do Site, `memory/HOMOLOGACAO-DEV1.md`.

## 9. Publicação no dev1 (2026-12-24)

Core `d1d2a7ddf` e Site `39bba02fe`, só em `dev1-conn2flow.local`. Os commits do `--target` (`221790298`, `1c8626072`) mudam apenas a linha de comando e os testes; não estão no dev1.

- **Backup:** `/root/req437-dev1/pre-20261224-124441`, restaurado em base temporária antes da publicação: 192 tabelas, nenhuma contagem diferente, arquivos iguais aos da instalação.
- **Banco:** migrations de 278 para 280; choques seguem em 34; 152 `hooks` iguais por conteúdo; nenhuma linha perdida em conteúdo, módulos, perfis e contas. Entraram 3 registros do módulo de Temas, 11 páginas e 2.167 variáveis.
- **Configuração:** `.env` igual ao backup; autorização em `observacao`; passkeys e aparência desligadas.
- **Rotas e telas:** 57 rotas iguais antes e depois; 36 telas sem erro de console. `es/themes/` responde 404, como já ocorria com `es/contacts`.
- **CSS:** `css:rebuild` oficial com 0 erros. Analisou 0 porque não há recurso editado pelo painel no dev1.
- **Pacote:** 11 arquivos ignorados pelo git foram incluídos a partir da árvore do Site, com bytes iguais aos que o dev1 já tinha.
- **Outros quatro sites:** código igual; durante a publicação só mudaram tarefas de cron e sessões. O v3.1 teve mudanças em temas antes dela, de outra frente.
- **Defeitos anteriores encontrados:** consulta sem escape e aviso ausente no 2FA, na REQ-438. O cron do Lab repete "Permission denied" em `/tmp/c2f-host-manager-update-worker.lock`, que pertence ao usuário `admin` desde 18/12.

## 10. REQ-438 e Onda 9 (2026-12-24)

| | Core | Site |
| --- | --- | --- |
| Pontas da Onda 9 | `3db7df968` | `d5aa9ab49` |
| União | `3ea4ea9de` | `b8d811191` |
| Renumeração | `ea9903266` | `593e5f23b` |
| Ajustes | `7dc3cb2a9` | `b0325fb0f` |
| Derivados, publicado no dev1 | `dc013cb0d` | `6ee9c5760` |

- **Pontas:** as indicadas antes (`940a9ff7b` e `d0a2adba2`) tinham um defeito de CSS já corrigido nas finais. O Engenheiro Chefe confirmou a troca.
- **Aba Temas no Ambiente:** virou a quinta seção do salvamento protegido do Sistema. Só juntar os textos faria uma configuração de tema ir para o `.env`.
- **Disputa no banco:** salvar o tema padrão podia deixar o tema gravado com a publicação falhando. Reproduzido em MariaDB e corrigido.
- **Espanhol:** 8 telas de perfil e acesso atualizadas, com 153 textos novos. O idioma segue desligado.

**Regressão no Linux, PHP 8.5.14: nenhuma falha**

| Suíte | Total | Passam | Pulados |
| --- | --- | --- | --- |
| PHPUnit Core | 4387 | 4232 | 155 |
| PHPUnit Site | 2240 | 2215 | 25 |
| MariaDB Core | 310 | 310 | 0 |
| MariaDB Site | 304 | 304 | 0 |
| Vitest Core | 2020 | 2018 | 2 |
| Vitest Site | 1078 | 1078 | 0 |

- **Telas (E2E) no Windows:** Core com 498 passando, 7 pulados e 1 falha. Site com três rodadas de 72, cada uma com 1 falha diferente. Nenhuma se repetiu, mas não houve rodada inteira verde no Site. Duas não têm causa provada (leitor de PDF e editor de CSS).
- **Preservação:** nenhum arquivo perdido nas pontas; só os renomeados.
- **Revisão independente da união:** aprovada, sem achado que bloqueie.

**dev1, segunda publicação**

- **Backup:** `/root/req437-dev1/pre-20261224-180642`, restaurado e comparado sem diferença. O anterior foi mantido.
- **Banco:** 280 migrations, 34 choques antes e depois, nenhuma linha perdida e 1 `hook` novo, de Temas. `.env` igual ao backup.
- **Provado na tela:** 64 rotas iguais; 57 capturas sem erro; 32 medições no Escuro sem falha de contraste; colunas da Pro e dos Cursos certas em 5 larguras; editor de CSS aberto 20 vezes seguidas; REQ-438 conferida.
- **Avisos antigos no log:** três `Undefined` ao trocar o nome no perfil, de código de 2022. O dado grava certo. No [BL-172](../backlog/BL-172-sobras-da-req-438-e-onda-9.md).
- **Outros quatro sites:** arquivos iguais; no banco, só tarefas de cron e uma sessão.
- **Não provado no dev1:** salvar, clonar, exportar ou importar tema; ler uma página no modo Escaneado; chave de acesso em aparelho real.

## 11. Onda 10, REQ-294 e REQ-439 (2026-12-25)

Fechamento final, só em commits locais e publicado só no dev1. Core `dbcbdc4aa`, Site `b3ac0fdb6`. A Onda 10 de Temas foi unida no Site (`b4536979b`). BL-171 e BL-172 estão fechados na parte técnica. Regressão, backup e provas: seção 7 do [BATCH-449](BATCH-449.md).

[ ] Homologado por: _____
