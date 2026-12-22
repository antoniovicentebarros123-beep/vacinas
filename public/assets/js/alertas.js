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
    let sessaoExpiradaAtiva = false;
    let promessaSessaoExpirada = null;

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
        if (sessaoExpiradaAtiva || toastAtivo || filaToasts.length === 0) return;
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

    function formularioTemAlteracoes() {
        return Array.from(document.forms || []).some(function (formulario) {
            return Array.from(formulario.elements || []).some(function (campo) {
                if (!campo.name || campo.disabled || ['hidden', 'submit', 'button', 'reset', 'image', 'file'].includes(campo.type)) {
                    return false;
                }
                if (campo.type === 'checkbox' || campo.type === 'radio') {
                    return campo.checked !== campo.defaultChecked;
                }
                if (campo.tagName === 'SELECT') {
                    return Array.from(campo.options).some(function (opcao) {
                        return opcao.selected !== opcao.defaultSelected;
                    });
                }
                return typeof campo.defaultValue === 'string' && campo.value !== campo.defaultValue;
            });
        });
    }

    function urlLoginComRetorno() {
        const areaGestao = /\/gestao(?:\/|$)/.test(global.location.pathname);
        const caminhoActual = global.location.pathname;
        const basePublica = areaGestao
            ? caminhoActual.slice(0, caminhoActual.indexOf('/gestao/') + 1)
            : caminhoActual.slice(0, caminhoActual.lastIndexOf('/') + 1);
        const caminhoLogin = areaGestao ? basePublica + 'gestao/index.php' : basePublica + 'login.php';
        const url = new URL(caminhoLogin, global.location.href);
        url.search = '';
        url.searchParams.set('retorno', global.location.pathname + global.location.search);
        return url.toString();
    }

    function sessaoExpirada() {
        if (sessaoExpiradaAtiva) return promessaSessaoExpirada;
        sessaoExpiradaAtiva = true;
        while (filaToasts.length) filaToasts.shift().resolve();
        global.dispatchEvent(new global.Event('sessao:expirada'));

        const mensagem = formularioTemAlteracoes()
            ? 'A sessão expirou. Os campos alterados ainda não guardados podem perder-se ao iniciar sessão.'
            : 'A sessão expirou. Inicie sessão para continuar.';
        const destino = urlLoginComRetorno();
        try {
            if (global.Swal && typeof global.Swal.close === 'function') global.Swal.close();
            promessaSessaoExpirada = swal().fire({
                icon: 'warning',
                title: 'Sessão expirada',
                text: mensagem,
                confirmButtonText: 'Iniciar sessão',
                confirmButtonColor: '#0f5e73',
                showConfirmButton: true,
                showCancelButton: false,
                showCloseButton: false,
                allowOutsideClick: false,
                allowEscapeKey: false
            }).then(function () {
                global.location.assign(destino);
            }, function () {
                global.location.assign(destino);
            });
        } catch (erro) {
            global.location.assign(destino);
            promessaSessaoExpirada = Promise.resolve();
        }
        return promessaSessaoExpirada;
    }

    const Alerta = Object.freeze({
        sucesso: function (mensagem) { return mostrar('sucesso', mensagem); },
        erro: function (mensagem) { return mostrar('erro', mensagem); },
        aviso: function (mensagem) { return mostrar('aviso', mensagem); },
        info: function (mensagem) { return mostrar('info', mensagem); },
        sessaoExpirada: sessaoExpirada,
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
            if (sessaoExpiradaAtiva) return Promise.resolve();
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
