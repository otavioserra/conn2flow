---
title: "Plugins"
description: "Adicione módulos, recursos e migrações ao Conn2Flow sem alterar o core: entenda o formato do manifesto, a validação do instalador e os cuidados de isolamento."
section: concepts
order: 70
sources:
  - gestor/bibliotecas/plugins-installer.php
  - gestor/modulos/admin-plugins/admin-plugins.php
verified_at: 3b099ff0
---

# Plugins

Quando você precisa reutilizar um conjunto de módulos, recursos e tabelas em várias instalações do Conn2Flow — sem editar o núcleo do sistema —, a forma certa de empacotar essa entrega é como um **plugin**.

O módulo administrativo `admin-plugins` centraliza a instalação e a atualização desses pacotes, aceitando três origens diferentes:

- um arquivo `.zip` enviado diretamente;
- um repositório GitHub (público ou privado);
- um caminho local no servidor.

## Como o instalador processa um pacote

Ao receber um plugin, o instalador segue um fluxo de validação antes de colocá-lo em produção:

1. **Verificação de integridade (quando disponível):** se houver um arquivo `.sha256` acompanhando o `.zip`, a função `plugin_process()` valida o hash antes mesmo de extrair o conteúdo. Sem esse arquivo, o sistema ainda calcula o checksum para detectar se o pacote mudou e evitar reprocessamento desnecessário — mas isso serve apenas para otimização, não autentica a origem do arquivo.
2. **Extração em área temporária:** o pacote é extraído em `gestor/temp/plugins/<slug>/`.
3. **Validação do manifesto:** o instalador procura `manifest.json` e exige os campos `id`, `name` e `version` no formato semântico `x.y.z`. Se o manifesto estiver ausente ou a versão for inválida, a instalação é interrompida.
4. **Instalação e sincronização:** validado o pacote, os arquivos seguem para `gestor/plugins/<slug>/`. A instalação pode executar as migrações de banco do pacote e sincronizar os módulos e recursos declarados.

> [!WARNING]
> Instalar um plugin executa código PHP trazido pelo pacote, incluindo migrações de banco de dados. Sempre confirme a procedência do pacote e revise o `manifest.json` antes de instalar.

## Estrutura de módulos e cuidados importantes

Dentro de um plugin, os módulos ficam em `modules/<id>/` ou `modulos/<id>/`, seguindo o mesmo padrão do core: um arquivo JSON de definição e a pasta `resources/<idioma>/` para páginas, componentes e variáveis.

Ao criar ou instalar plugins, fique atento a dois detalhes da arquitetura atual:

- **IDs de módulo precisam ser únicos em toda a instalação:** a sincronização de [hooks](hooks.md) apaga registros antigos usando apenas o ID do módulo, sem diferenciar se ele pertence ao core ou a um plugin. Dois módulos com o mesmo ID sobrescrevem os hooks um do outro.
- **Widgets em plugins:** o renderizador atual de [widgets](widgets.md) procura apenas dentro de `gestor/modulos/`. Um widget que exista somente sob `plugins/` não é encontrado por esse caminho.
