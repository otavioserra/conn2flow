### 6.1 Carregamento Sob Demanda

```javascript
// ✅ CORRETO — carregar SDK apenas quando necessário
function carregarGatewaySDK(gateway) {
    if (gateway === 'stripe' && !window.Stripe) {
        return carregarScript('https://js.stripe.com/v3/');
    }
    if (gateway === 'paypal' && !window.paypal) {
        return carregarScript(`https://www.paypal.com/sdk/js?client-id=${clientId}`);
    }
    return Promise.resolve();
}

// Ao selecionar método de pagamento
seletorGateway.addEventListener('change', async (e) => {
    await carregarGatewaySDK(e.target.value);
    inicializarFormularioPagamento(e.target.value);
});
```

### 6.2 Auditoria de Tráfego de Rede

- Em testes E2E (Playwright), interceptar requisições de rede via `page.on('request')` para certificar que SDKs de gateways **não selecionados** não estão sendo carregados.
- Classes CSS dos containers de gateway não selecionado devem receber `hidden` para evitar renderização do iframe.

---
