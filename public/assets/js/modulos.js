document.addEventListener('DOMContentLoaded', function () {
    const aplicacao = document.querySelector('.aplicacao');
    const botaoMenu = document.querySelector('.botao-menu');
    const primeiroItemMenu = document.querySelector('.barra-lateral .menu a');
    const formularioLogout = document.getElementById('logoutForm');
    const botaoSair = document.querySelector('[data-acao="sair"]');
    const menuMobile = window.matchMedia('(max-width: 62rem)');

    function alternarMenu(aberto, restaurarFoco = true) {
        if (!aplicacao || !botaoMenu) return;
        if (aberto && !menuMobile.matches) return;
        aplicacao.dataset.menu = aberto ? 'aberto' : 'fechado';
        botaoMenu.setAttribute('aria-expanded', String(aberto));
        botaoMenu.setAttribute('aria-label', aberto ? 'Fechar navegação' : 'Abrir menu');

        if (aberto && primeiroItemMenu) {
            primeiroItemMenu.focus();
        } else if (!aberto && restaurarFoco) {
            window.setTimeout(function () {
                if (menuMobile.matches && aplicacao.dataset.menu === 'fechado') {
                    botaoMenu.focus();
                }
            }, 0);
        }
    }

    if (botaoMenu && aplicacao) {
        botaoMenu.addEventListener('click', function () {
            alternarMenu(aplicacao.dataset.menu !== 'aberto');
        });
    }
    if (aplicacao) {
        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape' && menuMobile.matches && aplicacao.dataset.menu === 'aberto') {
                alternarMenu(false);
            }
        });
        document.addEventListener('click', function (evento) {
            if (aplicacao.dataset.menu !== 'aberto' || !(evento.target instanceof Element)) return;
            if (evento.target.closest('.botao-menu')) return;

            if (evento.target.closest('.menu a, .menu .item-menu') || !evento.target.closest('.barra-lateral')) {
                alternarMenu(false);
            }
        });
    }
    if (typeof menuMobile.addEventListener === 'function') {
        menuMobile.addEventListener('change', function (evento) {
            if (!evento.matches && aplicacao && aplicacao.dataset.menu === 'aberto') {
                alternarMenu(false, false);
            }
        });
    }
    if (botaoSair && formularioLogout) {
        botaoSair.addEventListener('click', function () {
            formularioLogout.submit();
        });
    }

    document.querySelectorAll('form[data-confirm], form[data-confirm-stock]').forEach(function (formulario) {
        formulario.addEventListener('submit', function (evento) {
            if (formulario.dataset.confirmada === 'true') {
                delete formulario.dataset.confirmada;
                return;
            }

            evento.preventDefault();
            if (!formulario.checkValidity()) {
                formulario.reportValidity();
                return;
            }
            if (formulario.dataset.confirmacaoPendente === 'true') return;
            formulario.dataset.confirmacaoPendente = 'true';

            let texto = formulario.dataset.confirm;
            if (formulario.hasAttribute('data-confirm-stock')) {
                const lote = formulario.elements.lote_id.selectedOptions[0];
                const tipo = formulario.elements.tipo.selectedOptions[0];
                const quantidade = formulario.elements.quantidade.value;
                texto = 'Vacina: ' + lote.dataset.vacina
                    + '. Tipo: ' + tipo.textContent.trim()
                    + '. Quantidade: ' + quantidade + ' dose(s).';
            }

            Promise.resolve().then(function () {
                return window.Alerta.confirmar({
                    titulo: formulario.dataset.confirmTitulo || 'Confirmar acção',
                    texto: texto || '',
                    textoConfirmar: formulario.dataset.confirmBotao || 'Confirmar',
                    motivoObrigatorio: formulario.hasAttribute('data-confirm-motivo-obrigatorio'),
                    perigo: formulario.hasAttribute('data-confirm-perigo')
                });
            }).then(function (confirmado) {
                if (confirmado) {
                    formulario.dataset.confirmada = 'true';
                    formulario.submit();
                }
            }).catch(function (erro) {
                console.error('Não foi possível apresentar a confirmação.', erro);
                if (window.Swal) {
                    window.Alerta.erro('Não foi possível apresentar a confirmação.').catch(function (erroAlerta) {
                        console.error('Não foi possível apresentar o erro da confirmação.', erroAlerta);
                    });
                }
            }).finally(function () {
                delete formulario.dataset.confirmacaoPendente;
            });
        });
    });

    document.querySelectorAll('[data-apenas-digitos]').forEach(function (campo) {
        campo.addEventListener('input', function () {
            campo.value = campo.value.replace(/\D/g, '');
        });
    });
});
