(function () {
    'use strict';

    function moduloDe(formulario) {
        return formulario.dataset.pesquisa;
    }

    function obterApi(formulario) {
        return formulario.dataset.pesquisaApi;
    }

    function actualizarUrl(formulario, termo) {
        const url = new URL(formulario.action || window.location.href, window.location.href);
        url.search = '';
        if (termo !== '') url.searchParams.set('q', termo);
        window.history.replaceState(null, '', url.pathname + url.search + url.hash);
    }

    function iniciar(formulario) {
        const campo = formulario.querySelector('input[name="q"]');
        const alvo = document.querySelector(formulario.dataset.pesquisaAlvo || '');
        const contador = document.querySelector(formulario.dataset.pesquisaContador || '');
        const estado = document.querySelector(formulario.dataset.pesquisaEstado || '');
        const paginacao = document.querySelector(formulario.dataset.pesquisaPaginacao || '');
        if (!campo || !alvo) return;

        const htmlInicial = alvo.innerHTML;
        const contadorInicial = contador ? contador.textContent : '';
        const paginacaoInicial = paginacao ? paginacao.hidden : false;
        let controlador = null;
        let temporizador = null;
        let pedidoAtual = 0;
        let erroContinuo = false;

        function indicar(texto) {
            if (estado) estado.textContent = texto;
        }

        function contarLinhas() {
            return alvo.querySelectorAll('tr:not(.vazio)').length;
        }

        function reporListaInicial() {
            alvo.innerHTML = htmlInicial;
            if (contador) contador.textContent = contadorInicial;
            if (paginacao) paginacao.hidden = paginacaoInicial;
            indicar('');
        }

        function mostrarErro(mensagem) {
            indicar(mensagem);
            if (erroContinuo) return;
            erroContinuo = true;
            if (window.Alerta && typeof window.Alerta.toast === 'function') {
                window.Alerta.toast('erro', mensagem).catch(function () {});
            }
        }

        async function pesquisar(termo) {
            if (controlador) controlador.abort();
            controlador = new AbortController();
            const idPedido = ++pedidoAtual;
            const url = new URL(obterApi(formulario), window.location.href);
            url.searchParams.set('modulo', moduloDe(formulario));
            url.searchParams.set('q', termo);
            indicar('A pesquisar…');
            actualizarUrl(formulario, termo);

            try {
                const resposta = await fetch(url.toString(), {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'text/html, application/json' },
                    signal: controlador.signal
                });
                if (!resposta.ok) {
                    const corpo = await resposta.json().catch(function () { return null; });
                    const mensagem = corpo && typeof corpo.erro === 'string'
                        ? corpo.erro
                        : (resposta.status === 401
                            ? 'A sessão expirou. Inicie sessão novamente.'
                            : (resposta.status === 403
                                ? 'Não tem permissão para pesquisar estes registos.'
                                : 'Não foi possível concluir a pesquisa.'));
                    throw new Error(mensagem);
                }

                const html = await resposta.text();
                if (idPedido !== pedidoAtual) return;
                const documento = new DOMParser().parseFromString('<table><tbody>' + html + '</tbody></table>', 'text/html');
                const linhas = documento.querySelector('tbody');
                if (!linhas) throw new Error('A resposta da pesquisa é inválida.');
                alvo.replaceChildren.apply(alvo, Array.from(linhas.childNodes));

                const total = Number(resposta.headers.get('X-Resultado-Total') || 0);
                const mostrados = Number(resposta.headers.get('X-Resultado-Mostrado') || contarLinhas());
                const temMais = resposta.headers.get('X-Resultado-Tem-Mais') === '1';
                if (contador) {
                    contador.textContent = mostrados === 0
                        ? 'Nenhum resultado encontrado.'
                        : (temMais
                            ? 'A mostrar ' + mostrados + ' de ' + total + ', refine a pesquisa.'
                            : total + (total === 1 ? ' resultado encontrado.' : ' resultados encontrados.'));
                }
                if (paginacao) paginacao.hidden = true;
                indicar(mostrados === 0 ? 'Sem resultados.' : '');
                erroContinuo = false;
            } catch (erro) {
                if (erro.name === 'AbortError' || idPedido !== pedidoAtual) return;
                const mensagem = erro instanceof TypeError
                    ? 'Falha de rede ao pesquisar. Tente novamente.'
                    : (erro.message || 'Não foi possível concluir a pesquisa.');
                mostrarErro(mensagem);
            }
        }

        function processarTermo(usarDebounce) {
            const termo = campo.value.trim();
            if (controlador) controlador.abort();
            if (temporizador) window.clearTimeout(temporizador);
            if (termo === '') {
                actualizarUrl(formulario, '');
                reporListaInicial();
                return false;
            }
            if (termo.length < 2 && !/^\d+$/.test(termo)) {
                actualizarUrl(formulario, '');
                reporListaInicial();
                indicar('Escreva pelo menos dois caracteres.');
                return false;
            }
            if (usarDebounce) {
                temporizador = window.setTimeout(function () { pesquisar(termo); }, 250);
            } else {
                pesquisar(termo);
            }
            return true;
        }

        campo.addEventListener('input', function () { processarTermo(true); });
        formulario.addEventListener('submit', function (evento) {
            evento.preventDefault();
            processarTermo(false);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form[data-pesquisa]').forEach(iniciar);
    });
})();
