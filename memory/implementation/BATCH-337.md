---
id: "BATCH-337"
title: "Controles UI 3.0 do admin-environment"
status: "implemented-pending-review"
date: "2026-12-03"
author: "executor"
target_repo: "conn2flow"
summary_short: "Migração dos controles de admin-environment para UI 3.0 em PT-BR e EN."
summary_medium: "Padroniza campos, switches, ações dinâmicas e alertas, com paridade bilíngue.\nA validação contempla os dois destinos do Lab e as suítes completas."
---

# BATCH-337 — REQ-328

[Requisição aprovada](../human-requests/req-328.md)

Core `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. Topologia `dupla`, autonomia `autonomo_monitorado`, Categoria C. Branch `feat/req-328-admin-environment-ui3-padronizacao`, criada sobre `07e24c29` da `feat/req-327-parque-dominios-e-dominio-primario`.

- [x] Ler a requisição, abrir a branch e auditar os templates e a saída dinâmica.
- [x] Migrar os controles em PT-BR e EN, com recompilação e minificação.
- [x] Concluir as suítes e validar a publicação final nos dois Labs.
- [x] Registrar a validação Chromium e preparar a entrega ao Arquiteto Master.

## Implementação

- Os dois templates têm 92 controles estáticos cada. A comparação com `07e24c29` confirmou a preservação dos atributos funcionais dos controles existentes. Campos editáveis e somente leitura usam `c2fc-campo-entrada`, selects seguem `data-c2f-select`, switches reutilizam o checkbox nativo e o domínio primário mantém o rádio nativo com os tokens de ação e foco da UI 3.0.
- A saída PHP e JavaScript de perfis, idiomas e mensagens passou a usar switches, rótulos, botões e notas oficiais. A busca de perfis ganhou botões nativos com ativação pelo mouse e teclado. Todos os atributos dos formulários que compõem o payload AJAX foram preservados.
- A auditoria encontrou os selects `html_sanitize` e `html_sanitize_js` ausentes no template EN. A seção foi espelhada com as mesmas opções e traduções do módulo. O teste de ordem do acesso restrito passou a verificar os IDs em ambos os idiomas.
- A inspeção visual identificou switches da lista de perfis próximos demais quando quebravam linha. As listas de perfis e idiomas passaram a usar uma linha por opção, com espaço próprio para o rótulo.
- `resources:sync --resource=admin-environment` gerou os dois `.precompiled.css`, o manifesto Tailwind e as sementes de páginas e traduções. O módulo subiu para `1.0.11` e `assets:minify` atualizou o derivado e seu manifesto.

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit completo | 2.247 testes e 26.241 asserções em exportação LF com MariaDB isolado por socket, bootstrap completo e testes de banco ativos. Saída 0, com 5 depreciações e 4 depreciações do PHPUnit. |
| TailwindRecursosTest | 28/28, 2.309 asserções. As duas folhas do módulo foram recompiladas via `resources:sync`. |
| Vitest | 775/775 em 73 arquivos. |
| Publicação | `./c2f manager:update-all --transport=ssh --target=<destino>`, em sequência para `conn2flow-site-local` e `conn2flow-site-distribuido-lab`. As seis etapas concluíram nos dois alvos, com manutenção desligada. Registros finais de atualização `985` e `92`, respectivamente. |
| Chromium | 48 combinações de Lab, idioma, largura e aba. HTTP 200, zero rolagem horizontal, controles dentro dos painéis, alinhamento dos pares campo/botão e switches sem sobreposição. Zero erros de página e de console. |
| Interações | Salvamento real e restauração de `SITE_NAME`, inspeção do payload completo antes de enviar apenas a chave de teste, busca e remoção de perfis por mouse e pela tecla Enter, adição/remoção de domínio na interface e fallback da seleção, autorização/revogação do bypass do navegador e troca do idioma padrão na interface. |
| Integrações | Cinco URLs OAuth verificadas na área de transferência em cada Lab. Google e Meta passaram no teste real do Central com as credenciais já validadas. Nos dois Labs, o backend recusou credenciais vazias e a interface tratou o sucesso simulado. O Distribuído não tinha credenciais previamente validadas para o teste real. SMTP foi exercitado com resposta simulada. |

[Roteiro Chromium](../validation/req328/lab.cjs) · [Resultados](../validation/req328/lab.json) · [Central 1280](../validation/req328/central-1280.webp) · [Central 390](../validation/req328/central-390.webp) · [Distribuído 1280](../validation/req328/distribuido-1280.webp) · [Distribuído 390](../validation/req328/distribuido-390.webp)

O roteiro lê os cookies de teste produzidos por `./c2f auth:cookie --project=<destino> --out=temp/req328-<destino>.cookies` e grava as capturas sem valores digitados nos campos. Execute `node memory/validation/req328/lab.cjs` a partir da raiz.

O build local registrou seis avisos de Tailwind em recursos fora do módulo e o aviso de `dist/` sem DocumentRoot local. A publicação de `dist/` nos Labs passou na etapa 6. No Distribuído, a sincronização também processou os metadados da página 404 e preservou a personalização local.

A verificação dos formulários de PayPal e CAPTCHA cobriu a renderização e a seleção de opções. Os testes do navegador não incluíram envio de e-mail, validação externa de CAPTCHA, consulta a PayPal ou geração de conteúdo por IA.

## Entrega para revisão

- `a7fd7049` migra os controles e compila os recursos.
- `c87ef533` verifica a ordem dos controles de acesso restrito nos dois idiomas.
- `f243a1c1` ajusta o alinhamento dos switches nas listas dinâmicas.
- Próxima ação do Arquiteto Master é revisar o diff `07e24c29..HEAD` e as evidências do Chromium. Este relatório é o recibo de entrega do modo `autonomo_monitorado`, pois o MCP Hub de despacho está indisponível na sessão. Revisão e homologação humana pendentes.

## Relatório para o AI Workspace

1. **Contexto.** Core `conn2flow`, REQ-328 e BATCH-337, migração visual e paridade de `admin-environment`.
2. **Atritos.** A seção de limpeza de HTML faltava em EN e um teste herdado usava o texto do título para medir a ordem. A verificação inicial de salvamento no navegador podia aceitar a mensagem anterior do bypass antes de o POST de gravação terminar.
3. **Skills consultadas.** `c2f-persona-executor`, fluxo e indexação MDD, interface, Tailwind, sincronização de recursos, pipeline SSH, Windows, inspeção visual e validação de projeto.
4. **Correções verificadas.** O teste de ordem compara IDs nos dois idiomas. O teste de salvamento espera a resposta `salvar` e recarrega a página para conferir a persistência.
5. **Ajuste sugerido.** Acrescentar à skill de inspeção visual a espera pela resposta específica quando vários fluxos reutilizam a mesma área de status.
