<?php
/**
 * Pesquisas dinâmicas autorizadas e limitadas.
 */

require_once __DIR__ . '/modulos.php';
require_once __DIR__ . '/criancas.php';
require_once __DIR__ . '/gestao.php';
require_once __DIR__ . '/stock.php';
require_once __DIR__ . '/atendimentos.php';
require_once __DIR__ . '/vacinacao.php';
require_once __DIR__ . '/faltosos.php';
require_once __DIR__ . '/autopreenchimento.php';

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
        'stock' => [
            'permissao' => 'pesquisa.stock',
            'renderer' => 'pesquisa_stock_linha.php',
            'vazio' => 'Nenhum lote encontrado.',
            'colspan' => 7,
            'tipo' => 'tabela',
        ],
        'atendimento_criancas' => [
            'permissao' => 'atendimento.criar',
            'renderer' => 'pesquisa_atendimento_crianca_linha.php',
            'vazio' => 'Nenhuma criança encontrada.',
            'colspan' => 4,
            'tipo' => 'tabela',
        ],
        'atendimentos_dia' => [
            'permissao' => 'atendimento.listar',
            'renderer' => 'pesquisa_atendimento_dia_linha.php',
            'vazio' => 'Ainda não há atendimentos hoje.',
            'colspan' => 5,
            'tipo' => 'tabela',
        ],
        'vacinacao_externa' => [
            'permissao' => 'vacinacao.externa',
            'renderer' => 'pesquisa_vacinacao_externa_linha.php',
            'vazio' => 'Nenhuma criança encontrada.',
            'tipo' => 'lista',
        ],
        'faltosos' => [
            'permissao' => 'pesquisa.faltosos',
            'renderer' => 'pesquisa_faltoso_linha.php',
            'vazio' => 'Nenhuma criança encontrada para estes filtros.',
            'colspan' => 8,
            'tipo' => 'tabela',
        ],
        'perfis_demo' => [
            'permissao' => 'autopreenchimento.gerir',
            'renderer' => 'pesquisa_perfil_demo_linha.php',
            'vazio' => 'Nenhum perfil de demonstração encontrado.',
            'colspan' => 7,
            'tipo' => 'tabela',
        ],
        'transcricoes_pendentes' => [
            'permissao' => 'transcricao.validar',
            'renderer' => 'pesquisa_transcricao_pendente_linha.php',
            'vazio' => 'Não há doses por validar.',
            'tipo' => 'lista',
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

function pesquisa_resultado_stock(PDO $pdo, $termo, $vacinaId, $limite) {
    $parametrosWhere = [];
    $condicoes = [];
    if ((int) $vacinaId > 0) {
        $condicoes[] = 's.vacina_id = ?';
        $parametrosWhere[] = (int) $vacinaId;
    }
    if (trim((string) $termo) !== '') {
        $condicoes[] = pesquisa_condicao_texto([
            ['s.numero_lote', 'contido'],
            ['v.nome', 'contido'],
            ['s.fabricante', 'contido'],
        ], $termo, $parametrosWhere);
    }
    $where = $condicoes ? ' WHERE ' . implode(' AND ', $condicoes) : '';
    $limiares = limiares_stock($pdo);
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(GREATEST(0, s.saldo_atual)), 0) AS doses,
                COALESCE(SUM(CASE
                    WHEN s.saldo_atual <= 0
                      OR DATEDIFF(s.validade, CURDATE()) < 0
                      OR s.saldo_atual <= ?
                      OR DATEDIFF(s.validade, CURDATE()) <= ?
                    THEN 1 ELSE 0 END), 0) AS alertas
         FROM stock_saldo_lotes s
         INNER JOIN vacinas v ON v.id = s.vacina_id' . $where
    );
    $stmt->execute(array_merge(
        [(int) $limiares['minimo_doses'], (int) $limiares['validade_dias']],
        $parametrosWhere
    ));
    $resumo = $stmt->fetch();
    $parametrosLinhas = $parametrosWhere;
    $parametrosLinhas[] = $limite;
    $stmt = $pdo->prepare(
        'SELECT s.id, s.vacina_id, s.numero_lote, s.validade, s.fabricante,
                s.saldo_atual, v.nome AS vacina_nome
         FROM stock_saldo_lotes s
         INNER JOIN vacinas v ON v.id = s.vacina_id' . $where . '
         ORDER BY v.nome, s.validade, s.numero_lote
         LIMIT ?'
    );
    $stmt->execute($parametrosLinhas);

    return [
        'itens' => $stmt->fetchAll(),
        'total' => (int) $resumo['total'],
        'doses' => (int) $resumo['doses'],
        'alertas' => (int) $resumo['alertas'],
        'limiares' => $limiares,
    ];
}

