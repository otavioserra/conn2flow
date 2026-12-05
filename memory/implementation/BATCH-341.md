---
id: "BATCH-341"
title: "Modo Demo PHP-WASM, persistência local e ponte assinada"
status: "implemented-pending-review"
date: "2026-12-05"
author: "executor"
target_repo: "conn2flow"
summary_short: "O Gestor Demo roda no Chromium com SQLite local, atualização via CDN e ponte assinada para o Central."
summary_medium: "O build limita os artefatos aos arquivos públicos aprovados. O Service Worker preserva banco e uploads em OPFS ou IndexedDB, inclusive offline."
---

# BATCH-341 — REQ-332

Repositório público `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Branch `feat/req-332-demo-php-wasm-e-ponte-remota`, criada de `b8ecd0a00`, ponta local que inclui as REQ-330 e REQ-331. Topologia `dupla`, autonomia `autonomo_monitorado`. [REQUISIÇÃO](../human-requests/req-332.md)

- [x] Conferir a base Git e implementar o empacotador com inventário, hashes e teste do artefato publicado.
- [x] Executar PHP 8.4, SQLite, auto-login, rotas, Ajax e upload pelo Service Worker.
- [x] Persistir banco e uploads em OPFS ou IndexedDB, atualizar via manifesto e recuperar a versão anterior em caso de falha.
- [x] Carregar o módulo público Contatos sob demanda e verificar a ponte remota assinada com um Central de teste.
- [x] Validar a barra, exportação e reset nos fluxos WASM e efêmero.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

## Design e operação

- `php cli/c2f.php demo:build-wasm [--output=<diretório>] [--lang=pt-br|en]` usa PHP CLI com PDO SQLite e as dependências npm travadas no lockfile. O inventário `cli/demo-wasm.allowlist` exige aprovar o caminho e o SHA-256 dos bytes. Arquivos de texto usam LF no cálculo e partições de dados mantêm os bytes definidos pelo manifesto de recursos. O build reprova caminhos restritos, credenciais reconhecíveis e declarações `central-module`, inclusive em JSON compilado. O arquivo de usuários da instalação fica fora do artefato. O administrador da seed do navegador é sintetizado sem senha. As chaves de sessão são geradas na primeira execução local.
- Os arquivos de saída podem ser servidos na raiz de uma origem dedicada estática. Uma instalação Gestor dedicada pode usar `DEMO_MODE=wasm` e, opcionalmente, `DEMO_WASM_PATH`. Nessa configuração o PHP do host entrega o bootstrap e artefatos estáticos. O Service Worker atende as operações do Gestor. O build aceita `DEMO_CDN_BASE_URL` e recorre à origem da Demo se a CDN ficar indisponível. O manifesto usa cache curto. Os pacotes e o motor usam nomes por conteúdo e cache imutável. PHP-WASM usa Asyncify e dispensa isolamento por COOP/COEP.
- A versão anterior persiste em armazenamento durável durante a atualização. O PHP em WASM aplica as migrations na cópia de trabalho, sincroniza as tabelas da nova seed e mantém os registros com `user_modified = 1`. Banco, módulos instalados e uploads são confirmados juntos após o sucesso. Se houver falha, o worker remonta o estado anterior.
- `POST /_api/demo/install-module/contatos` usa a sessão Demo, CSRF e a geração atual. O PHP aplica os dados compilados do módulo ao SQLite. O módulo e sua entrada aparecem na próxima renderização do menu.
- `DEMO_CENTRAL_ENDPOINT`, `DEMO_CENTRAL_MODULES` e `DEMO_CENTRAL_PUBLIC_KEY` configuram a consulta somente leitura. A chave é RSA pública em SPKI DER codificada em Base64. A rota é `/demo-central/<slug>[/json]/`. O Central recebe `module` e `format` e responde com `text/html` ou `application/json`, `X-C2F-Demo-Timestamp` em segundos Unix e `X-C2F-Demo-Signature` em Base64. A assinatura RSA-SHA256 cobre, nesta ordem, `conn2flow-demo-v1`, slug, formato, timestamp e bytes do corpo, com LF entre os campos. O Central expõe os dois headers em CORS e guarda a chave privada. A Demo verifica assinatura e validade, descarta o corpo em caso de erro e entrega HTML sob CSP sandbox. O endpoint validado foi uma fixture HTTP independente.
- A barra compartilhada mantém reset, exportação e o filtro `demo.toolbar.actions`. Os dois modos usam o snapshot SQLite compactado `C2F-DEMO-SNAPSHOT/1` da REQ-331. A seleção e importação portável do pacote com mídias permanecem na REQ-333.

## Evidências

| Critério | Evidência |
| --- | --- |
| CA-1 | PHPUnit inspecionou o artefato real e confrontou seus arquivos com o inventário. As entradas proibidas foram recusadas antes de publicar. No Chromium, o Central de teste entregou HTML e JSON assinados e uma assinatura alterada recebeu HTTP 502. |
| CA-2 | Chromium abriu o Dashboard autenticado. O servidor estático registrou downloads de artefatos e nenhuma renderização do Dashboard. O teste editou uma página marcada com `user_modified = 1`, enviou PNG por multipart e recuperou ambos depois de encerrar o worker e reabrir a aba com a rede indisponível. Outra sessão confirmou inicialização e reabertura offline via IndexedDB com OPFS indisponível. |
| CA-3 | Chromium conferiu ações e estado da barra PT-BR e EN, exportação do snapshot e limpeza de edição e mídia pelo reset. O modo efêmero repetiu seu cenário de auto-login, barra, restauração IndexedDB, exportação e reset. |
| CA-4 | Chromium instalou Contatos a partir do pacote independente na CDN, recebeu HTTP 204 e encontrou Contatos no menu. |
| CA-5 | PHPUnit 2.283 testes e 30.895 asserções, zero falhas, erros ou skips. Foram registradas quatro depreciações de PHP e quatro do PHPUnit. Vitest 775/775 em 73 arquivos. Chromium aprovou o teste ponta a ponta WASM e o fluxo efêmero. A verificação de minificados encontrou zero derivados desatualizados. |
| Distribuição e atualização | Chromium baixou inicialmente da CDN, reabriu a mesma versão sem baixar os pacotes ou o WASM, atualizou pelo host quando a CDN caiu e preservou página e PNG. Uma versão com manutenção indisponível voltou à versão anterior com os dois registros preservados. O host PHP dedicado também entregou o manifesto com TTL de 60 segundos e o engine com `application/wasm` e cache imutável. |

O teste de navegador pode ser repetido com `npm run test:e2e -- demo-wasm.spec.js --project=chromium --output=gestor/temp/req332-playwright`. A fixture sobe dois servidores locais e gera uma chave exclusiva para o teste. [Teste Chromium](../../tests/E2E/demo-wasm.spec.js) · [Teste da allowlist](../../tests/Integration/DemoWasmBundleTest.php) · [Checklist](../validation/VALIDATION-CHECKLIST.md)

## Relatório para o AI Workspace — REQ-081

- **Atritos.** O primeiro boot autenticou, mas entregou o Dashboard vazio. O Gestor em modo de desenvolvimento procurava o layout em disco. O teste Windows também encontrou dependência da configuração local do OpenSSL e comparações sensíveis a CRLF.
- **Soluções verificadas.** O WASM lê os layouts compilados pelo SQLite, gera as chaves de sessão no navegador e testa o fallback offline encerrando o Service Worker e interrompendo as conexões da fixture. A inspeção do artefato identificou o hash de senha no recurso de usuários de instalação. O empacotador usa uma identidade Demo sem senha na seed. A suíte PHPUnit usa árvore LF e MariaDB descartável em socket Unix.
- **Ajustes para as skills.** Registrar na skill de validação a exportação Git com `core.autocrlf=false` para testes sensíveis a LF no Windows. Na skill de recursos, registrar que distribuições públicas client-side devem separar os dados de provisionamento de identidade dos recursos empacotados.
