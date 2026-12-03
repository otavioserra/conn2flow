---
id: "BATCH-336"
title: "Parque de domínios e domínio primário"
status: "implemented-pending-review"
date: "2026-12-03"
author: "executor"
target_repo: "conn2flow"
summary_short: "Gestão bilíngue do parque de domínios e resolução do domínio primário no Core."
summary_medium: "Inclui persistência no painel, URLs externas, callback OAuth e o adendo de segurança em tokens e proxies.\nValidação automatizada e inspeção em PT-BR e EN nos dois destinos do Lab."
---

# BATCH-336 — REQ-327

[Requisição](../human-requests/req-327.md)

Core `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Topologia `dupla`, autonomia `autonomo_monitorado`.

Branch `feat/req-327-parque-dominios-e-dominio-primario`, base `f2f62377` após `gestor-v3.1.0`. O único arquivo inicialmente não rastreado era o intake aprovado, preservado na branch de trabalho. Pipeline completo porque a interface inclui Tailwind.

- [x] Conferir a base Git e ler a REQ-327.
- [x] Abrir a branch e registrar o lote.
- [x] Implementar os helpers, as URLs e o painel bilíngue.
- [x] Incluir o adendo de segurança sobre gravação de tokens e validação de CIDR.
- [x] Compilar os recursos e rodar PHPUnit, Tailwind e Vitest.
- [x] Publicar nos dois Labs e validar no Chromium.
- [x] Aplicar a UI 3.0 ao campo de domínio e repetir a publicação e a validação visual.
- [x] Registrar evidências para o Arquiteto Master.

## Implementação

- O Core carrega os domínios da instalação a partir de `autenticacoes/` e resolve o primário configurado apenas se ele pertencer ao parque. O filtro `gestor.dominio.primario` participa da resolução no runtime. A CLI usa o primário configurado e consulta o filtro quando há uma conexão de banco disponível.
- O painel valida os hostnames e grava as duas chaves no mesmo salvamento atômico do `.env`. A opção padrão volta a ser selecionada quando o domínio estacionado marcado como primário é removido. O campo `#site-domain-new` usa o contêiner e o input da UI 3.0, exemplo traduzido e botão primário alinhado com o campo.
- Em origens privadas ou fora do parque público, um primário público configurado recebe o início do login OAuth antes da criação do `state`. O vínculo de uma conta já autenticada exige abrir uma sessão no domínio primário quando o callback mudar de origem. As URLs copiáveis de OAuth e exclusão de dados da Meta são atualizadas na própria resposta ao salvamento.
- O adendo aplicou `banco_escape_field()` aos dois inserts de `usuarios_tokens` e aos inserts de access e refresh em `oauth2_tokens`. Os IPs gravados nesses fluxos e nos registros de acesso de autenticação e formulários vêm de `ip_get()`, que valida o endereço. `TRUSTED_PROXY_IPS` reaproveita o parser da comparação de IP e CIDR para validar os prefixos durante o bootstrap.

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit | 2.247 testes na exportação LF com MariaDB isolado e bootstrap completo. Inclui regras de domínio, filtro, OAuth, persistência e os quatro inserts de tokens com aspas e barra invertida, além da ausência de `User-Agent`. |
| Tailwind | `TailwindRecursosTest` com 28 testes, também executado em separado. CSS pré-compilado nos dois idiomas e JavaScript minificado com metadado `1.0.10`. |
| Vitest | 775 testes em 73 arquivos, incluindo quatro casos do painel de domínios. |
| Playwright | 10 aprovados. Três cenários condicionados a credenciais de login e dados/rotas de publicadores foram pulados pela configuração da suíte. |
| Publicação | `./c2f manager:update-all --transport=ssh` em sequência para `conn2flow-site-local` e `conn2flow-site-distribuido-lab`. Ambos concluíram as seis etapas. |
| Chromium | Oito combinações de Lab, idioma e largura. Campo e botão com 42 px, borda de 1 px, raio de 8 px e sem rolagem horizontal. As duas instalações recusaram a alteração protegida, persistiram a seleção, exibiram as URLs novas e restauraram a configuração original ao final. A página pública continuou retornando 200 pelo host do Lab, com canonical e alternates no primário temporário e cookies limitados ao host da requisição. |

[Roteiro Chromium](../validation/req327/lab.cjs) · [Resultados](../validation/req327/lab.json) · [Central desktop](../validation/req327/central.png) · [Distribuído mobile](../validation/req327/distribuido.png)

## Entrega para revisão

- `30ba1d7a` implementa o parque e o primário.
- `633ea7bf` incorpora o adendo de segurança.
- `dff95c50` integra o campo à UI 3.0 e recompila os recursos.
- O teste do Central confirmou o redirecionamento inicial do OAuth. O Distribuído não tinha provedor Google ativo e validado para iniciar o fluxo. O consentimento real no provedor não foi exercitado.
- Revisão do Arquiteto Master e homologação humana pendentes.

## Relatório para o AI Workspace

1. **Contexto.** Core `conn2flow`, REQ-327/BATCH-336, domínios, OAuth, painel e adendo de segurança.
2. **Atritos.** O Bash padrão do Windows chamou o WSL com caminho Windows. O WSL também não conseguiu usar o binário nativo de Tailwind instalado para Windows.
3. **Skills consultadas.** As orientações de shell e pipeline cobrem o pareamento de SSH e rsync, mas a escolha do Bash ainda depende do ponto de entrada.
4. **Solução verificada.** O pipeline rodou no Git Bash com as dependências Windows em ambos os Labs. A suíte PHP rodou separadamente em Linux, com MariaDB isolado por socket Unix.
5. **Ajuste sugerido.** Documentar a chamada explícita pelo Git Bash para o pipeline SSH no Windows e manter separado o ambiente Linux de testes.
