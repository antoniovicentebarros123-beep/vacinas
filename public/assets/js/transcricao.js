/**
 * Grelha de transcrição: alterna a data quando esta não consta do cartão.
 */
(function () {
    'use strict';

    document.querySelectorAll('[data-data-desconhecida]').forEach(function (caixa) {
        caixa.addEventListener('change', function () {
            const identificador = caixa.getAttribute('data-data-desconhecida');
            if (!identificador) return;
            const data = document.querySelector('[data-data-desconhecida-alvo="' + identificador + '"]')
                || document.getElementById('data_dose_' + identificador);
            if (!data) return;
            data.disabled = caixa.checked;
            if (caixa.checked) data.value = '';
        });
    });
})();
