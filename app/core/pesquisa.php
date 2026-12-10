<?php
/**
 * Pesquisas dinâmicas autorizadas e limitadas.
 */

require_once __DIR__ . '/modulos.php';
require_once __DIR__ . '/criancas.php';
require_once __DIR__ . '/gestao.php';

function pesquisa_modulos() {
    return [
        'criancas' => [
            'permissao' => 'pesquisa.criancas',
            'renderer' => 'pesquisa_crianca_linha.php',
            'vazio' => 'Nenhuma criança encontrada.',
            'colspan' => 7,
        ],
        'encarregados' => [
            'permissao' => 'pesquisa.encarregados',
            'renderer' => 'pesquisa_encarregado_linha.php',
            'vazio' => 'Nenhum encarregado encontrado.',
            'colspan' => 6,
        ],
        'utilizadores' => [
            'permissao' => 'pesquisa.utilizadores',
            'renderer' => 'pesquisa_funcionario_linha.php',
            'vazio' => 'Nenhum funcionário encontrado.',
            'colspan' => 6,
        ],
    ];
}

function pesquisa_escapar_like($termo) {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $termo);
}

function pesquisa_condicao_texto(array $campos, $termo, array &$parametros) {
    $palavras = preg_split('/\s+/u', trim((string) $termo), -1, PREG_SPLIT_NO_EMPTY);
    if (!$palavras) {
        return '1 = 1';
    }

    $condicoesPalavras = [];
    foreach ($palavras as $palavra) {
        $condicoesCampos = [];
        foreach ($campos as [$coluna, $tipo]) {
            if ($tipo === 'nome') {
                $condicoesCampos[] = "{$coluna} LIKE ? ESCAPE '\\\\'";
                $parametros[] = pesquisa_escapar_like($palavra) . '%';
                $condicoesCampos[] = "{$coluna} LIKE ? ESCAPE '\\\\'";
                $parametros[] = '% ' . pesquisa_escapar_like($palavra) . '%';
            } elseif ($tipo === 'prefixo') {
                $condicoesCampos[] = "{$coluna} LIKE ? ESCAPE '\\\\'";
                $parametros[] = pesquisa_escapar_like($palavra) . '%';
            } elseif ($tipo === 'telefone') {
                $digitos = normalizar_telefone($palavra);
                if ($digitos !== '') {
                    $condicoesCampos[] = "{$coluna} LIKE ? ESCAPE '\\\\'";
                    $parametros[] = '%' . pesquisa_escapar_like($digitos) . '%';
                }
            } else {
                $condicoesCampos[] = "{$coluna} LIKE ? ESCAPE '\\\\'";
                $parametros[] = '%' . pesquisa_escapar_like($palavra) . '%';
            }
        }
        if (!$condicoesCampos) {
            return '0 = 1';
        }
        $condicoesPalavras[] = '(' . implode(' OR ', $condicoesCampos) . ')';
    }

    return '(' . implode(' AND ', $condicoesPalavras) . ')';
}

function pesquisa_resultado_criancas(PDO $pdo, $termo, $limite) {
    $parametros = [];
    $condicao = pesquisa_condicao_texto([
        ['c.nome', 'nome'],
        ['c.numero_processo', 'prefixo'],
        ['c.numero_cartao', 'contido'],
        ['e.nome', 'nome'],
        ['e.telefone', 'telefone'],
        ['e.telefone_alt', 'telefone'],
    ], $termo, $parametros);
    $where = "c.ativo = 1 AND c.eliminado_em IS NULL AND {$condicao}";

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM criancas c
         INNER JOIN encarregados e ON e.id = c.encarregado_id
         WHERE {$where}"
    );
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();

    $parametrosLinhas = $parametros;
    $parametrosLinhas[] = trim((string) $termo);
    $parametrosLinhas[] = pesquisa_escapar_like(trim((string) $termo)) . '%';
    $parametrosLinhas[] = trim((string) $termo);
    $parametrosLinhas[] = pesquisa_escapar_like(trim((string) $termo)) . '%';
    $parametrosLinhas[] = $limite;
    $stmt = $pdo->prepare(
        "SELECT c.id, c.numero_processo, c.numero_cartao, c.nome, c.data_nascimento,
                c.data_nascimento_aproximada, e.nome AS encarregado_nome, e.telefone
         FROM criancas c
         INNER JOIN encarregados e ON e.id = c.encarregado_id
         WHERE {$where}
         ORDER BY
           CASE
             WHEN c.numero_processo = ? THEN 0
             WHEN c.numero_processo LIKE ? ESCAPE '\\\\' THEN 1
             WHEN c.nome = ? THEN 2
             WHEN c.nome LIKE ? ESCAPE '\\\\' THEN 3
             ELSE 4
           END,
           c.nome, c.data_nascimento, c.id
         LIMIT ?"
    );
    $stmt->execute($parametrosLinhas);

    return ['itens' => $stmt->fetchAll(), 'total' => $total];
}

