'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const script = fs.readFileSync(path.join(root, 'public', 'assets', 'js', 'transcricao.js'), 'utf8');
const grelha = fs.readFileSync(path.join(root, 'public', 'transcricao_cartao.php'), 'utf8');
const validacao = fs.readFileSync(path.join(root, 'public', 'transcricao_validar.php'), 'utf8');
const modulos = fs.readFileSync(path.join(root, 'public', 'assets', 'js', 'modulos.js'), 'utf8');
let verificacoes = 0;

function verificar(condicao, descricao) {
    verificacoes++;
    assert.ok(condicao, descricao);
}

const data = {
    value: '2024-01-11',
    disabled: false
};
const listeners = {};
const caixa = {
    checked: false,
    attributes: { 'data-data-desconhecida': '42' },
    getAttribute: function (nome) { return this.attributes[nome] || ''; },
    addEventListener: function (nome, callback) { listeners[nome] = callback; }
};
const document = {
    querySelectorAll: function () { return [caixa]; },
    querySelector: function (selector) {
        return selector === '[data-data-desconhecida-alvo="42"]' ? data : null;
    },
    getElementById: function () { return null; }
};
vm.runInNewContext(script, { document: document }, { filename: 'transcricao.js' });
caixa.checked = true;
listeners.change();
verificar(data.disabled && data.value === '', 'marcar data desconhecida desactiva e limpa o campo de data');
caixa.checked = false;
listeners.change();
verificar(!data.disabled, 'desmarcar data desconhecida reabre o campo de data');

verificar(
    grelha.includes('<form method="post" action=')
        && grelha.includes("'transcricao_cartao.php?crianca='")
        && grelha.includes('name="tomadas[')
        && grelha.includes('Guardar doses seleccionadas</button>'),
    'grelha real submete por POST normal, sem depender de JavaScript'
);
verificar(
    validacao.includes('data-confirm-motivo-obrigatorio')
        && /name="motivo" required/.test(validacao)
        && modulos.includes('motivoObrigatorio: formulario.hasAttribute'),
    'rejeição só abre a confirmação depois de o motivo obrigatório passar a validação'
);
verificar(
    !/\b(?:alert|confirm|prompt)\s*\(/.test(grelha + validacao + script),
    'os ecrãs de transcrição não usam alert, confirm ou prompt nativos'
);

process.stdout.write('Transcrição de cartão cliente: ' + verificacoes + ' verificações, 0 falhas.\n');
