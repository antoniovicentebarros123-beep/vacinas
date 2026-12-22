'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const alertas = fs.readFileSync(path.join(root, 'public', 'assets', 'js', 'alertas.js'), 'utf8');
const whatsapp = fs.readFileSync(path.join(root, 'public', 'assets', 'js', 'whatsapp-faltosos.js'), 'utf8');
let verificacoes = 0;

function verificar(condicao, mensagem) {
    verificacoes++;
    assert.ok(condicao, mensagem);
}

function criarAmbiente(caminho, pesquisa, camposAlterados) {
    const listenersJanela = {};
    const listenersDocumento = {};
    const dialogos = [];
    const toasts = [];
    const destinos = [];
    const eventos = [];
    const formularios = camposAlterados ? [{
        elements: [{
            name: 'nome',
            type: 'text',
            tagName: 'INPUT',
            value: 'alterado',
            defaultValue: 'original',
            disabled: false
        }]
    }] : [];
    let resolverDialogo = null;
    const corpo = { dataset: {} };
    const document = {
        body: corpo,
        forms: formularios,
        addEventListener: function (nome, callback) { listenersDocumento[nome] = callback; },
        querySelectorAll: function () { return []; }
    };
    const location = {
        href: 'http://localhost' + caminho + pesquisa,
        pathname: caminho,
        search: pesquisa,
        assign: function (destino) { destinos.push(String(destino)); }
    };
    const window = {
        location: location,
        Event: class {
            constructor(type) { this.type = type; }
        },
        addEventListener: function (nome, callback) { listenersJanela[nome] = callback; },
        dispatchEvent: function (evento) {
            eventos.push(evento.type);
            if (listenersJanela[evento.type]) listenersJanela[evento.type](evento);
            return true;
        },
        open: function () {
            const janela = {
                closed: false,
                opener: null,
                location: { replace: function () {} },
                close: function () { this.closed = true; }
            };
            janelasAbertas.push(janela);
            return janela;
        }
    };
    const janelasAbertas = [];
    window.Swal = {
        close: function () {},
        fire: function (opcoes) {
            if (opcoes.toast) {
                toasts.push(opcoes);
                return Promise.resolve({});
            }
            dialogos.push(opcoes);
            return new Promise(function (resolver) { resolverDialogo = resolver; });
        }
    };
    const contexto = {
        document: document,
        window: window,
        URL: URL,
        URLSearchParams: URLSearchParams,
        Promise: Promise,
        AbortController: AbortController,
        FormData: class { constructor() {} }
    };
    vm.runInNewContext(alertas, contexto, { filename: 'alertas.js' });

    return {
        document: document,
        window: window,
        listenersDocumento: listenersDocumento,
        dialogos: dialogos,
        toasts: toasts,
        destinos: destinos,
        eventos: eventos,
        janelasAbertas: janelasAbertas,
        confirmar: function () {
            if (resolverDialogo) resolverDialogo({ isConfirmed: true });
        },
        carregarWhatsApp: function (fetchFn) {
            contexto.fetch = fetchFn;
            vm.runInNewContext(whatsapp, contexto, { filename: 'whatsapp-faltosos.js' });
        }
    };
}

function criarFormulario() {
    const botao = { disabled: false };
    const linha = { querySelector: function () { return null; } };
    return {
        action: '/api/whatsapp_faltoso.php',
        dataset: {},
        botao: botao,
        closest: function (seletor) {
            if (seletor === '.whatsapp-preparar-form') return this;
            if (seletor === 'tr') return linha;
            return null;
        },
        querySelector: function () { return botao; }
    };
}

function respostaHttp(status) {
    return {
        status: status,
        ok: status >= 200 && status < 300,
        json: async function () {
            return { ok: false, erro: 'Erro HTTP ' + status };
        }
    };
}

async function aguardarPromises() {
    await new Promise(function (resolver) { setImmediate(resolver); });
    await new Promise(function (resolver) { setImmediate(resolver); });
    await new Promise(function (resolver) { setImmediate(resolver); });
}

