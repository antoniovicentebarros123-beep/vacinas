'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const script = fs.readFileSync(path.join(root, 'public', 'assets', 'js', 'autopreenchimento.js'), 'utf8');
const forms = [
    { file: 'public/crianca_form.php', type: 'crianca' },
    { file: 'public/encarregado_form.php', type: 'encarregado' }
];
let assertions = 0;

function verify(condition, message) {
    assertions++;
    assert.ok(condition, message);
}

function element(id) {
    return {
        id: id,
        value: '',
        textContent: '',
        hidden: false,
        children: [],
        options: [],
        listeners: {},
        attributes: {},
        addEventListener: function (name, callback) { this.listeners[name] = callback; },
        dispatchEvent: function (event) {
            if (this.listeners[event.type]) this.listeners[event.type](event);
            return true;
        },
        setAttribute: function (name, value) { this.attributes[name] = String(value); },
        removeAttribute: function (name) { delete this.attributes[name]; },
        appendChild: function (child) { this.children.push(child); },
        replaceChildren: function () { this.children = Array.from(arguments); }
    };
}

async function exercise(type) {
    const errors = [];
    const requests = [];
    const timers = [];
    const list = element('suggestions');
    const live = element('live');
    const fields = {
        nome: element('nome'),
        data_nascimento: element('data_nascimento'),
        sexo: element('sexo'),
        encarregado_id: element('encarregado_id'),
        parentesco: element('parentesco'),
        telefone: element('telefone'),
        telefone_alt: element('telefone_alt'),
        morada: element('morada'),
        bairro_id: element('bairro_id'),
        novo_bairro: element('novo_bairro')
    };
    fields.encarregado_id.options = [
        { value: '', textContent: 'Seleccione' },
        { value: '73', textContent: 'Amélia Kiala — 900000001' }
    ];
    fields.bairro_id.options = [
        { value: '', textContent: 'Não informado' },
        { value: '8', textContent: 'Bairro Horizonte' }
    ];
    const config = {
        dataset: {
            autopreenchimentoApi: '/public/api/autopreenchimento.php',
            autopreenchimentoTipo: type
        },
        querySelector: function (selector) {
            if (selector === '[role="listbox"]') return list;
            if (selector === '[aria-live]') return live;
            return null;
        },
        contains: function () { return true; }
    };
    const field = fields.nome;
    field.form = {};
    field.closest = function () { return config; };
    field.setAttribute = element('').setAttribute;
    field.removeAttribute = element('').removeAttribute;
    field.listeners = {};
    const document = {
        activeElement: field,
        listeners: {},
        addEventListener: function (name, callback) { this.listeners[name] = callback; },
        querySelectorAll: function () { return [field]; },
        getElementById: function (id) { return fields[id] || null; },
        createElement: function (tag) {
            const node = element(tag);
            node.scrollIntoView = function () {};
            return node;
        }
    };
    class FakeEvent {
        constructor(typeName) { this.type = typeName; }
    }
    const window = {
        location: { href: 'http://localhost/form.php' },
        setTimeout: function (callback, delay) {
            timers.push({ callback: callback, delay: delay });
            return timers.length;
        },
        clearTimeout: function () {},
        Alerta: { toast: function () { return Promise.resolve(); } }
    };
    const context = {
        document: document,
        window: window,
        URL: URL,
        AbortController: AbortController,
        Event: FakeEvent,
        fetch: async function (url) {
            requests.push(String(url));
            const parsed = new URL(url, 'http://localhost');
            if (parsed.searchParams.has('q')) {
                return {
                    ok: true,
                    json: async function () {
                        return { ok: true, sugestoes: [{ id: 21, rotulo: type === 'crianca' ? 'Lina Demo' : 'Amélia Kiala — Mãe' }] };
                    }
                };
            }
            return {
                ok: true,
                json: async function () {
                    return {
                        ok: true,
                        perfil: type === 'crianca'
                            ? { id: 21, tipo: type, nome: 'Lina Demo', data_nascimento: '2022-05-04', sexo: 'F', encarregado_nome: 'Amélia Kiala' }
                            : { id: 21, tipo: type, nome: 'Amélia Kiala', parentesco: 'Mãe', telefone: '900000001', telefone_alt: '900000101', morada: 'Rua fictícia, 1', bairro_nome: 'Bairro Horizonte' }
                    };
                }
            };
        },
        console: { error: function (message) { errors.push(String(message)); } }
    };
    vm.runInNewContext(script, context, { filename: 'autopreenchimento.js' });
    document.listeners.DOMContentLoaded();
    field.value = 'Li';
    field.listeners.input();
    verify(timers[0].delay === 250, type + ': pesquisa com debounce de 250 ms');
    timers[0].callback();
    await new Promise(function (resolve) { setImmediate(resolve); });
    verify(list.children.length === 1 && list.children[0].textContent.length > 0, type + ': opções construídas como texto');
    list.children[0].listeners.click();
    await new Promise(function (resolve) { setImmediate(resolve); });
    await new Promise(function (resolve) { setImmediate(resolve); });
    verify(requests.length === 2, type + ': pesquisa e detalhe consultados no endpoint uma vez cada');
    verify(fields.nome.value === (type === 'crianca' ? 'Lina Demo' : 'Amélia Kiala'), type + ': nome preenchido');
    if (type === 'crianca') {
        verify(fields.data_nascimento.value === '2022-05-04' && fields.sexo.value === 'F', 'criança: data e sexo preenchidos');
        verify(fields.encarregado_id.value === '73', 'criança: encarregado seleccionado por nome exacto');
    } else {
        verify(fields.parentesco.value === 'Mãe' && fields.telefone.value === '900000001', 'encarregado: parentesco e telefone preenchidos');
        verify(fields.telefone_alt.value === '900000101' && fields.morada.value === 'Rua fictícia, 1', 'encarregado: telefone alternativo e morada preenchidos');
        verify(fields.bairro_id.value === '8' && fields.novo_bairro.value === '', 'encarregado: bairro existente seleccionado');
    }
    verify(errors.length === 0, type + ': sem erros de consola');
}

(async function main() {
    for (const form of forms) {
        const html = fs.readFileSync(path.join(root, form.file), 'utf8');
        verify(html.includes('data-autopreenchimento-tipo="' + form.type + '"'), form.type + ': formulário real preparado para autocomplete');
        verify(html.includes('aria-autocomplete="list"') && html.includes('role="listbox"'), form.type + ': autocomplete acessível no HTML');
        await exercise(form.type);
    }
    process.stdout.write('Autopreenchimento cliente: ' + assertions + ' verificações, 0 falhas.\n');
})().catch(function (error) {
    process.stderr.write('ERRO: ' + error.stack + '\n');
    process.exitCode = 1;
});
