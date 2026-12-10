document.addEventListener('DOMContentLoaded', function () {
    const documento = document.querySelector('.cartao-documento');
    if (!documento) {
        return;
    }

    const formato = documento.dataset.formatoImpressao === 'A4' ? 'A4' : 'A5';
    document.documentElement.dataset.cartaoFormato = formato;

    if (documento.dataset.imprimirAutomatico === 'true') {
        window.print();
    }
});