function pesquisa_condicao_crianca_para_atendimento($termo, array &$parametros) {
    return pesquisa_condicao_texto([
        ['c.nome', 'nome'],
        ['c.numero_processo', 'prefixo'],
        ['c.numero_cartao', 'contido'],
        ['e.telefone', 'telefone'],
        ['e.telefone_alt', 'telefone'],
    ], $termo, $parametros);
}

function pesquisa_resultado_criancas_atendimento(PDO $pdo, $termo, $limite) {
    $parametros = [];
    $condicao = pesquisa_condicao_crianca_para_atendimento($termo, $parametros);
    $where = "c.ativo = TRUE AND c.eliminado_em IS NULL AND {$condicao}";
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM criancas c INNER JOIN encarregados e ON e.id = c.encarregado_id
         WHERE {$where}"
    );
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();

    $parametrosLinhas = $parametros;
    $parametrosLinhas[] = trim((string) $termo);
    $parametrosLinhas[] = pesquisa_escapar_like(trim((string) $termo)) . '%';
    $parametrosLinhas[] = $limite;
    $stmt = $pdo->prepare(
        "SELECT c.id, c.nome, c.numero_processo, e.nome AS encarregado_nome, e.telefone
         FROM criancas c
         INNER JOIN encarregados e ON e.id = c.encarregado_id
         WHERE {$where}
         ORDER BY CASE
             WHEN c.numero_processo = ? THEN 0
             WHEN c.numero_processo LIKE ? ESCAPE '\\\\' THEN 1
             ELSE 2
         END, c.nome, c.id
         LIMIT ?"
    );
    $stmt->execute($parametrosLinhas);

    return ['itens' => $stmt->fetchAll(), 'total' => $total];
}

function pesquisa_condicao_crianca_externa($termo, array &$parametros) {
    return pesquisa_condicao_crianca_para_atendimento($termo, $parametros);
}

function pesquisa_resultado_criancas_externas(PDO $pdo, $termo, $limite) {
    $parametros = [];
    $condicao = pesquisa_condicao_crianca_externa($termo, $parametros);
    $where = "c.ativo = TRUE AND c.eliminado_em IS NULL AND {$condicao}";
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM criancas c INNER JOIN encarregados e ON e.id = c.encarregado_id
         WHERE {$where}"
    );
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();

    $parametrosLinhas = $parametros;
    $parametrosLinhas[] = trim((string) $termo);
    $parametrosLinhas[] = pesquisa_escapar_like(trim((string) $termo)) . '%';
    $parametrosLinhas[] = $limite;
    $stmt = $pdo->prepare(
        "SELECT c.id, c.numero_processo
         FROM criancas c
         INNER JOIN encarregados e ON e.id = c.encarregado_id
         WHERE {$where}
         ORDER BY CASE
             WHEN c.numero_processo = ? THEN 0
             WHEN c.numero_processo LIKE ? ESCAPE '\\\\' THEN 1
             ELSE 2
         END, c.numero_processo, c.id
         LIMIT ?"
    );
    $stmt->execute($parametrosLinhas);

    return ['itens' => $stmt->fetchAll(), 'total' => $total];
}

function pesquisa_resultado_faltosos(PDO $pdo, $termo, array $filtros, $limite) {
    $filtros['q'] = $termo;
    $resultado = listar_faltosos_recepcao($pdo, $filtros, $limite);
    return ['itens' => $resultado['registos'], 'total' => $resultado['total']];
}

function pesquisa_resultado_perfis_demo(PDO $pdo, $termo, array $filtros, $limite) {
    $resultado = autopreenchimento_listar(
        $pdo,
        $termo,
        $filtros['tipo'] ?? '',
        $filtros['origem'] ?? '',
        $filtros['estado'] ?? 'activos',
        1,
        max(20, min(50, (int) $limite))
    );
    return ['itens' => $resultado['itens'], 'total' => $resultado['total']];
}

function pesquisa_resultado_transcricoes_pendentes(PDO $pdo, $termo, $limite) {
    $parametros = [];
    $condicao = pesquisa_condicao_texto([
        ['c.nome', 'nome'],
        ['c.numero_processo', 'prefixo'],
    ], $termo, $parametros);
    $where = "vc.transcrita = TRUE AND vc.validada_em IS NULL
        AND c.ativo = TRUE AND c.eliminado_em IS NULL
        AND NOT EXISTS (SELECT 1 FROM vacinacao_anulacoes va WHERE va.vacinacao_id = vc.id)
        AND {$condicao}";
    $stmt = $pdo->prepare(
        "SELECT COUNT(DISTINCT c.id)
         FROM criancas c
         INNER JOIN vacinacoes vc ON vc.crianca_id = c.id
         WHERE {$where}"
    );
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();

    $parametrosLinhas = $parametros;
    $parametrosLinhas[] = $limite;
    $stmt = $pdo->prepare(
        "SELECT c.id, c.nome, c.numero_processo, COUNT(vc.id) AS doses_pendentes
         FROM criancas c
         INNER JOIN vacinacoes vc ON vc.crianca_id = c.id
         WHERE {$where}
         GROUP BY c.id, c.nome, c.numero_processo
         ORDER BY c.nome, c.numero_processo, c.id
         LIMIT ?"
    );
    $stmt->execute($parametrosLinhas);
    return ['itens' => $stmt->fetchAll(), 'total' => $total];
}

