(function () {
    'use strict';

    function selectorOptional(selector, root) {
        if (typeof selector !== 'string' || selector.trim() === '') return null;
        try {
            return (root || document).querySelector(selector);
        } catch (error) {
            return null;
        }
    }

    function iniciar(campo) {
        const configuracao = campo.closest('[data-autopreenchimento]');
        if (!configuracao) return;
        const api = configuracao.dataset.autopreenchimentoApi;
        const tipo = configuracao.dataset.autopreenchimentoTipo;
        const lista = selectorOptional('[role="listbox"]', configuracao);
        const estado = selectorOptional('[aria-live]', configuracao);
        if (!api || !['crianca', 'encarregado'].includes(tipo) || !lista || !estado) return;

        let controlador = null;
        let temporizador = null;
        let sugestoes = [];
        let indiceAtivo = -1;
        let erroContinuo = false;
        let aPreencher = false;
        const form = campo.form;

        function fechar() {
            lista.replaceChildren();
            lista.hidden = true;
            campo.setAttribute('aria-expanded', 'false');
            campo.removeAttribute('aria-activedescendant');
            sugestoes = [];
            indiceAtivo = -1;
        }

        function toast(tipoErro, mensagem) {
            estado.textContent = mensagem;
            if (erroContinuo) return;
            erroContinuo = true;
            if (window.Alerta && typeof window.Alerta.toast === 'function') {
                window.Alerta.toast(tipoErro, mensagem).catch(function () {});
            }
        }

        async function obterJson(url, signal) {
            const resposta = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: signal
            });
            let corpo = null;
            try {
                corpo = await resposta.json();
            } catch (erro) {
                corpo = null;
            }
            if (!resposta.ok) {
                const mensagem = corpo && typeof corpo.erro === 'string'
                    ? corpo.erro
                    : (resposta.status === 403
                        ? 'Não tem permissão para usar o preenchimento de demonstração.'
                        : (resposta.status === 401
                            ? 'A sessão expirou. Inicie sessão novamente.'
                            : 'Não foi possível consultar os perfis de demonstração.'));
                throw new Error(mensagem);
            }
            if (!corpo || corpo.ok !== true) throw new Error('A resposta do catálogo de demonstração é inválida.');
            return corpo;
        }

        function activar(indice) {
            if (!sugestoes.length) return;
            indiceAtivo = (indice + sugestoes.length) % sugestoes.length;
            Array.from(lista.children).forEach(function (opcao, posicao) {
                opcao.setAttribute('aria-selected', posicao === indiceAtivo ? 'true' : 'false');
            });
            const ativa = lista.children[indiceAtivo];
            campo.setAttribute('aria-activedescendant', ativa.id);
            if (typeof ativa.scrollIntoView === 'function') ativa.scrollIntoView({ block: 'nearest' });
        }

        function preencher(id) {
            if (controlador) controlador.abort();
            const pedido = new AbortController();
            controlador = pedido;
            const url = new URL(api, window.location.href);
            url.search = '';
            url.searchParams.set('tipo', tipo);
            url.searchParams.set('id', String(id));
            obterJson(url.toString(), pedido.signal).then(function (resposta) {
                if (controlador !== pedido) return;
                aplicarPerfil(resposta.perfil);
                fechar();
                estado.textContent = 'Perfil de demonstração seleccionado. Reveja os campos antes de guardar.';
                erroContinuo = false;
            }).catch(function (erro) {
                if (erro.name === 'AbortError') return;
                toast('erro', erro instanceof TypeError
                    ? 'Falha de rede ao carregar o perfil de demonstração. Tente novamente.'
                    : (erro.message || 'Não foi possível carregar o perfil de demonstração.'));
            });
        }

        function definir(campoId, valor) {
            const elemento = document.getElementById(campoId);
            if (!elemento) return;
            elemento.value = valor == null ? '' : String(valor);
            elemento.dispatchEvent(new Event('input', { bubbles: true }));
            elemento.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function aplicarPerfil(perfil) {
            if (!perfil || perfil.tipo !== tipo) throw new Error('O perfil devolvido não corresponde ao formulário.');
            aPreencher = true;
            try {
                definir('nome', perfil.nome);
                if (tipo === 'crianca') {
                    definir('data_nascimento', perfil.data_nascimento);
                    definir('sexo', perfil.sexo);
                    const select = document.getElementById('encarregado_id');
                    let encontrado = false;
                    if (select && perfil.encarregado_nome) {
                        Array.from(select.options).some(function (opcao) {
                            const nomeOpcao = opcao.textContent.split(' — ')[0].trim();
                            if (nomeOpcao === perfil.encarregado_nome) {
                                select.value = opcao.value;
                                encontrado = true;
                                return true;
                            }
                            return false;
                        });
                    }
                    if (select && !encontrado) select.value = '';
                    if (!encontrado && perfil.encarregado_nome) {
                        const link = document.getElementById('autopreenchimento-encarregado-em-falta');
                        if (link) {
                            link.textContent = 'Registar primeiro o encarregado «' + perfil.encarregado_nome + '».';
                            link.hidden = false;
                        }
                        if (window.Alerta && typeof window.Alerta.toast === 'function') {
                            window.Alerta.toast('aviso', 'Encarregado «' + perfil.encarregado_nome + '» ainda não existe: registe-o primeiro.').catch(function () {});
                        }
                    } else {
                        const link = document.getElementById('autopreenchimento-encarregado-em-falta');
                        if (link) link.hidden = true;
                    }
                    if (select) select.dispatchEvent(new Event('change', { bubbles: true }));
                } else {
                    definir('parentesco', perfil.parentesco);
                    definir('telefone', perfil.telefone);
                    definir('telefone_alt', perfil.telefone_alt);
                    definir('morada', perfil.morada);
                    const bairro = document.getElementById('bairro_id');
                    let encontrado = false;
                    if (bairro && perfil.bairro_nome) {
                        Array.from(bairro.options).some(function (opcao) {
                            if (opcao.textContent.trim() === perfil.bairro_nome) {
                                bairro.value = opcao.value;
                                encontrado = true;
                                return true;
                            }
                            return false;
                        });
                    }
                    if (bairro) bairro.value = encontrado ? bairro.value : '';
                    definir('novo_bairro', encontrado ? '' : (perfil.bairro_nome || ''));
                    if (bairro) bairro.dispatchEvent(new Event('change', { bubbles: true }));
                }
            } finally {
                aPreencher = false;
            }
        }

        async function pesquisar(termo) {
            if (controlador) controlador.abort();
            const pedido = new AbortController();
            controlador = pedido;
            const url = new URL(api, window.location.href);
            url.search = '';
            url.searchParams.set('tipo', tipo);
            url.searchParams.set('q', termo);
            estado.textContent = 'A pesquisar perfis de demonstração…';
            try {
                const resposta = await obterJson(url.toString(), pedido.signal);
                if (controlador !== pedido) return;
                sugestoes = Array.isArray(resposta.sugestoes) ? resposta.sugestoes : [];
                lista.replaceChildren();
                sugestoes.forEach(function (sugestao, indice) {
                    const opcao = document.createElement('li');
                    opcao.id = lista.id + '-opcao-' + indice;
                    opcao.setAttribute('role', 'option');
                    opcao.setAttribute('aria-selected', 'false');
                    opcao.textContent = String(sugestao.rotulo || '');
                    opcao.addEventListener('mousedown', function (evento) { evento.preventDefault(); });
                    opcao.addEventListener('click', function () { preencher(sugestao.id); });
                    lista.appendChild(opcao);
                });
                lista.hidden = sugestoes.length === 0;
                campo.setAttribute('aria-expanded', String(sugestoes.length > 0));
                estado.textContent = sugestoes.length
                    ? sugestoes.length + (sugestoes.length === 1 ? ' sugestão disponível.' : ' sugestões disponíveis.')
                    : 'Não foram encontrados perfis de demonstração.';
                erroContinuo = false;
            } catch (erro) {
                if (erro.name === 'AbortError' || controlador !== pedido) return;
                fechar();
                toast('erro', erro instanceof TypeError
                    ? 'Falha de rede ao pesquisar perfis de demonstração. Tente novamente.'
                    : (erro.message || 'Não foi possível pesquisar perfis de demonstração.'));
            }
        }

        campo.addEventListener('input', function () {
            if (aPreencher) return;
            erroContinuo = false;
            if (controlador) controlador.abort();
            if (temporizador) window.clearTimeout(temporizador);
            const termo = campo.value.trim();
            if (termo.length < 2) {
                fechar();
                estado.textContent = '';
                return;
            }
            temporizador = window.setTimeout(function () { pesquisar(termo); }, 250);
        });
        campo.addEventListener('keydown', function (evento) {
            if (lista.hidden) return;
            if (evento.key === 'ArrowDown') {
                evento.preventDefault();
                activar(indiceAtivo + 1);
            } else if (evento.key === 'ArrowUp') {
                evento.preventDefault();
                activar(indiceAtivo < 0 ? sugestoes.length - 1 : indiceAtivo - 1);
            } else if (evento.key === 'Enter' && indiceAtivo >= 0) {
                evento.preventDefault();
                preencher(sugestoes[indiceAtivo].id);
            } else if (evento.key === 'Escape') {
                fechar();
            }
        });
        campo.addEventListener('blur', function () {
            window.setTimeout(function () {
                if (!configuracao.contains(document.activeElement)) fechar();
            }, 120);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-autopreenchimento] input[role="combobox"]').forEach(iniciar);
    });
})();
