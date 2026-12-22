(function () {
    'use strict';

    const controladores = new Set();
    let sessaoInterrompida = false;

    window.addEventListener('sessao:expirada', function () {
        sessaoInterrompida = true;
        controladores.forEach(function (controlador) { controlador.abort(); });
    });

    function notificarErro(formulario, mensagem) {
        if (sessaoInterrompida) return;
        if (formulario.dataset.erroNotificado === '1') return;
        formulario.dataset.erroNotificado = '1';
        window.Alerta.toast('erro', mensagem).catch(function () {});
    }

    document.addEventListener('submit', function (evento) {
        const formulario = evento.target.closest('.whatsapp-preparar-form');
        if (!formulario) return;
        evento.preventDefault();
        if (sessaoInterrompida) return;
        if (formulario.dataset.pedidoPendente === '1') return;

        const janela = window.open('about:blank', '_blank');
        if (!janela) {
            notificarErro(formulario, 'Permita a abertura do separador para preparar o WhatsApp.');
            return;
        }
        janela.opener = null;
        formulario.dataset.pedidoPendente = '1';
        const botao = formulario.querySelector('button[type="submit"]');
        botao.disabled = true;
        const controlador = new AbortController();
        controladores.add(controlador);

        fetch(formulario.action, {
            method: 'POST',
            body: new FormData(formulario),
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: controlador.signal
        }).then(function (resposta) {
            if (resposta.status === 401) {
                if (window.Alerta && typeof window.Alerta.sessaoExpirada === 'function') {
                    window.Alerta.sessaoExpirada();
                }
                const erroSessao = new Error('A sessão expirou.');
                erroSessao.status = 401;
                throw erroSessao;
            }
            return resposta.json().then(function (dados) {
                if (!resposta.ok || !dados.ok) {
                    throw new Error(dados.erro || 'Não foi possível preparar a mensagem.');
                }
                const url = new URL(dados.url);
                if (url.protocol !== 'https:' || url.hostname !== 'wa.me') {
                    throw new Error('O endereço de WhatsApp recebido não é válido.');
                }
                janela.location.replace(url.href);
                const ultimoContacto = formulario.closest('tr').querySelector('.js-ultimo-contacto');
                if (ultimoContacto) {
                    ultimoContacto.textContent = dados.data_contacto + ' · WhatsApp';
                }
                formulario.dataset.erroNotificado = '0';
                window.Alerta.toast('sucesso', 'Contacto registado. A mensagem está pronta no WhatsApp.').catch(function () {});
            });
        }).catch(function (erro) {
            janela.close();
            if (sessaoInterrompida || (erro && erro.status === 401)) return;
            notificarErro(
                formulario,
                erro && erro.message ? erro.message : 'Não foi possível registar o contacto ou preparar o WhatsApp.'
            );
        }).finally(function () {
            controladores.delete(controlador);
            formulario.dataset.pedidoPendente = '0';
            botao.disabled = false;
        });
    });
})();
