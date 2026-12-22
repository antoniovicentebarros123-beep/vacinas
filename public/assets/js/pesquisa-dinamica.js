(function () {
    'use strict';

    function moduloDe(formulario) {
        return formulario.dataset.pesquisa;
    }

    function obterApi(formulario) {
        return formulario.dataset.pesquisaApi;
    }

    function nomeFormulario(formulario) {
        return formulario.dataset.pesquisa || formulario.id || formulario.name || '(sem identificação)';
    }

    function seletorOpcional(atributo, raiz) {
        if (typeof atributo !== 'string' || atributo.trim() === '') return null;
        try {
            return (raiz || document).querySelector(atributo);
        } catch (erro) {
            return null;
        }
    }

    function seletorObrigatorio(formulario, atributo, rotulo) {
        const elemento = seletorOpcional(atributo);
        if (!elemento) {
            console.error(
                '[pesquisa-dinamica] Formulário "' + nomeFormulario(formulario)
                + '" sem ' + rotulo + ' válido.'
            );
        }
        return elemento;
    }

    function nomeCampoPesquisa(formulario) {
        return formulario.dataset.pesquisaCampo || 'q';
    }

    function filtrosFormulario(formulario) {
        const filtros = new URLSearchParams();
        const nomeCampo = nomeCampoPesquisa(formulario);
        new FormData(formulario).forEach(function (valor, nome) {
            if (!nome || nome === nomeCampo || nome === 'q' || nome === 'q_dia'
                || nome === 'csrf_token' || String(valor) === '') {
                return;
            }
            filtros.append(nome, String(valor));
        });
        return filtros;
    }

    function actualizarUrl(formulario, termo) {
        if (formulario.target.toLowerCase() === '_blank') return;

        const url = new URL(window.location.href);
        const parametros = new URLSearchParams();
        const campo = nomeCampoPesquisa(formulario);
        const apenasFiltros = formulario.dataset.pesquisaModo === 'filtros';
        ['q', 'q_dia'].forEach(function (nome) {
            const valor = apenasFiltros ? '' : (nome === campo ? termo : url.searchParams.get(nome));
            if (valor) parametros.set(nome, valor);
        });
        if (!formulario.dataset.pesquisaLimpaPagina) {
            const pagina = url.searchParams.get('pagina');
            if (pagina) parametros.set('pagina', pagina);
        }
        filtrosFormulario(formulario).forEach(function (valor, nome) {
            parametros.append(nome, valor);
        });
        url.search = parametros.toString();
        window.history.replaceState(null, '', url.pathname + url.search + url.hash);

        const exportar = seletorOpcional(formulario.dataset.pesquisaExportar);
        if (exportar && exportar.dataset.pesquisaUrlBase) {
            const urlExportar = new URL(exportar.dataset.pesquisaUrlBase, window.location.href);
            urlExportar.search = parametros.toString();
            exportar.href = urlExportar.toString();
        }
    }

    function iniciar(formulario) {
        const apenasFiltros = formulario.dataset.pesquisaModo === 'filtros';
        if (typeof obterApi(formulario) !== 'string' || obterApi(formulario).trim() === '') {
            console.error(
                '[pesquisa-dinamica] Formulário "' + nomeFormulario(formulario)
                + '" sem data-pesquisa-api.'
            );
            return;
        }
        const campo = apenasFiltros
            ? null
            : seletorOpcional('input[name="' + nomeCampoPesquisa(formulario) + '"]', formulario);
        if (!apenasFiltros && !campo) {
            console.error(
                '[pesquisa-dinamica] Formulário "' + nomeFormulario(formulario)
                + '" sem campo de pesquisa válido.'
            );
            return;
        }
        const alvo = seletorObrigatorio(formulario, formulario.dataset.pesquisaAlvo, 'data-pesquisa-alvo');
        if (!alvo) return;
        const contador = seletorOpcional(formulario.dataset.pesquisaContador);
        const estado = seletorOpcional(formulario.dataset.pesquisaEstado);
        const paginacao = seletorOpcional(formulario.dataset.pesquisaPaginacao);
        const envoltorio = seletorOpcional(formulario.dataset.pesquisaEnvoltorio);
        const totalElemento = seletorOpcional(formulario.dataset.pesquisaTotal);
        const doses = seletorOpcional(formulario.dataset.pesquisaDoses);
        const alertas = seletorOpcional(formulario.dataset.pesquisaAlertas);

        const htmlInicial = alvo.innerHTML;
        const alvoOcultoInicial = alvo.hidden;
        const contadorInicial = contador ? contador.textContent : '';
        const paginacaoInicial = paginacao ? paginacao.hidden : false;
        const envoltorioInicial = envoltorio ? envoltorio.hidden : false;
        const totalInicial = totalElemento ? totalElemento.textContent : '';
        const dosesInicial = doses ? doses.textContent : '';
        const alertasInicial = alertas ? alertas.textContent : '';
        let controlador = null;
        let temporizador = null;
        let pedidoAtual = 0;
        let erroContinuo = false;
        let sessaoInterrompida = false;

        function interromperPorSessao() {
            sessaoInterrompida = true;
            pedidoAtual++;
            if (temporizador) {
                window.clearTimeout(temporizador);
                temporizador = null;
            }
            if (controlador) controlador.abort();
        }

        window.addEventListener('sessao:expirada', interromperPorSessao);

        function indicar(texto) {
            if (estado) estado.textContent = texto;
        }

        function contarLinhas() {
            return Array.from(alvo.children).filter(function (linha) {
                return !linha.classList.contains('vazio');
            }).length;
        }

        function reporListaInicial() {
            alvo.innerHTML = htmlInicial;
            alvo.hidden = alvoOcultoInicial;
            if (contador) contador.textContent = contadorInicial;
            if (paginacao) paginacao.hidden = paginacaoInicial;
            if (envoltorio) envoltorio.hidden = envoltorioInicial;
            if (totalElemento) totalElemento.textContent = totalInicial;
            if (doses) doses.textContent = dosesInicial;
            if (alertas) alertas.textContent = alertasInicial;
            erroContinuo = false;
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
            if (sessaoInterrompida) return;
            if (controlador) controlador.abort();
            controlador = new AbortController();
            const idPedido = ++pedidoAtual;
            const url = new URL(obterApi(formulario), window.location.href);
            url.search = '';
            if (apenasFiltros) {
                filtrosFormulario(formulario).forEach(function (valor, nome) {
                    url.searchParams.append(nome, valor);
                });
            } else {
                url.searchParams.set('modulo', moduloDe(formulario));
                url.searchParams.set('q', termo);
                filtrosFormulario(formulario).forEach(function (valor, nome) {
                    url.searchParams.append(nome, valor);
                });
            }
            indicar('A pesquisar…');
            actualizarUrl(formulario, termo);

            try {
                const resposta = await fetch(url.toString(), {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'text/html, application/json' },
                    signal: controlador.signal
                });
                if (resposta.status === 401) {
                    if (window.Alerta && typeof window.Alerta.sessaoExpirada === 'function') {
                        window.Alerta.sessaoExpirada();
                    }
                    return;
                }
                if (!resposta.ok) {
                    const corpo = await resposta.json().catch(function () { return null; });
                    const mensagem = corpo && typeof corpo.erro === 'string'
                        ? corpo.erro
                        : (resposta.status === 403
                            ? 'Não tem permissão para pesquisar estes registos.'
                            : 'Não foi possível concluir a pesquisa.');
                    throw new Error(mensagem);
                }

                const html = await resposta.text();
                if (idPedido !== pedidoAtual) return;
                const tipoFragmento = formulario.dataset.pesquisaTipo === 'lista' ? 'ul' : 'table';
                const recipiente = tipoFragmento === 'ul' ? 'ul' : 'tbody';
                const htmlBase = tipoFragmento === 'ul' ? '<ul>' + html + '</ul>' : '<table><tbody>' + html + '</tbody></table>';
                const documento = new DOMParser().parseFromString(htmlBase, 'text/html');
                const linhas = documento.querySelector(recipiente);
                if (!linhas) throw new Error('A resposta da pesquisa é inválida.');
                alvo.replaceChildren.apply(alvo, Array.from(linhas.childNodes));
                alvo.hidden = false;

                const total = Number(resposta.headers.get('X-Resultado-Total') || 0);
                const mostrados = Number(resposta.headers.get('X-Resultado-Mostrado') || contarLinhas());
                const temMais = resposta.headers.get('X-Resultado-Tem-Mais') === '1';
                if (totalElemento) totalElemento.textContent = String(total);
                if (contador) {
                    contador.textContent = mostrados === 0
                        ? 'Nenhum resultado encontrado.'
                        : (temMais
                            ? 'A mostrar ' + mostrados + ' de ' + total + ', refine a pesquisa.'
                            : total + (total === 1 ? ' resultado encontrado.' : ' resultados encontrados.'));
                }
                if (paginacao) paginacao.hidden = true;
                if (envoltorio) envoltorio.hidden = false;
                const totalDoses = resposta.headers.get('X-Resultado-Doses');
                const totalAlertas = resposta.headers.get('X-Resultado-Alertas');
                if (doses && totalDoses !== null) doses.textContent = totalDoses;
                if (alertas && totalAlertas !== null) alertas.textContent = totalAlertas;
                indicar(mostrados === 0 ? 'Sem resultados.' : '');
                erroContinuo = false;
            } catch (erro) {
                if (sessaoInterrompida || erro.name === 'AbortError' || idPedido !== pedidoAtual) return;
                const mensagem = erro instanceof TypeError
                    ? 'Falha de rede ao pesquisar. Tente novamente.'
                    : (erro.message || 'Não foi possível concluir a pesquisa.');
                mostrarErro(mensagem);
            }
        }

        function processarTermo(usarDebounce) {
            if (sessaoInterrompida) return false;
            const termo = campo ? campo.value.trim() : '';
            if (controlador) controlador.abort();
            pedidoAtual++;
            if (temporizador) window.clearTimeout(temporizador);
            if (apenasFiltros) {
                pesquisar('');
                return true;
            }
            if (termo === '') {
                actualizarUrl(formulario, '');
                if (formulario.dataset.pesquisaPermiteVazio === 'true') {
                    if (usarDebounce) {
                        temporizador = window.setTimeout(function () { pesquisar(''); }, 250);
                    } else {
                        pesquisar('');
                    }
                    return true;
                }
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

        if (campo) {
            campo.addEventListener('input', function () { processarTermo(true); });
        }
        formulario.addEventListener('change', function (evento) {
            if (evento.target !== campo && evento.target.name) {
                processarTermo(false);
            }
        });
        formulario.addEventListener('submit', function (evento) {
            evento.preventDefault();
            processarTermo(false);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form[data-pesquisa]').forEach(iniciar);
    });
})();