function pesquisa_resultado_atendimentos_dia(PDO $pdo, $termo, $limite) {
    $parametros = [date('Y-m-d')];
    $condicao = '1 = 1';
    if (trim((string) $termo) !== '') {
        $condicao = pesquisa_condicao_texto([
            ['c.nome', 'nome'],
            ['c.numero_processo', 'prefixo'],
        ], $termo, $parametros);
    }
    $where = "DATE(a.criado_em) = ? AND c.ativo = TRUE
        AND c.eliminado_em IS NULL AND {$condicao}";
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM atendimentos a
         INNER JOIN criancas c ON c.id = a.crianca_id
         WHERE {$where}"
    );
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();

    $parametrosLinhas = $parametros;
    $parametrosLinhas[] = $limite;
    $stmt = $pdo->prepare(
        "SELECT a.id, a.estado, a.criado_em,
                c.nome AS crianca_nome, c.numero_processo
         FROM atendimentos a
         INNER JOIN criancas c ON c.id = a.crianca_id
         WHERE {$where}
         ORDER BY a.criado_em, a.id
         LIMIT ?"
    );
    $stmt->execute($parametrosLinhas);
    $itens = agrupar_vacinas_atendimento($pdo, $stmt->fetchAll());

    return ['itens' => $itens, 'total' => $total];
}

function pesquisa_executar(PDO $pdo, $modulo, $termo, $limite = 50, array $filtros = []) {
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
    if ($modulo === 'stock') {
        return pesquisa_resultado_stock($pdo, $termo, (int) ($filtros['vacina_id'] ?? 0), $limite);
    }
    if ($modulo === 'atendimento_criancas') {
        return pesquisa_resultado_criancas_atendimento($pdo, $termo, $limite);
    }
    if ($modulo === 'atendimentos_dia') {
        return pesquisa_resultado_atendimentos_dia($pdo, $termo, $limite);
    }
    if ($modulo === 'vacinacao_externa') {
        return pesquisa_resultado_criancas_externas($pdo, $termo, $limite);
    }
    if ($modulo === 'faltosos') {
        return pesquisa_resultado_faltosos($pdo, $termo, $filtros, $limite);
    }
    if ($modulo === 'perfis_demo') {
        return pesquisa_resultado_perfis_demo($pdo, $termo, $filtros, $limite);
    }
    if ($modulo === 'transcricoes_pendentes') {
        return pesquisa_resultado_transcricoes_pendentes($pdo, $termo, $limite);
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

function pesquisa_renderizar_vazio($modulo, $mensagemVazia) {
    $config = pesquisa_modulos()[$modulo];
    if (($config['tipo'] ?? '') === 'lista') {
        echo '<li class="vazio">' . e($mensagemVazia) . '</li>';
        return;
    }
    echo '<tr><td class="vazio" colspan="' . (int) $config['colspan'] . '">' . e($mensagemVazia) . '</td></tr>';
}

function pesquisa_renderizar_linhas($modulo, array $itens, $mensagemVazia, array $limiares = []) {
    if (!$itens) {
        pesquisa_renderizar_vazio($modulo, $mensagemVazia);
        return;
    }

    $partial = __DIR__ . '/../views/partials/' . pesquisa_modulos()[$modulo]['renderer'];
    foreach ($itens as $item) {
        if ($modulo === 'criancas') {
            $crianca = $item;
        } elseif ($modulo === 'encarregados') {
            $encarregado = $item;
        } elseif ($modulo === 'stock') {
            $lote = $item;
            $estado = estado_stock_lote($lote, $limiares);
        } elseif ($modulo === 'atendimento_criancas') {
            $crianca = $item;
        } elseif ($modulo === 'atendimentos_dia') {
            $atendimento = $item;
        } elseif ($modulo === 'vacinacao_externa') {
            $crianca = $item;
        } elseif ($modulo === 'faltosos') {
            $faltoso = $item;
        } elseif ($modulo === 'perfis_demo') {
            $perfilDemo = $item;
        } elseif ($modulo === 'transcricoes_pendentes') {
            $transcricaoPendente = $item;
        } else {
            $funcionario = $item;
        }
        require $partial;
    }
}
