'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const raiz = path.resolve(__dirname, '..');
const ficheiroComponente = path.join(raiz, 'public', 'assets', 'js', 'pesquisa-dinamica.js');
const componente = fs.readFileSync(ficheiroComponente, 'utf8');
const formulariosEsperados = [
    { ficheiro: 'public/criancas.php', modulo: 'criancas' },
    { ficheiro: 'public/encarregados.php', modulo: 'encarregados' },
    { ficheiro: 'public/stock.php', modulo: 'stock' },
    { ficheiro: 'public/atendimento.php', modulo: 'atendimento_criancas' },
    { ficheiro: 'public/atendimento.php', modulo: 'atendimentos_dia' },
    { ficheiro: 'public/vacinacao.php', modulo: 'vacinacao_externa' },
    { ficheiro: 'public/gestao/funcionarios.php', modulo: 'utilizadores' },
    { ficheiro: 'public/faltosos.php', modulo: 'faltosos' },
    { ficheiro: 'public/relatorios.php', modulo: 'relatorio' }
];
const atributosSelector = [
    'pesquisaAlvo',
    'pesquisaContador',
    'pesquisaEstado',
    'pesquisaPaginacao',
    'pesquisaEnvoltorio',
    'pesquisaTotal',
    'pesquisaDoses',
    'pesquisaAlertas',
    'pesquisaExportar'
];
let total = 0;
let falhas = 0;

function verificar(condicao, descricao) {
    total++;
    try {
        assert.ok(condicao, descricao);
    } catch (erro) {
        falhas++;
        process.stderr.write('FALHA: ' + descricao + '\n');
    }
}

function camelCaseAtributo(nome) {
    return nome.slice(5).replace(/-([a-z])/g, function (_, letra) {
        return letra.toUpperCase();
    });
}

function extrairFormularios(ficheiro) {
    const origem = fs.readFileSync(path.join(raiz, ficheiro), 'utf8');
    const abertura = /<form\b(?:(?:<\?php[\s\S]*?\?>)|[^>])*>/gi;
    const formularios = [];
    let correspondencia;

    while ((correspondencia = abertura.exec(origem)) !== null) {
        const fim = origem.indexOf('</form>', abertura.lastIndex);
        if (fim < 0) break;
        const conteudo = origem.slice(abertura.lastIndex, fim);
        const dataset = {};
        const atributos = correspondencia[0].matchAll(/\b(data-[a-z0-9-]+)\s*=\s*"([^"]*)"/gi);
        for (const atributo of atributos) {
            dataset[camelCaseAtributo(atributo[1])] = atributo[2];
        }

        const controlos = [];
        const tagsControlos = conteudo.matchAll(/<(?:input|select|textarea)\b(?:(?:<\?php[\s\S]*?\?>)|[^>])*>/gi);
        for (const tag of tagsControlos) {
            const nome = tag[0].match(/\bname\s*=\s*"([^"]*)"/i);
            if (!nome) continue;
            controlos.push({
                name: nome[1],
                value: nome[1] === 'tipo' ? 'sem_vacina' : (nome[1] === 'estado' ? 'todos' : '1')
            });
        }

        formularios.push({ dataset: dataset, controlos: controlos });
        abertura.lastIndex = fim + '</form>'.length;
    }
    return formularios;
}

function criarElemento(seletor) {
    return {
        dataset: {},
        hidden: false,
        innerHTML: '<tr><td>Inicial</td></tr>',
        textContent: '',
        classList: { contains: function () { return false; } },
        children: [],
        childNodes: [],
        replaceChildren: function () {
            this.childNodes = Array.from(arguments);
            this.children = this.childNodes;
        },
        seletor: seletor
    };
}

