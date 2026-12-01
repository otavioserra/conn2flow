---
id: "BATCH-320"
title: "REQ-311 — Certificado TLS local de distribuido-conn2flow.local"
status: "ready-for-review"
date: "2026-12-01"
author: "executor"
target_repo: "conn2flow"
request: "REQ-311"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Certificado dedicado com SAN exato e CRL local. O curl.exe padrão no Windows retornou HTTP 200 no domínio distribuído."
summary_medium: "O Schannel rejeitou o wildcard *.local do certificado compartilhado. O certificado dedicado foi assinado pela Conn2Flow Root CA e validado com curl.exe e OpenSSL. Em conn2flow.local, o teste estrito continua com o erro de revogação da linha de base."
---

# BATCH-320 — REQ-311 — Certificado TLS local de `distribuido-conn2flow.local`

- **Repositório e raiz** `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`.
- **Topologia e autonomia** `dupla` / `autonomo_monitorado`.
- **Briefing** [REQ-311](../human-requests/req-311.md).
- **Destino** Ubuntu no WSL, proxy `conn2flow-caddy`, raiz `/home/otavio/conn2flow-stack`.

## Live Todo List

- [x] Medir o HTTPS inicial dos dois domínios no Windows e identificar os certificados servidos.
- [x] Preservar o Caddyfile original e testar `import tls_config` no bloco solicitado.
- [x] Emitir e ativar certificado dedicado com SAN exato e lista de revogação assinada pela CA existente.
- [x] Repetir as verificações no Schannel, no OpenSSL e no endpoint HTTP da CRL.
- [x] Registrar a implementação e a diferença entre o resultado estrito esperado e a linha de base de `conn2flow.local`.
- [ ] Revisão do Macro-Arquiteto e homologação humana.

## Rodada 1 — linha de base e certificado compartilhado

| Etapa | `distribuido-conn2flow.local` | `conn2flow.local` |
| --- | --- | --- |
| Linha de base com `curl.exe -vI` | Saída 60, `SEC_E_UNTRUSTED_ROOT`. O certificado servido era autoassinado e sem SAN. | Saída 35, `CRYPT_E_NO_REVOCATION_CHECK`. |
| Linha de base com `--ssl-revoke-best-effort` | Saída 60, `SEC_E_UNTRUSTED_ROOT`. | Saída 0, HTTP 200. |
| Após `import tls_config` | Saída 60, `SEC_E_WRONG_PRINCIPAL` com e sem `--ssl-revoke-best-effort`. O OpenSSL confirmou que o proxy servia o certificado compartilhado, cujo SAN aplicável era `DNS:*.local`. | O bloco e o certificado do domínio ficaram fora da edição. |

O thumbprint SHA-1 da Conn2Flow Root CA no WSL, `BBD09050F1EFF0CA3739AF4A5106769585217927`, correspondeu aos certificados já presentes em `CurrentUser\Root` e `LocalMachine\Root` no Windows.

O proxy usa Caddy 2.11.4 com `admin off`. O comando `docker exec conn2flow-caddy caddy reload --config /etc/caddy/Caddyfile` recebeu conexão recusada em `localhost:2019`. Após validar a configuração com `caddy validate`, o reload ocorreu com `docker kill --signal=USR1 conn2flow-caddy`. O log confirmou as duas recargas. A edição preservou o inode do Caddyfile por causa do bind mount de arquivo. O SHA-256 da cópia no host e da cópia acessível no container coincidiu.

## Rodada 2 — SAN dedicado e revogação

`openssl req` e `openssl ca` emitiram o certificado `certs/distribuido-req311.crt`, com chave RSA 2048 e SAN `DNS:distribuido-conn2flow.local`, assinado pela Conn2Flow Root CA. A chave dedicada tem modo `0600`. A primeira chamada a `openssl ca -rand_serial` exigiu a configuração do arquivo `serial`. A emissão prosseguiu com a mesma CSR após configurar o caminho e inicializar o arquivo.

