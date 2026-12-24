/**
 * REQ-428: aparência das telas públicas de acesso. O servidor já entrega a página com a escolha no <html>; aqui a troca muda o
 * atributo e grava o cookie do visitante, com um dos valores do seletor e nada mais. Nenhum pedido sai e a conta não é tocada.
 */
(function () {
    'use strict';
    const grupo = () => document.querySelector('[data-acesso-aparencia]');

    document.addEventListener('change', (evento) => {
        const opcao = evento.target, alvo = grupo();
        if (!alvo || !alvo.contains(opcao) || !opcao.checked) return;
        document.documentElement.setAttribute('data-c2f-appearance', opcao.value);
        document.cookie = `${alvo.dataset.cookie}=${opcao.value}; Path=${alvo.dataset.caminho}; Max-Age=31536000; SameSite=Lax`
            + (location.protocol === 'https:' ? '; Secure' : '');
    });

    // Página devolvida pelo "voltar" sem passar pelo servidor: vale a escolha mais recente.
    window.addEventListener('pageshow', (evento) => {
        const alvo = grupo();
        if (!evento.persisted || !alvo) return;
        const prefixo = `${alvo.dataset.cookie}=`;
        const par = document.cookie.split('; ').find((item) => item.startsWith(prefixo));
        const valor = par ? par.slice(prefixo.length) : 'original';
        const opcao = [...alvo.querySelectorAll('input')].find((item) => item.value === valor);
        if (!opcao) return;
        opcao.checked = true;
        document.documentElement.setAttribute('data-c2f-appearance', valor);
    });
})();
