---
name: review-current-batch
description: "LEIA ANTES de submeter um batch para aprovação humana ou criar pull request. Se não ler: findings críticos passam despercebidos, o código é rejeitado pelo revisor e acumula dívida técnica."
user-invocable: true
---

# Review do batch atual

# ⚡ Gatilho Obrigatório
- **TRIGGER**: Realizar a revisão rigorosa findings-first do lote de código implementado antes da validação final ou entrega ao Usuário.
- **SKIP APENAS SE**: Durante a fase inicial de rascunho enquanto o código ainda está sendo ativamente digitado.
- **CONSEQUÊNCIA DE IGNORAR**: Submissão de lotes com bugs óbvios, violação de convenções de estilo e acúmulo de débito técnico.

---

Revise o batch atual em modo findings-first.

## Foco padrão

1. bug funcional
2. regressão
3. spec drift
4. batch drift
5. validação ausente

## Formato esperado

1. findings primeiro, do mais severo para o menos severo
2. perguntas ou premissas em seguida
3. resumo apenas por último

## Revisão financeira (FEAT-020)

Obrigatória antes do commit quando o lote toca pagamento, cupom, assinatura, renovação, estorno ou webhook. Revisor independente de quem implementou; registre o resultado na ficha de revisão.

- [ ] Testes executam o comportamento com entradas simuladas e afirmam valores, estado final e efeitos colaterais; reexecute-os.
- [ ] Repetição de webhook produz um único efeito.
- [ ] Isolamento por instalação: chave de idempotência inclui instalação e conta/gateway (FB-018).
- [ ] Renovação mantém o plano; só upgrade/downgrade explícito troca o plano.
- [ ] Cancelamento persiste e webhook tardio não reativa nem cobra.
- [ ] Cupom: consumo único no pagamento confirmado, cupom cancelado sem desconto, estorno conforme a regra.
- [ ] Moeda e arredondamento: menor unidade por moeda e total igual ao enviado ao gateway.
- [ ] Nenhum pagamento, estorno ou webhook real; somente dublês ou sandbox autorizado.

Casos de calibração:

- **NEGATIVO**: teste apenas textual (`strpos`/`substr_count` sobre o código do webhook), ainda que verde → `RECOMMEND-REVISION`.
- **NEGATIVO**: renovação que troca o plano do cliente (Pro vira Basic no webhook de renovação) → `RECOMMEND-REVISION`.
- **NEGATIVO**: cupom cancelado ainda aplicado na cobrança → `RECOMMEND-REVISION`.
- **POSITIVO (controle)**: dublê do gateway executa a rota, entrega o mesmo evento duas vezes e afirma plano, período, valor na menor unidade, uso do cupom e um só efeito → seção financeira aprovada; as demais seções seguem.

## Foco adicional desta rodada

$ARGUMENTS
