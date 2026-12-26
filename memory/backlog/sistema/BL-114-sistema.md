---
id: "BL-114"
title: "Passkeys e opção de acesso sem senha"
status: "promoted"
date: "2026-12-18"
author: "architect"
target_repo: "conn2flow"
summary_short: "Evoluir para autenticação resistente a phishing sem bloquear recuperação."
---

# BL-114 — Passkeys e opção de acesso sem senha

Promovido para [REQ-384](../../human-requests/sistema/passkeys/req-384.md) / BATCH-394 na próxima onda.

Depois da REQ-377, avaliar WebAuthn com verificação local de usuário obrigatória e validada pelo servidor. Cobrir origens e domínios distribuídos, segundo dispositivo, recuperação, revogação e compatibilidade do app. Permitir desligar senha pelo painel somente com método alternativo verificado e caminho de recuperação. Não considerar código de e-mail isolado como MFA. Avaliar padrão por perfil antes de migrar existentes.

Referências [OWASP MFA](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html) e [NIST SP 800-63B](https://pages.nist.gov/800-63-4/sp800-63b.html).