function criarAmbiente(formulario, ficheiro) {
    const erros = [];
    const pedidos = [];
    const listenersDocumento = {};
    const elementos = new Map();
    const dados = Object.assign({}, formulario.dataset);
    dados.pesquisaApi = dados.pesquisa === 'relatorio'
        ? 'http://localhost/public/api/relatorio.php'
        : 'http://localhost/public/api/pesquisa.php';
    const inputNome = dados.pesquisaCampo || 'q';
    const temInput = formulario.controlos.some(function (controlo) {
        return controlo.name === inputNome;
    });
    const input = temInput
        ? {
            name: inputNome,
            value: '',
            listeners: {},
            addEventListener: function (tipo, callback) { this.listeners[tipo] = callback; }
        }
        : null;
    const campos = formulario.controlos.map(function (controlo) {
        return { name: controlo.name, value: controlo.value };
    });
    if (input) {
        campos.forEach(function (campo) {
            if (campo.name === input.name) campo.value = input.value;
        });
    }

    const form = {
        dataset: dados,
        id: '',
        name: '',
        target: '',
        controlos: campos,
        querySelector: function (seletor) {
            if (!input || seletor !== 'input[name="' + input.name + '"]') return null;
            return input;
        },
        addEventListener: function (tipo, callback) {
            this.listeners = this.listeners || {};
            this.listeners[tipo] = callback;
        }
    };

    atributosSelector.forEach(function (atributo) {
        const seletor = dados[atributo];
        if (typeof seletor === 'string' && seletor.trim() !== '') {
            elementos.set(seletor, criarElemento(seletor));
        }
    });
    if (dados.pesquisaExportar && elementos.has(dados.pesquisaExportar)) {
        elementos.get(dados.pesquisaExportar).dataset.pesquisaUrlBase = 'http://localhost/exportar.csv.php';
    }
    const alvo = elementos.get(dados.pesquisaAlvo);
    const requestsTimer = [];
    const listenersJanela = {};
    const document = {
        addEventListener: function (tipo, callback) { listenersDocumento[tipo] = callback; },
        querySelectorAll: function (seletor) {
            return seletor === 'form[data-pesquisa]' ? [form] : [];
        },
        querySelector: function (seletor) {
            if (typeof seletor !== 'string' || seletor.trim() === '' || seletor === '[') {
                throw new SyntaxError('Invalid selector');
            }
            return elementos.get(seletor) || null;
        }
    };
    const janela = {
        location: { href: 'http://localhost/' + ficheiro.replace(/^public\//, '') },
        addEventListener: function (tipo, callback) { listenersJanela[tipo] = callback; },
        history: { replaceState: function () {} },
        setTimeout: function (callback) {
            requestsTimer.push({ callback: callback, cancelado: false });
            return requestsTimer.length;
        },
        clearTimeout: function (id) {
            if (requestsTimer[id - 1]) requestsTimer[id - 1].cancelado = true;
        },
        Alerta: { toast: function () { return Promise.resolve(); } }
    };

    class FormDataTeste {
        constructor(formularioRecebido) {
            this.formulario = formularioRecebido;
        }
        forEach(callback) {
            this.formulario.controlos.forEach(function (controlo) {
                callback(controlo.value, controlo.name);
            });
        }
    }
    class ParserTeste {
        parseFromString() {
            return {
                querySelector: function () {
                    return { childNodes: [{ nodeName: 'TR' }] };
                }
            };
        }
    }

    const contexto = {
        document: document,
        window: janela,
        URL: URL,
        URLSearchParams: URLSearchParams,
        AbortController: AbortController,
        FormData: FormDataTeste,
        DOMParser: ParserTeste,
        setTimeout: setTimeout,
        clearTimeout: clearTimeout,
        console: { error: function (mensagem) { erros.push(String(mensagem)); } },
        fetch: async function (url) {
            pedidos.push(String(url));
            return {
                ok: true,
                headers: {
                    get: function (nome) {
                        const cabecalhos = {
                            'X-Resultado-Total': '1',
                            'X-Resultado-Mostrado': '1',
                            'X-Resultado-Tem-Mais': '0'
                        };
                        return cabecalhos[nome] || null;
                    }
                },
                text: async function () {
                    return dados.pesquisaTipo === 'lista' ? '<li>Resultado</li>' : '<tr><td>Resultado</td></tr>';
                }
            };
        }
    };
    vm.runInNewContext(componente, contexto, { filename: 'pesquisa-dinamica.js' });
    listenersDocumento.DOMContentLoaded();

    return {
        form: form,
        input: input,
        alvo: alvo,
        errors: erros,
        requests: pedidos,
        timers: requestsTimer,
        document: document,
        filename: ficheiro
    };
}

async function verificarFormulario(esperado) {
    const formularios = extrairFormularios(esperado.ficheiro);
    const formulario = formularios.find(function (item) {
        return item.dataset.pesquisa === esperado.modulo;
    });
    verificar(!!formulario, esperado.modulo + ': encontrado no HTML PHP de origem');
    if (!formulario) return;

    const ambiente = criarAmbiente(formulario, esperado.ficheiro);
    verificar(ambiente.errors.length === 0, esperado.modulo + ': inicialização sem erros');

    if (formulario.dataset.pesquisaModo === 'filtros') {
        const controlo = ambiente.form.controlos.find(function (campo) {
            return campo.name !== 'csrf_token' && campo.name !== 'pagina';
        });
        ambiente.form.listeners.change({ target: controlo || { name: 'tipo' } });
    } else {
        verificar(!!ambiente.input, esperado.modulo + ': campo de pesquisa real encontrado');
        if (!ambiente.input) return;
        ['d', 'de', 'demo'].forEach(function (termo) {
            ambiente.input.value = termo;
            ambiente.form.controlos.forEach(function (controlo) {
                if (controlo.name === ambiente.input.name) controlo.value = termo;
            });
            ambiente.input.listeners.input();
        });
        ambiente.timers.forEach(function (temporizador) {
            if (!temporizador.cancelado) temporizador.callback();
        });
    }

    await new Promise(function (resolver) { setImmediate(resolver); });
    await new Promise(function (resolver) { setImmediate(resolver); });
    verificar(ambiente.errors.length === 0, esperado.modulo + ': sem erros durante a pesquisa');
    verificar(ambiente.requests.length === 1, esperado.modulo + ': uma pesquisa efectiva após a interacção');
    if (ambiente.requests.length === 1) {
        const url = new URL(ambiente.requests[0]);
        verificar(
            url.pathname.endsWith(esperado.modulo === 'relatorio' ? '/api/relatorio.php' : '/api/pesquisa.php'),
            esperado.modulo + ': pedido enviado ao endpoint configurado'
        );
    }
}

function verificarAtributosObrigatorios() {
    [
        {
            nome: 'teste-sem-api',
            dataset: { pesquisa: 'teste-sem-api', pesquisaAlvo: '#alvo' },
            mensagem: 'data-pesquisa-api'
        },
        {
            nome: 'teste-sem-alvo',
            dataset: { pesquisa: 'teste-sem-alvo', pesquisaApi: '/api/pesquisa.php' },
            mensagem: 'data-pesquisa-alvo'
        }
    ].forEach(function (caso) {
        const erros = [];
        const formulario = {
            dataset: caso.dataset,
            id: '',
            name: '',
            target: '',
            querySelector: function (seletor) {
                return seletor === 'input[name="q"]' ? { addEventListener: function () {} } : null;
            },
            addEventListener: function () {}
        };
        const document = {
            addEventListener: function (tipo, callback) { this.callback = callback; },
            querySelectorAll: function () { return [formulario]; },
            querySelector: function (seletor) {
                if (!seletor || seletor === '[') throw new SyntaxError('Invalid selector');
                return seletor === '#alvo' ? criarElemento(seletor) : null;
            }
        };
        vm.runInNewContext(componente, {
            document: document,
            window: { location: { href: 'http://localhost/' }, history: { replaceState: function () {} } },
            console: { error: function (mensagem) { erros.push(String(mensagem)); } }
        });
        document.callback();
        verificar(
            erros.length === 1 && erros[0].includes(caso.nome) && erros[0].includes(caso.mensagem),
            caso.nome + ': atributo obrigatório ausente gera erro explícito'
        );
    });
}

async function verificarSeletorOpcionalInvalido() {
    const formulario = extrairFormularios('public/criancas.php').find(function (item) {
        return item.dataset.pesquisa === 'criancas';
    });
    formulario.dataset.pesquisaPaginacao = '[';
    const ambiente = criarAmbiente(formulario, 'public/criancas.php');
    ['d', 'de', 'demo'].forEach(function (termo) {
        ambiente.input.value = termo;
        ambiente.form.controlos.forEach(function (controlo) {
            if (controlo.name === ambiente.input.name) controlo.value = termo;
        });
        ambiente.input.listeners.input();
    });
    ambiente.timers.forEach(function (temporizador) {
        if (!temporizador.cancelado) temporizador.callback();
    });
    await new Promise(function (resolver) { setImmediate(resolver); });
    await new Promise(function (resolver) { setImmediate(resolver); });
    verificar(
        ambiente.errors.length === 0 && ambiente.requests.length === 1,
        'selector opcional inválido é ignorado sem impedir a pesquisa'
    );
}

(async function main() {
    for (const formulario of formulariosEsperados) {
        await verificarFormulario(formulario);
    }
    verificarAtributosObrigatorios();
    await verificarSeletorOpcionalInvalido();
    process.stdout.write('Pesquisa cliente: ' + total + ' verificações, ' + falhas + ' falhas.\n');
    process.exitCode = falhas === 0 ? 0 : 1;
})().catch(function (erro) {
    process.stderr.write('ERRO: ' + erro.stack + '\n');
    process.exitCode = 1;
});