O erro de revogação já medido no certificado compartilhado motivou a inclusão de um ponto de distribuição no novo certificado. `openssl ca -gencrl` gerou a CRL assinada pela mesma CA. O Caddy serve apenas a CRL pública em `http://distribuido-conn2flow.local/conn2flow-root-req311.crl`. Os outros caminhos HTTP desse domínio mantêm o redirecionamento 308 para HTTPS. O diff frente ao backup contém o handler HTTP desse hostname e a troca de um par certificado/chave no bloco HTTPS correspondente.

| Verificação | Resultado |
| --- | --- |
| `curl.exe -vI https://distribuido-conn2flow.local/` no Windows | Saída 0, `HTTP/1.1 200 OK`, Schannel com verificação padrão. |
| `curl.exe -vI https://conn2flow.local/` no Windows | Saída 35, `CRYPT_E_NO_REVOCATION_CHECK`, igual à linha de base. |
| `curl.exe -vI --ssl-revoke-best-effort https://conn2flow.local/` | Saída 0, `HTTP/1.1 200 OK`, igual à linha de base. O certificado compartilhado continua sem ponto de distribuição de CRL. |
| `openssl s_client -servername distribuido-conn2flow.local -connect 127.0.0.1:443 -CAfile certs/ca.crt -verify_return_error -verify_hostname distribuido-conn2flow.local` | `Verify return code: 0 (ok)`. Emissor `Conn2Flow Root CA`, SAN exato, validade de 2026-12-01 11:36:17 UTC até 2027-12-01 11:36:17 UTC. SHA-256 do certificado `DA:C6:6E:15:67:0E:56:19:60:37:8C:F4:CA:AD:E5:7A:C4:7F:0C:0A:9B:9B:5D:B1:AD:E7:BB:3B:10:5E:22:3E`. |
| Mesmo teste OpenSSL para `conn2flow.local` | `Verify return code: 0 (ok)`. SHA-256 igual ao inicial, `B6:30:7F:76:DA:56:55:B6:F0:8A:9A:DB:44:87:1B:3C:C8:AE:76:05:B7:47:42:8F:57:CE:4C:F5:BB:C8:0A:56`. |
| CRL pública | HEAD no Windows retornou HTTP 200 e `application/pkix-crl`. O SHA-256 do conteúdo baixado via HTTP no WSL coincidiu com o arquivo local. `openssl crl -verify` confirmou a assinatura. Próxima atualização até 2027-12-02 11:36:17 UTC. |
| Preservação | Backup `/home/otavio/conn2flow-stack/Caddyfile.bak-req311-20261201-083513` conferido com `cmp` antes da alteração. Os hashes de `certs/distribuido.crt`, `certs/distribuido.key` e `certs/cert.crt` coincidiram antes e depois. Core, branch da REQ-310 e referências Git do repositório ficaram preservados. |

Para restaurar a configuração anterior, o operador pode gravar o conteúdo do backup sobre o Caddyfile existente, preservando o inode, e enviar `SIGUSR1` ao container. O estado local da emissão e da CRL está em `/home/otavio/conn2flow-stack/req311-pki.3R3Zy1`, com acesso `0700`.

## Handoff ao Macro-Arquiteto

Revisar a REQ-311 / BATCH-320 de `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, topologia `dupla`, autonomia `autonomo_monitorado`. A correção foi aplicada no WSL e validada com Schannel e OpenSSL. O aceite do domínio distribuído passou. O teste estrito em `conn2flow.local` segue pendente devido ao erro de revogação pré-existente. A verificação comparativa comprovou ausência de regressão. Conferir o [checklist](../validation/VALIDATION-CHECKLIST.md#batch-320--req-311) e avaliar se a pendência do certificado compartilhado requer escopo próprio. Homologação humana pendente. Handoff registrado aqui porque o MCP Hub não estava disponível.

### Aprendizados da rodada

A distinção entre confiança da CA, SAN e consulta de revogação precisou de medições separadas. A skill `c2f-docker-environment` cobre operações de container, mas não detalha o reload do Caddy com `admin off` e o bind mount de um arquivo individual. Um exemplo com `caddy validate`, verificação do mount e reload por `SIGUSR1` em Caddy 2.11+ documentaria o caminho usado nesta rodada. [Documentação do Caddy](https://caddyserver.com/docs/command-line#signals)
