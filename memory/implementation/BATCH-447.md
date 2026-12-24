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
summary_short: "Sistema e Temas (Ondas 1 a 8) unidos no Core e no Site, com regressão no Linux sem falhas e revisão aprovada; nada publicado."
---

# BATCH-447: integração final Sistema + Temas

## 1. Resultado

**As etapas 1 a 7 estão concluídas. Sistema e Temas (Ondas 1 a 8) estão unidos no Core e no Site, só em commits locais.** A regressão no Linux terminou sem falhas e o revisor independente aprovou. Nada foi publicado em Lab, enviado ao GitHub ou levado à produção.

| | Core | Site |
| --- | --- | --- |
| Worktree | `conn2flow-integ437` | `conn2flow-site-integ290` |
| Branch | `feat/req-437-integracao-sistema-temas` | `feat/req-290-integracao-sistema-temas` |
| Código validado | `d1d2a7ddf` | `39bba02fe` |
| Entradas | `origin/main`, Sistema `31b39eca4`, Temas `c2b235e24` | `origin/main`, `main` local `8a928a222`, Sistema `133381877`, Temas `d21973849` |

O par do Site é o BATCH-278, no repositório dele. A matriz de skills tem dois commits locais: `45e02b0` e `6df8390`.

## 2. O que precisa da sua decisão

1. **Liberar o dev1.** Recomendo que sim, com backup, a partir de uma cópia com quebras de linha LF (seção 7).
2. **Onda 9 de Temas.** Fechou em commits locais durante este lote (`940a9ff7b` no Core, `d0a2adba2` no Site) e não está incluída. Recomendo validar primeiro o dev1 e unir a Onda 9 em seguida.
3. **Exigir `--target` escrito** em `manager:update-all`, `manager:sync-files` e `db:update` para destino remoto. Hoje, com `--confirmar-remoto` e sem `--target`, eles aceitam o projeto padrão, que é o `transformamp`, de produção. Vem da REQ-314, por isso não mudei. Recomendo que sim.
4. **Ferramentas que ficarão sem deploy remoto.** `lumix/scripts/deploy_vps.py` e o botão da extensão do VS Code chamam `project:deploy` sem a flag e serão recusados com este Core. Recomendo que peçam confirmação à pessoa e então enviem a flag.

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

- A primeira rodada do PHPUnit do Core teve 1 erro, num teste que dependia da ordem dos arquivos. Foi corrigido e a suíte do Core foi repetida inteira. As outras valem para a versão anterior a essa correção, que só muda esse teste.
- Testes só do Windows: 12 de 12 e 46 de 46.
- **Telas (E2E), sem Lab:** Core 469 passam e 7 pulados; Site 55 de 55; telas da integração 9 de 9; demonstração 2 de 2.
- **`build.py --check`:** 0/0.

**Preservação (DEC-136).** Duas conferências independentes contra as sete pontas: nenhum arquivo sumiu. As únicas retiradas de dados já vinham do Sistema: 18 textos da tela Ambiente (aba PayPal e dicas). As 5 chaves `PAYPAL_*` também saíram do `.env` de exemplo. A operação `acesso-restrito-a-host-manager` mudou de módulo na Onda 7 e continua existindo.

**Revisão independente.** Duas passadas. A primeira pediu a correção da trava; a segunda aprovou, condicionada à regressão acima.

## 6. Limites e pontos em aberto

- **Não rodaram, por exigirem Lab:** `login-profile`, `publisher-highlights` e `publisher-index`.
- **Não provado:** aparelho real com passkey, módulos distribuídos num cliente em execução e PayPal em sandbox.
- **Queda isolada do PHP no Windows** em `req285-fontes`, uma vez. Não se repetiu em quatro rodadas; causa desconhecida.
- **Primeira rodada das telas do Site:** 1 falha e 5 não executados. A repetição completa passou.
- **Código de 2FA repetido:** o servidor recusa e registra o aviso, mas a captura do teste não o mostrou. Pode ter sumido antes da foto. Conferir na homologação.
- **Tema Original:** tem contrastes baixos (texto de exemplo, bordas, botão azul). O Claro e o Escuro não tiveram falha nas telas medidas.

## 7. Próximas etapas

1. **dev1, com sua autorização.** Backup e restauração ensaiada, publicação única de Core e Site, conferência dos outros sites intocados. O checkout atual está em CRLF e isso mudaria a versão dos assets; a publicação sai de uma cópia LF dos commits validados.
2. **União da Onda 9.** Simulei: 13 conflitos no Core e 173 no Site, quase todos de arquivos gerados. De autoria, `admin-environment.php`, `.js` e `.json` no Core, e `themes.json` no Site. **A renumeração combinada (REQ-436/BATCH-446) ainda não foi feita:** os commits dela usam REQ-431/BATCH-441.
3. **`v3.1`, `conn2flow.local` e `distribuido`,** depois da Onda 9. O cadastro do v3.1 aponta para a árvore do Site do Sistema e precisa ser ajustado antes.
4. **Push, release e produção** só depois da homologação. Antes de produção, cada instalação que cobra por PayPal precisa ter a conta em Gateways.

## 8. Roteiro de homologação

Para depois da publicação no dev1. Use uma conta de teste.

- [ ] **Entrada e 2FA:** entrar com senha e código. Repetir o mesmo código em menos de 30 segundos deve ser recusado, com aviso visível.
- [ ] **Passkey:** ligar no Ambiente, cadastrar, conferir a hora e o resumo de segurança, sair, entrar com ela, revogar e desligar.
- [ ] **Usuários:** abrir a lista em português e em inglês, filtrar e abrir o vínculo administrativo. A data "Desde" deve bater com a hora local.
- [ ] **Perfil no celular (393 px):** aba Segurança, com o campo do nome da chave largo.
- [ ] **Aparência:** ligar a flag, alternar Original, Claro e Escuro no painel e na tela de entrada, e abrir Perfil, Usuários e Ambiente no Escuro.
- [ ] **Theme Builder:** abrir como administrador, editar uma cor, ver a prévia e publicar. Um perfil comum não pode abri-lo.
- [ ] **Ambiente:** buscar um campo, alterar sem salvar e ver o aviso. Não existe mais aba PayPal.
- [ ] **Cliente distribuído:** abrir um módulo no Central e conferir a execução no site do cliente.

[ ] Homologado por: _____
