document.addEventListener('DOMContentLoaded', function () {
    const resultados = document.querySelector('[data-imprimir-relatorio="true"]');
    if (resultados) {
        window.print();
    }
});
