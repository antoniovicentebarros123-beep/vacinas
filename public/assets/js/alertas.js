(function (global) {
    'use strict';

    const rotulos = {
        sucesso: { icone: 'success', titulo: 'Sucesso' },
        erro: { icone: 'error', titulo: 'Erro' },
        aviso: { icone: 'warning', titulo: 'Atenção' },
        info: { icone: 'info', titulo: 'Informação' }
    };
    const filaToasts = [];
    let toastAtivo = false;

    function swal() {
        if (!global.Swal) {
            throw new Error('A biblioteca de alertas não foi carregada.');
        }
        return global.Swal;
    }

    function mostrar(tipo, mensagem) {
        const configuracao = rotulos[tipo] || rotulos.info;
        return swal().fire({
            icon: configuracao.icone,
            title: configuracao.titulo,
            text: String(mensagem),
            confirmButtonText: 'OK',
            confirmButtonColor: '#0f5e73'
        });
    }

    function processarFilaToasts() {
        if (toastAtivo || filaToasts.length === 0) return;
        toastAtivo = true;
        const item = filaToasts.shift();
        const configuracao = rotulos[item.tipo] || rotulos.info;
        const tempo = item.tipo === 'erro' ? undefined : (item.tipo === 'sucesso' ? 4000 : 6000);

        try {
            swal().fire({
                toast: true,
                position: 'top-end',
                icon: configuracao.icone,
                title: item.mensagem,
                showConfirmButton: false,
                showCloseButton: true,
                timer: tempo,
                timerProgressBar: tempo !== undefined,
                didOpen: function (toast) {
                    toast.setAttribute('role', item.tipo === 'erro' ? 'alert' : 'status');
                    toast.setAttribute('aria-live', item.tipo === 'erro' ? 'assertive' : 'polite');
                }
            }).then(item.resolve, item.reject).finally(function () {
                toastAtivo = false;
                processarFilaToasts();
            });
        } catch (erro) {
            item.reject(erro);
            toastAtivo = false;
            processarFilaToasts();
        }
    }

    const Alerta = Object.freeze({
        sucesso: function (mensagem) { return mostrar('sucesso', mensagem); },
        erro: function (mensagem) { return mostrar('erro', mensagem); },
        aviso: function (mensagem) { return mostrar('aviso', mensagem); },
        info: function (mensagem) { return mostrar('info', mensagem); },
        confirmar: function (opcoes) {
            const dados = opcoes || {};
            const notaMotivo = dados.motivoObrigatorio
                ? '\n\nSerá enviado o motivo obrigatório preenchido no formulário.'
                : '';
            return swal().fire({
                icon: dados.perigo ? 'warning' : 'question',
                title: String(dados.titulo || 'Confirmar acção'),
                text: String(dados.texto || '') + notaMotivo,
                showCancelButton: true,
                confirmButtonText: String(dados.textoConfirmar || 'Confirmar'),
                cancelButtonText: 'Cancelar',
                confirmButtonColor: dados.perigo ? '#b42318' : '#0f5e73',
                cancelButtonColor: '#64748b',
                reverseButtons: true,
                focusCancel: true
            }).then(function (resultado) {
                return resultado.isConfirmed;
            });
        },
        toast: function (tipo, mensagem) {
            const normalizado = rotulos[tipo] ? tipo : 'info';
            return new Promise(function (resolve, reject) {
                filaToasts.push({ tipo: normalizado, mensagem: String(mensagem), resolve: resolve, reject: reject });
                processarFilaToasts();
            });
        }
    });

    global.Alerta = Alerta;

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-flash]').forEach(function (elemento) {
            const tipo = elemento.dataset.flashTipo || 'info';
            const mensagem = elemento.textContent.trim();
            if (!mensagem) return;
            elemento.hidden = true;
            Alerta.toast(tipo, mensagem).catch(function () {
                elemento.hidden = false;
            });
        });
    });
})(window);
