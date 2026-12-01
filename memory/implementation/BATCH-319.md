---
id: "BATCH-319"
title: "REQ-310 — Gestão de idiomas ativos no admin-environment"
status: "implemented-pending-review"
date: "2026-12-01"
author: "executor"
target_repo: "conn2flow"
request: "REQ-310"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Gestão de idiomas ativos com catálogo Core + Projeto, proteção do padrão e gravação atômica do .env."
summary_medium: "Interface bilíngue, validação do par LANGUAGES/LANGUAGE_DEFAULT e normalização compartilhada pelo Gestor. PHPUnit, Vitest e compilação de recursos verificados."
---

# BATCH-319 — REQ-310

- Repositório `conn2flow` em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. [Requisição](../human-requests/req-310.md).
- Branch `feat/req-310-admin-environment-languages` criada em `main` local (`6c072a35`). A referência `origin/main` observada estava em `fff97fbf`, com divergência 1/1. O lote mantém as duas referências e inclui apenas o escopo da REQ-310.
- Topologia `dupla` e autonomia `autonomo_monitorado`.

## Rodada 1 em 1º de dezembro de 2026

- [x] Normalizar códigos e garantir a presença do idioma padrão em `$_GESTOR['languages']`. Conferir os consumidores do filtro SQL, roteamento, cookie e seletor em `gestor.php`.
- [x] Unir os mapas do Core e do projeto aos idiomas ativos, com ordem estável e prioridade de rótulos em variável traduzida, nome do mapa e código. Escapar o HTML renderizado.
- [x] Implementar a lista bilíngue e sincronizar as opções e o bloqueio do padrão. Enviar também o código do checkbox desabilitado.
- [x] Validar o payload no servidor e gravar o par de configurações sob trava, com substituição atômica. A requisição que omite a lista usa os idiomas ativos do runtime para validar o padrão.
- [x] Regenerar minificado, manifesto, checksums e dados das duas páginas. Executar as suítes e registrar o resultado.

| Verificação | Resultado |
| --- | --- |
| PHPUnit focado (`AdminEnvironmentLanguagesReq310Test.php`) | 6 testes, 35 asserções. Cobre normalização, descoberta com mapa ausente ou inválido, precedência dos rótulos, CSV e array, rejeição de quebras de linha e códigos desconhecidos, proteção do padrão, gravação AJAX e preservação byte a byte do restante do arquivo de teste, inclusive comentário inline, BOM, finais de linha mistos e conteúdo multilinha. |
| PHPUnit completo (`php vendor/bin/phpunit --configuration phpunit.xml`) | No checkout Windows, 21 falhas por CRLF e 1 erro OpenSSL conforme o BATCH-318. Em export LF com `OPENSSL_CONF` da instalação PHP, 2.108 testes, 22.884 asserções, zero falhas e erros, 11 skips, 4 depreciações da aplicação e 4 do PHPUnit. Código de saída 0. |
| Vitest completo (`npm test`) | 745 testes em 67 arquivos. Os 2 testes do lote exercitam jQuery e o script do módulo, preservação dos valores, CSV com o padrão desabilitado e troca dinâmica do padrão e das opções. |
| Lint e minificação | `php -l` e `node --check` nos arquivos alterados. `assets:minify` regenerou apenas o módulo. `assets:minify --verificar` encontrou 0 derivados desatualizados em 75 fontes. Módulo `1.0.7`, página EN `1.42` e PT-BR `1.44`. |
| Recursos e Tailwind | `resources:sync --only=pages,variables --resource=admin-environment` compilou as duas páginas em export isolado. A comparação por idioma, módulo e ID confirmou somente 2 páginas alteradas, 12 variáveis adicionadas e nenhuma retirada. O CSS EN gerado coincidiu com a versão anterior. O compilador emitiu seis avisos relativos a outros recursos. A etapa opcional de publicação em `dist/` ficou sem DocumentRoot no export. |

## Handoff

O Macro-Arquiteto pode revisar com `git diff main...feat/req-310-admin-environment-languages` e repetir os comandos do lote na raiz acima. A validação de instalação e a homologação humana ficam pendentes. A compilação ocorreu em cópia descartável, e os testes de persistência usaram arquivos temporários. A entrega é um commit local na branch de trabalho.

## Dificuldades e aprendizados

O PHPUnit da raiz carrega um autoloader próprio. O teste focado carrega também o autoloader do Gestor para usar o mesmo parser Dotenv da aplicação. A rotina de validação pode documentar esse passo e o uso de export LF com `OPENSSL_CONF` para repetir a suíte no Windows. A comparação dos registros compilados permitiu incorporar os derivados do módulo sem misturar mudanças de outros recursos.
