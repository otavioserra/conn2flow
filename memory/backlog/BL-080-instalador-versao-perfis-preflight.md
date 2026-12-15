---
id: "BL-080"
title: "Instalação reproduzível do Gestor e proteção do banco"
status: "IN-DISCUSSION"
date: "2026-12-13"
author: "architect"
target_repo: "conn2flow"
summary_short: "Fixar release, validar ambiente antes de gravar e garantir o primeiro acesso administrativo na linha 3."
summary_medium: "Fixar release, validar ambiente antes de gravar e garantir o primeiro acesso administrativo na linha 3.\nProposta do Home para avaliação do arquiteto do Core. Sem autorização de implementação."
---

# BL-080 — Instalação reproduzível do Gestor e proteção do banco

Origem [Home · REQ-025 / BATCH-023, fases 1 e 2A](../../../conn2flow-home/memory/implementation/desktop/batch-023.md) · C1 · 13/12/2026.

Bloqueia a instalação do Gestor no piloto Home. Em [Installer.php](../../gestor-instalador/src/Installer.php), comparar instalador-v2.1.2 e main. A escolha automática de versão pode mudar e há fallback para gestor-v2.10.1. A limpeza remove tabelas. As mudanças 171f34b6 e 7e174e77 precisam ser verificadas no artefato publicado. O loop de dashboard foi relatado pelo Home e precisa de reprodução em base descartável.

## Critérios para promoção e aceite

- [ ] Suportar versão explícita, inclusive gestor-v3.1.9 como caso de referência, e conferir integridade com fonte confiável. Falha de catálogo, indisponibilidade ou hash incorreto interrompe antes de gravar. Proibir substituição silenciosa por outra versão. Preservar seleção automática explícita.
- [ ] Verificar PHP e extensões no processo que instala, permissões e conexão com o banco antes de qualquer limpeza. Cobrir localhost via socket e conexão TCP separadamente. Distinguir o piso da [REQ-290](../human-requests/req-290.md) de correções retroportadas. Documentação permanece no [BL-079](BL-079-requisitos-php-instalador.md).
- [ ] Banco não vazio fica preservado por padrão. Exigir destino identificado, confirmação específica e recuperação comprovada para limpeza. Demonstrar em banco descartável que cancelar ou falhar preserva tabelas e dados existentes.
- [ ] Instalação limpa com perfil administrativo correto, tenant acessível, login e dashboard sem ciclo. Verificar também negativa de acesso para perfil sem privilégio. Publicar somente após aprovação própria, com versão, hashes e teste do pacote distribuído.