function pesquisa_resultado_encarregados(PDO $pdo, $termo, $limite) {
    $parametros = [];
    $condicao = pesquisa_condicao_texto([
        ['e.nome', 'nome'],
        ['e.telefone', 'telefone'],
        ['e.telefone_alt', 'telefone'],
    ], $termo, $parametros);
    $where = "e.ativo = 1 AND e.eliminado_em IS NULL AND {$condicao}";

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM encarregados e
         WHERE {$where}"
    );
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();

    $termoOrdenacao = trim((string) $termo);
    $parametrosLinhas = $parametros;
    array_push(
        $parametrosLinhas,
        $termoOrdenacao,
        pesquisa_escapar_like($termoOrdenacao) . '%',
        '% ' . pesquisa_escapar_like($termoOrdenacao) . '%',
        $limite
    );
    $stmt = $pdo->prepare(
        "SELECT e.id, e.nome, e.parentesco, e.telefone, e.telefone_alt, b.nome AS bairro_nome
         FROM encarregados e
         LEFT JOIN bairros b ON b.id = e.bairro_id
         WHERE {$where}
         ORDER BY CASE
             WHEN e.nome = ? THEN 0
             WHEN e.nome LIKE ? ESCAPE '\\\\' THEN 1
             WHEN e.nome LIKE ? ESCAPE '\\\\' THEN 2
             ELSE 3
         END, e.nome, e.id
         LIMIT ?"
    );
    $stmt->execute($parametrosLinhas);

    return ['itens' => $stmt->fetchAll(), 'total' => $total];
}

function pesquisa_resultado_utilizadores(PDO $pdo, $termo, $limite) {
    $parametros = [];
    $condicao = pesquisa_condicao_texto([
        ['u.nome', 'nome'],
        ['u.utilizador', 'prefixo'],
        ['u.perfil', 'prefixo'],
    ], $termo, $parametros);
    $where = $condicao;

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM utilizadores u WHERE {$where}");
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();

    $termoOrdenacao = trim((string) $termo);
    $like = pesquisa_escapar_like($termoOrdenacao) . '%';
    $parametrosLinhas = $parametros;
    array_push(
        $parametrosLinhas,
        $termoOrdenacao,
        $termoOrdenacao,
        $like,
        $like,
        '% ' . pesquisa_escapar_like($termoOrdenacao) . '%',
        $like,
        $limite
    );
    $stmt = $pdo->prepare(
        "SELECT u.id, u.nome, u.utilizador, u.perfil, u.ativo, u.ultimo_login
         FROM utilizadores u
         WHERE {$where}
         ORDER BY CASE
             WHEN u.utilizador = ? THEN 0
             WHEN u.nome = ? THEN 1
             WHEN u.utilizador LIKE ? ESCAPE '\\\\' THEN 2
             WHEN u.nome LIKE ? ESCAPE '\\\\' THEN 3
             WHEN u.nome LIKE ? ESCAPE '\\\\' THEN 4
             WHEN u.perfil LIKE ? ESCAPE '\\\\' THEN 5
             ELSE 6
         END, u.nome, u.id
         LIMIT ?"
    );
    $stmt->execute($parametrosLinhas);

    return ['itens' => $stmt->fetchAll(), 'total' => $total];
}

function pesquisa_executar(PDO $pdo, $modulo, $termo, $limite = 50) {
    $limite = max(20, min(50, (int) $limite));
    if ($modulo === 'criancas') {
        return pesquisa_resultado_criancas($pdo, $termo, $limite);
    }
    if ($modulo === 'encarregados') {
        return pesquisa_resultado_encarregados($pdo, $termo, $limite);
    }
    if ($modulo === 'utilizadores') {
        return pesquisa_resultado_utilizadores($pdo, $termo, $limite);
    }
    throw new InvalidArgumentException('Módulo de pesquisa inválido.');
}

function pesquisa_exigir_termo($termo) {
    if (!is_string($termo) || trim($termo) === '' || !texto_dentro_limite(trim($termo), 100)) {
        return false;
    }
    $termo = trim($termo);
    return preg_match('/^.{2,}$/us', $termo) === 1 || preg_match('/^\d+$/', $termo) === 1;
}

function pesquisa_renderizar_linhas($modulo, array $itens, $mensagemVazia) {
    if (!$itens) {
        $colspan = pesquisa_modulos()[$modulo]['colspan'];
        echo '<tr><td class="vazio" colspan="' . (int) $colspan . '">' . e($mensagemVazia) . '</td></tr>';
        return;
    }

    $partial = __DIR__ . '/../views/partials/' . pesquisa_modulos()[$modulo]['renderer'];
    foreach ($itens as $item) {
        if ($modulo === 'criancas') {
            $crianca = $item;
        } elseif ($modulo === 'encarregados') {
            $encarregado = $item;
        } else {
            $funcionario = $item;
        }
        require $partial;
    }
}