async function testarWhatsapp(status) {
    const ambiente = criarAmbiente('/vacinacao-infantil-fase1a/vacinas/public/faltosos.php', '?q=Demo', false);
    ambiente.carregarWhatsApp(async function () { return respostaHttp(status); });
    const formulario = criarFormulario();
    ambiente.listenersDocumento.submit({
        target: formulario,
        preventDefault: function () {}
    });
    await aguardarPromises();
    if (status === 401) {
        verificar(ambiente.dialogos.length === 1 && ambiente.toasts.length === 0, 'HTTP 401 abre o diálogo central, sem toast próprio');
        verificar(ambiente.destinos.length === 0, 'HTTP 401 aguarda confirmação antes de redireccionar');
        verificar(ambiente.dialogos[0].allowOutsideClick === false && ambiente.dialogos[0].allowEscapeKey === false
            && ambiente.dialogos[0].confirmButtonText === 'Iniciar sessão' && ambiente.dialogos[0].showCancelButton === false,
        'diálogo não fecha fora/Esc e só tem o botão de iniciar sessão');
        ambiente.confirmar();
        await aguardarPromises();
        const url = new URL(ambiente.destinos[0]);
        verificar(url.pathname.endsWith('/public/login.php'), 'pedido principal vai para o login principal');
        verificar(url.searchParams.get('retorno') === '/vacinacao-infantil-fase1a/vacinas/public/faltosos.php?q=Demo',
            'redireccionamento preserva caminho e query');
    } else {
        verificar(ambiente.dialogos.length === 0 && ambiente.destinos.length === 0,
            'HTTP ' + status + ' não mostra diálogo de sessão nem redirecciona');
        verificar(ambiente.toasts.length === 1, 'HTTP ' + status + ' mantém o toast de erro existente');
    }
}

(async function main() {
    const ambienteSujo = criarAmbiente(
        '/vacinacao-infantil-fase1a/vacinas/public/crianca_form.php',
        '?id=9',
        true
    );
    const promessaPrimeira = ambienteSujo.window.Alerta.sessaoExpirada();
    const promessaSegunda = ambienteSujo.window.Alerta.sessaoExpirada();
    verificar(ambienteSujo.dialogos.length === 1 && ambienteSujo.eventos.length === 1,
        'chamadas repetidas mostram um único diálogo e emitem um evento');
    verificar(ambienteSujo.dialogos[0].text.includes('campos alterados ainda não guardados'),
        'diálogo avisa sobre campos alterados');
    ambienteSujo.confirmar();
    await Promise.all([promessaPrimeira, promessaSegunda]);
    verificar(ambienteSujo.destinos.length === 1, 'vários 401 em simultâneo redireccionam uma única vez');

    const ambienteGestao = criarAmbiente(
        '/vacinacao-infantil-fase1a/vacinas/public/gestao/autopreenchimento.php',
        '?tipo=crianca',
        false
    );
    const promessaGestao = ambienteGestao.window.Alerta.sessaoExpirada();
    verificar(ambienteGestao.dialogos[0].text.includes('Inicie sessão para continuar'),
        'sem campos alterados mostra o aviso simples');
    ambienteGestao.confirmar();
    await promessaGestao;
    verificar(new URL(ambienteGestao.destinos[0]).pathname.endsWith('/public/gestao/index.php'),
        'área de gestão redirecciona para o seu próprio login');

    await testarWhatsapp(401);
    for (const status of [403, 404, 429]) await testarWhatsapp(status);

    const ambienteConcorrente = criarAmbiente(
        '/vacinacao-infantil-fase1a/vacinas/public/faltosos.php',
        '',
        false
    );
    const resolversPedidos = [];
    ambienteConcorrente.carregarWhatsApp(function () {
        return new Promise(function (resolver) { resolversPedidos.push(resolver); });
    });
    [criarFormulario(), criarFormulario()].forEach(function (formulario) {
        ambienteConcorrente.listenersDocumento.submit({
            target: formulario,
            preventDefault: function () {}
        });
    });
    verificar(resolversPedidos.length === 2, 'dois pedidos AJAX podem falhar simultaneamente');
    resolversPedidos.forEach(function (resolver) { resolver(respostaHttp(401)); });
    await aguardarPromises();
    verificar(ambienteConcorrente.dialogos.length === 1,
        '401 concorrentes mostram um único diálogo por página');
    ambienteConcorrente.confirmar();
    await aguardarPromises();
    verificar(ambienteConcorrente.destinos.length === 1, '401 concorrentes provocam um único redireccionamento');

    for (const ficheiro of [
        'pesquisa-dinamica.js',
        'autopreenchimento.js',
        'whatsapp-faltosos.js',
        'fila.js'
    ]) {
        const fonte = fs.readFileSync(path.join(root, 'public', 'assets', 'js', ficheiro), 'utf8');
        verificar(fonte.includes('Alerta.sessaoExpirada'), ficheiro + ': usa o tratamento global de sessão');
    }
    const fila = fs.readFileSync(path.join(root, 'public', 'assets', 'js', 'fila.js'), 'utf8');
    verificar(fila.includes('clearInterval') && fila.includes('controlador.abort()'),
        'fila pára o temporizador e cancela o pedido pendente');
    const relatorio = fs.readFileSync(path.join(root, 'public', 'assets', 'js', 'relatorio-geral.js'), 'utf8');
    verificar(!/\bfetch\s*\(/.test(relatorio),
        'relatorio-geral.js não tem pedidos AJAX próprios; usa pesquisa-dinamica quando aplicável');

    process.stdout.write('Sessão expirada cliente: ' + verificacoes + ' verificações, 0 falhas.\n');
})().catch(function (erro) {
    process.stderr.write('ERRO: ' + erro.stack + '\n');
    process.exitCode = 1;
});
