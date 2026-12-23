<?php
/**
 * Cálculo indicativo do calendário e contactos de crianças faltosas.
 */

require_once __DIR__ . '/modulos.php';

function faltosos_dias_aviso(PDO $pdo) {
    return max(1, (int) obter_configuracao_bd($pdo, 'faltosos_aviso_dias', 30));
}

function data_mais_meses($data, $meses) {
    if (!data_iso_valida($data)) {
        throw new RuntimeException('Data de nascimento inválida.');
    }
    $meses = max(0, (int) $meses);
    $origem = new DateTimeImmutable($data);
    $dia = (int) $origem->format('j');
    $alvo = $origem->setDate((int) $origem->format('Y'), (int) $origem->format('n'), 1);
    $alvo = $alvo->modify('+' . $meses . ' months');
    $ultimoDia = (int) $alvo->format('t');
    return $alvo->setDate((int) $alvo->format('Y'), (int) $alvo->format('n'), min($dia, $ultimoDia))->format('Y-m-d');
}

function data_mais_dias($data, $dias) {
    if (!data_iso_valida($data)) {
        throw new RuntimeException('Data inválida.');
    }
    return (new DateTimeImmutable($data))->modify('+' . max(0, (int) $dias) . ' days')->format('Y-m-d');
}

function listar_oportunidades_calendario(PDO $pdo) {
    $stmt = $pdo->prepare(
        'SELECT c.*, v.nome AS vacina_nome
         FROM calendario_vacinal c
         INNER JOIN vacinas v ON v.id = c.vacina_id
         WHERE c.ativo = TRUE AND c.eliminado_em IS NULL
           AND v.ativo = TRUE AND v.eliminado_em IS NULL
         ORDER BY c.idade_ideal_meses, c.id'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function listar_criancas_para_faltosos(PDO $pdo, $termo = '') {
    $termo = trim((string) $termo);
    $params = [];
    $where = 'c.ativo = TRUE AND c.eliminado_em IS NULL AND e.ativo = TRUE AND e.eliminado_em IS NULL';
    if ($termo !== '') {
        $like = '%' . $termo . '%';
        $telefone = normalizar_telefone($termo);
        $where .= ' AND (c.nome LIKE ? OR c.numero_processo LIKE ? OR c.numero_cartao LIKE ? OR e.nome LIKE ?';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        if ($telefone !== '') {
            $where .= ' OR e.telefone LIKE ? OR e.telefone_alt LIKE ?';
            $params[] = '%' . $telefone . '%';
            $params[] = '%' . $telefone . '%';
        }
        $where .= ')';
    }
    $stmt = $pdo->prepare(
        "SELECT c.*, e.nome AS encarregado_nome, e.parentesco, e.telefone, e.telefone_alt
         FROM criancas c
         INNER JOIN encarregados e ON e.id = c.encarregado_id
         WHERE {$where}
         ORDER BY c.nome, c.data_nascimento, c.id"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function listar_vacinacoes_validas_faltosos(PDO $pdo, $criancaId = 0) {
    $where = 'NOT EXISTS (SELECT 1 FROM vacinacao_anulacoes va WHERE va.vacinacao_id = vc.id)';
    $params = [];
    if ($criancaId > 0) {
        $where .= ' AND vc.crianca_id = ?';
        $params[] = (int) $criancaId;
    }
    $stmt = $pdo->prepare(
        "SELECT vc.id, vc.crianca_id, vc.vacina_id, vc.calendario_id, vc.numero_dose,
                vc.data_administracao, vc.data_desconhecida, vc.transcrita, vc.validada_em
         FROM vacinacoes vc
         WHERE {$where}
         ORDER BY vc.data_administracao, vc.id"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function vacinacoes_cumprem_oportunidade(array $oportunidade, array $vacinacoes, array $idsGrupo = []) {
    $cumprem = [];
    foreach ($vacinacoes as $vacinacao) {
        $mesmaLinha = (int) $vacinacao['calendario_id'] === (int) $oportunidade['id'];
        $mesmaDose = (int) $vacinacao['vacina_id'] === (int) $oportunidade['vacina_id']
            && (int) $vacinacao['numero_dose'] === (int) $oportunidade['numero_dose'];
        $mesmoGrupo = $idsGrupo && in_array((int) $vacinacao['calendario_id'], $idsGrupo, true);
        if ($mesmaLinha || $mesmaDose || $mesmoGrupo) {
            $cumprem[] = $vacinacao;
        }
    }
    return $cumprem;
}

function calcular_estado_calendario(array $crianca, array $oportunidades, array $vacinacoes, $referencia = null, $diasAviso = 30) {
    $referencia = data_iso_valida($referencia) ? $referencia : date('Y-m-d');
    $diasAviso = max(1, (int) $diasAviso);
    $limiteAviso = data_mais_dias($referencia, $diasAviso);
    $mapa = [];
    $grupos = [];
    foreach ($oportunidades as $oportunidade) {
        $mapa[(int) $oportunidade['id']] = $oportunidade;
        if ($oportunidade['grupo_alternativa'] !== null && $oportunidade['grupo_alternativa'] !== '') {
            $grupos[$oportunidade['grupo_alternativa']][] = (int) $oportunidade['id'];
        }
    }

    $resultado = [];
    foreach ($oportunidades as $oportunidade) {
        $idsGrupo = isset($grupos[$oportunidade['grupo_alternativa']])
            ? $grupos[$oportunidade['grupo_alternativa']] : [];
        $cumprem = vacinacoes_cumprem_oportunidade($oportunidade, $vacinacoes, $idsGrupo);
        $feita = count($cumprem) > 0;
        $prevista = data_mais_meses($crianca['data_nascimento'], (int) $oportunidade['idade_ideal_meses']);
        $elegivel = true;
        $motivos = [];
        $dataElegivel = $prevista;

        if ($oportunidade['idade_minima_meses'] !== null) {
            $minima = data_mais_meses($crianca['data_nascimento'], (int) $oportunidade['idade_minima_meses']);
            if ($minima > $dataElegivel) $dataElegivel = $minima;
        }
        if ($oportunidade['janela_inicio_meses'] !== null) {
            $inicio = data_mais_meses($crianca['data_nascimento'], (int) $oportunidade['janela_inicio_meses']);
            if ($inicio > $dataElegivel) $dataElegivel = $inicio;
        }

        $vacinacoesAnteriores = [];
        if ($oportunidade['dose_anterior_exigida'] !== null) {
            $anterior = $mapa[(int) $oportunidade['dose_anterior_exigida']] ?? null;
            if (!$anterior) {
                $elegivel = false;
                $motivos[] = 'A dose anterior exigida não está ativa no calendário.';
            } else {
                $idsGrupoAnterior = isset($grupos[$anterior['grupo_alternativa']])
                    ? $grupos[$anterior['grupo_alternativa']] : [];
                $vacinacoesAnteriores = vacinacoes_cumprem_oportunidade($anterior, $vacinacoes, $idsGrupoAnterior);
                if (!$vacinacoesAnteriores) {
                    $elegivel = false;
                    $motivos[] = 'Aguarda a dose anterior exigida.';
                }
            }
        } elseif ($oportunidade['intervalo_minimo_dias'] !== null) {
            foreach ($vacinacoes as $vacinacao) {
                if ((int) $vacinacao['vacina_id'] === (int) $oportunidade['vacina_id']
                    && (int) $vacinacao['numero_dose'] < (int) $oportunidade['numero_dose']) {
                    $vacinacoesAnteriores[] = $vacinacao;
                }
            }
            if (!$vacinacoesAnteriores) {
                $elegivel = false;
                $motivos[] = 'Aguarda uma dose anterior para aplicar o intervalo mínimo.';
            }
        }

        if ($vacinacoesAnteriores && $oportunidade['intervalo_minimo_dias'] !== null) {
            $ultima = end($vacinacoesAnteriores);
            if (data_iso_valida($ultima['data_administracao'] ?? null)) {
                $aposIntervalo = data_mais_dias($ultima['data_administracao'], (int) $oportunidade['intervalo_minimo_dias']);
                if ($aposIntervalo > $dataElegivel) $dataElegivel = $aposIntervalo;
            } elseif (!empty($ultima['data_desconhecida'])) {
                $motivos[] = 'A data da dose anterior é desconhecida; o intervalo mínimo não pode ser verificado.';
            }
        }

        $dataEstado = $elegivel ? $dataElegivel : $prevista;
        if ($feita) {
            $estado = 'feita';
        } elseif ($dataEstado < $referencia) {
            $estado = 'em_atraso';
        } elseif ($dataEstado <= $limiteAviso) {
            $estado = 'a_vencer';
        } else {
            $estado = 'em_dia';
        }
        $diasAte = (int) round((strtotime($dataEstado) - strtotime($referencia)) / 86400);
        $resultado[] = [
            'id' => (int) $oportunidade['id'],
            'vacina_id' => (int) $oportunidade['vacina_id'],
            'vacina_nome' => $oportunidade['vacina_nome'],
            'numero_dose' => (int) $oportunidade['numero_dose'],
            'rotulo_idade' => $oportunidade['rotulo_idade'],
            'grupo_alternativa' => $oportunidade['grupo_alternativa'],
            'data_prevista' => $prevista,
            'data_elegivel' => $dataElegivel,
            'estado' => $estado,
            'feita' => $feita,
            'elegivel' => $elegivel,
            'motivo_elegibilidade' => $motivos ? implode(' ', $motivos) : '',
            'dias_ate' => $diasAte,
            'validar_clinica' => (bool) $oportunidade['validar_clinica'],
            'vacinacao_id' => $feita ? (int) $cumprem[0]['id'] : null,
            'data_desconhecida' => $feita && !empty($cumprem[0]['data_desconhecida']),
            'transcricao_por_validar' => $feita
                && !empty($cumprem[0]['transcrita'])
                && empty($cumprem[0]['validada_em']),
        ];
    }
    return $resultado;
}

function rotulo_estado_faltoso($estado) {
    $rotulos = [
        'feita' => 'Feita',
        'em_dia' => 'Em dia',
        'a_vencer' => 'A vencer',
        'em_atraso' => 'Em atraso',
    ];
    return $rotulos[$estado] ?? 'A validar';
}

function classe_estado_faltoso($estado) {
    $classes = [
        'feita' => 'etiqueta-sucesso',
        'em_dia' => 'etiqueta-neutra',
        'a_vencer' => 'etiqueta-aviso',
        'em_atraso' => 'etiqueta-erro',
    ];
    return $classes[$estado] ?? 'etiqueta-aviso';
}

function listar_criancas_com_calendario(PDO $pdo, $termo = '', $estado = 'em_atraso', $pagina = 1, $porPagina = 15, $referencia = null) {
    $estadosPermitidos = ['em_atraso', 'a_vencer', 'em_dia', 'todos'];
    $estado = in_array($estado, $estadosPermitidos, true) ? $estado : 'em_atraso';
    $pagina = max(1, (int) $pagina);
    $porPagina = max(1, min(50, (int) $porPagina));
    $criancas = listar_criancas_para_faltosos($pdo, $termo);
    $oportunidades = listar_oportunidades_calendario($pdo);
    $vacinacoes = listar_vacinacoes_validas_faltosos($pdo);
    $porCrianca = [];
    foreach ($vacinacoes as $vacinacao) {
        $porCrianca[(int) $vacinacao['crianca_id']][] = $vacinacao;
    }
    $diasAviso = faltosos_dias_aviso($pdo);
    $registos = [];
    foreach ($criancas as $crianca) {
        $calendario = calcular_estado_calendario(
            $crianca,
            $oportunidades,
            $porCrianca[(int) $crianca['id']] ?? [],
            $referencia,
            $diasAviso
        );
        $pendentes = [];
        foreach ($calendario as $oportunidade) {
            if (!$oportunidade['feita'] && ($estado === 'todos' || $oportunidade['estado'] === $estado)) {
                $pendentes[] = $oportunidade;
            }
        }
        if (!$pendentes) continue;
        $contagens = ['em_atraso' => 0, 'a_vencer' => 0, 'em_dia' => 0, 'feita' => 0];
        foreach ($calendario as $oportunidade) $contagens[$oportunidade['estado']]++;
        $registos[] = [
            'crianca' => $crianca,
            'calendario' => $calendario,
            'pendentes' => $pendentes,
            'contagens' => $contagens,
        ];
    }
    $total = count($registos);
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($pagina, $paginas);
    $offset = ($pagina - 1) * $porPagina;
    return [
        'total' => $total,
        'pagina' => $pagina,
        'paginas' => $paginas,
        'estado' => $estado,
        'dias_aviso' => $diasAviso,
        'registos' => array_slice($registos, $offset, $porPagina),
    ];
}

function listar_faltosos_recepcao(PDO $pdo, array $filtros = [], $porPagina = 20) {
    $estadosPermitidos = ['em_atraso', 'a_vencer', 'em_dia', 'todos'];
    $faixasPermitidas = ['', '1_30', '31_90', 'mais_90'];
    $ordensPermitidas = ['dias_atraso', 'processo', 'encarregado', 'contacto', 'doses'];
    $estado = in_array($filtros['estado'] ?? '', $estadosPermitidos, true)
        ? $filtros['estado'] : 'em_atraso';
    $faixaEntrada = $filtros['faixa_atraso'] ?? '';
    $faixaAtraso = in_array($faixaEntrada, $faixasPermitidas, true) ? $faixaEntrada : '';
    $ordem = in_array($filtros['ordem'] ?? '', $ordensPermitidas, true)
        ? $filtros['ordem'] : 'dias_atraso';
    $sentido = ($filtros['sentido'] ?? '') === 'asc' ? 'asc' : 'desc';
    $bairroId = max(0, (int) ($filtros['bairro_id'] ?? 0));
    $vacinaId = max(0, (int) ($filtros['vacina_id'] ?? 0));
    $pagina = max(1, (int) ($filtros['pagina'] ?? 1));
    $porPagina = max(1, min(50, (int) $porPagina));
    $termo = trim((string) ($filtros['q'] ?? ''));
    $parametros = [];
    $condicoes = [
        'c.ativo = TRUE',
        'c.eliminado_em IS NULL',
        'e.ativo = TRUE',
        'e.eliminado_em IS NULL',
    ];
    if ($bairroId > 0) {
        $condicoes[] = 'e.bairro_id = ?';
        $parametros[] = $bairroId;
    }
    if ($termo !== '') {
        $like = '%' . pesquisa_escapar_like($termo) . '%';
        $telefone = normalizar_telefone($termo);
        $telefoneLike = $telefone !== '' ? '%' . pesquisa_escapar_like($telefone) . '%' : null;
        $condicoes[] = "(c.nome LIKE ? ESCAPE '\\\\'
            OR c.numero_processo LIKE ? ESCAPE '\\\\'
            OR c.numero_cartao LIKE ? ESCAPE '\\\\'
            OR e.nome LIKE ? ESCAPE '\\\\'
            OR e.telefone LIKE ? ESCAPE '\\\\'
            OR e.telefone_alt LIKE ? ESCAPE '\\\\'
            " . ($telefoneLike !== null
                ? "OR e.telefone LIKE ? ESCAPE '\\\\' OR e.telefone_alt LIKE ? ESCAPE '\\\\'"
                : '') . ')';
        array_push($parametros, $like, $like, $like, $like, $like, $like);
        if ($telefoneLike !== null) {
            array_push($parametros, $telefoneLike, $telefoneLike);
        }
    }

    $sql = "
        WITH criancas_filtradas AS (
            SELECT c.id, c.numero_processo, c.nome AS crianca_nome, c.data_nascimento,
                   e.nome AS encarregado_nome, e.telefone, e.bairro_id, b.nome AS bairro_nome,
                   cf.data_contacto AS ultimo_contacto_data, cf.canal AS ultimo_contacto_canal
            FROM criancas c
            INNER JOIN encarregados e ON e.id = c.encarregado_id
            LEFT JOIN bairros b ON b.id = e.bairro_id
            LEFT JOIN contactos_faltosos cf ON cf.id = (
                SELECT cf2.id
                FROM contactos_faltosos cf2
                WHERE cf2.crianca_id = c.id AND cf2.eliminado_em IS NULL
                ORDER BY cf2.data_contacto DESC, cf2.id DESC
                LIMIT 1
            )
            WHERE " . implode(' AND ', $condicoes) . "
        )
        SELECT 'crianca' AS tipo, f.id AS crianca_id, f.numero_processo, f.crianca_nome,
               f.data_nascimento, f.encarregado_nome, f.telefone, f.bairro_id, f.bairro_nome,
               f.ultimo_contacto_data, f.ultimo_contacto_canal,
               NULL AS oportunidade_id, NULL AS oportunidade_vacina_id,
               NULL AS oportunidade_numero_dose, NULL AS oportunidade_rotulo_idade,
               NULL AS oportunidade_idade_ideal_meses, NULL AS oportunidade_janela_inicio_meses,
               NULL AS oportunidade_idade_minima_meses, NULL AS oportunidade_intervalo_minimo_dias,
               NULL AS oportunidade_dose_anterior_exigida, NULL AS oportunidade_grupo_alternativa,
               NULL AS oportunidade_validar_clinica, NULL AS oportunidade_vacina_nome,
               NULL AS vacinacao_id, NULL AS vacinacao_vacina_id,
               NULL AS vacinacao_calendario_id, NULL AS vacinacao_numero_dose,
               NULL AS vacinacao_data_administracao
        FROM criancas_filtradas f
        UNION ALL
        SELECT 'oportunidade', f.id, f.numero_processo, f.crianca_nome,
               f.data_nascimento, f.encarregado_nome, f.telefone, f.bairro_id, f.bairro_nome,
               f.ultimo_contacto_data, f.ultimo_contacto_canal,
               cv.id, cv.vacina_id, cv.numero_dose, cv.rotulo_idade,
               cv.idade_ideal_meses, cv.janela_inicio_meses, cv.idade_minima_meses,
               cv.intervalo_minimo_dias, cv.dose_anterior_exigida, cv.grupo_alternativa,
               cv.validar_clinica, v.nome,
               NULL, NULL, NULL, NULL, NULL
        FROM criancas_filtradas f
        INNER JOIN calendario_vacinal cv
            ON cv.ativo = TRUE AND cv.eliminado_em IS NULL
        INNER JOIN vacinas v
            ON v.id = cv.vacina_id AND v.ativo = TRUE AND v.eliminado_em IS NULL
        UNION ALL
        SELECT 'vacinacao', f.id, f.numero_processo, f.crianca_nome,
               f.data_nascimento, f.encarregado_nome, f.telefone, f.bairro_id, f.bairro_nome,
               f.ultimo_contacto_data, f.ultimo_contacto_canal,
               NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL,
               vc.id, vc.vacina_id, vc.calendario_id, vc.numero_dose, vc.data_administracao
        FROM criancas_filtradas f
        INNER JOIN vacinacoes vc ON vc.crianca_id = f.id
        WHERE NOT EXISTS (
            SELECT 1 FROM vacinacao_anulacoes va WHERE va.vacinacao_id = vc.id
        )
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $agrupados = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $criancaId = (int) $linha['crianca_id'];
        if (!isset($agrupados[$criancaId])) {
            $agrupados[$criancaId] = [
                'crianca' => [
                    'id' => $criancaId,
                    'numero_processo' => $linha['numero_processo'],
                    'nome' => $linha['crianca_nome'],
                    'data_nascimento' => $linha['data_nascimento'],
                    'encarregado_nome' => $linha['encarregado_nome'],
                    'telefone' => $linha['telefone'],
                    'bairro_id' => $linha['bairro_id'],
                    'bairro_nome' => $linha['bairro_nome'],
                ],
                'ultimo_contacto_data' => $linha['ultimo_contacto_data'],
                'ultimo_contacto_canal' => $linha['ultimo_contacto_canal'],
                'oportunidades' => [],
                'vacinacoes' => [],
            ];
        }
        if ($linha['tipo'] === 'oportunidade' && $linha['oportunidade_id'] !== null) {
            $idOportunidade = (int) $linha['oportunidade_id'];
            $agrupados[$criancaId]['oportunidades'][$idOportunidade] = [
                'id' => $idOportunidade,
                'vacina_id' => (int) $linha['oportunidade_vacina_id'],
                'numero_dose' => (int) $linha['oportunidade_numero_dose'],
                'rotulo_idade' => $linha['oportunidade_rotulo_idade'],
                'idade_ideal_meses' => (int) $linha['oportunidade_idade_ideal_meses'],
                'janela_inicio_meses' => $linha['oportunidade_janela_inicio_meses'],
                'idade_minima_meses' => $linha['oportunidade_idade_minima_meses'],
                'intervalo_minimo_dias' => $linha['oportunidade_intervalo_minimo_dias'],
                'dose_anterior_exigida' => $linha['oportunidade_dose_anterior_exigida'],
                'grupo_alternativa' => $linha['oportunidade_grupo_alternativa'],
                'validar_clinica' => $linha['oportunidade_validar_clinica'],
                'vacina_nome' => $linha['oportunidade_vacina_nome'],
            ];
        } elseif ($linha['tipo'] === 'vacinacao' && $linha['vacinacao_id'] !== null) {
            $idVacinacao = (int) $linha['vacinacao_id'];
            $agrupados[$criancaId]['vacinacoes'][$idVacinacao] = [
                'id' => $idVacinacao,
                'crianca_id' => $criancaId,
                'vacina_id' => (int) $linha['vacinacao_vacina_id'],
                'calendario_id' => $linha['vacinacao_calendario_id'] === null
                    ? 0 : (int) $linha['vacinacao_calendario_id'],
                'numero_dose' => (int) $linha['vacinacao_numero_dose'],
                'data_administracao' => $linha['vacinacao_data_administracao'],
            ];
        }
    }

    $diasAviso = faltosos_dias_aviso($pdo);
    $registos = [];
    foreach ($agrupados as $dados) {
        $calendario = calcular_estado_calendario(
            $dados['crianca'],
            array_values($dados['oportunidades']),
            array_values($dados['vacinacoes']),
            date('Y-m-d'),
            $diasAviso
        );
        $pendentes = [];
        foreach ($calendario as $dose) {
            if ($dose['feita']) {
                continue;
            }
            if ($vacinaId > 0 && (int) $dose['vacina_id'] !== $vacinaId) {
                continue;
            }
            if ($estado !== 'todos' && $dose['estado'] !== $estado) {
                continue;
            }
            $diasAtrasoDose = max(0, -(int) $dose['dias_ate']);
            if ($faixaAtraso === '1_30' && ($dose['estado'] !== 'em_atraso' || $diasAtrasoDose > 30)) {
                continue;
            }
            if ($faixaAtraso === '31_90' && ($dose['estado'] !== 'em_atraso' || $diasAtrasoDose < 31 || $diasAtrasoDose > 90)) {
                continue;
            }
            if ($faixaAtraso === 'mais_90' && ($dose['estado'] !== 'em_atraso' || $diasAtrasoDose <= 90)) {
                continue;
            }
            $pendentes[] = $dose;
        }
        if (!$pendentes || (!empty($filtros['nunca_contactado']) && $dados['ultimo_contacto_data'] !== null)) {
            continue;
        }
        $dosesAtraso = array_values(array_filter($pendentes, function (array $dose) {
            return $dose['estado'] === 'em_atraso';
        }));
        $diasAtraso = 0;
        $resumoDoses = [];
        foreach ($dosesAtraso as $dose) {
            $diasAtraso = max($diasAtraso, max(0, -(int) $dose['dias_ate']));
            $resumoDoses[] = $dose['vacina_nome'] . ' (dose ' . $dose['numero_dose'] . ')';
        }
        $registos[] = [
            'crianca' => $dados['crianca'],
            'doses_atraso' => $resumoDoses ? implode(', ', $resumoDoses) : '—',
            'quantidade_doses_atraso' => count($dosesAtraso),
            'dias_atraso' => $diasAtraso > 0 ? $diasAtraso : null,
            'ultimo_contacto_data' => $dados['ultimo_contacto_data'],
            'ultimo_contacto_canal' => $dados['ultimo_contacto_canal'],
            'pendentes' => $pendentes,
        ];
    }

    $chavesOrdem = [
        'dias_atraso' => 'dias_atraso',
        'processo' => 'numero_processo',
        'encarregado' => 'encarregado_nome',
        'contacto' => 'ultimo_contacto_data',
        'doses' => 'doses_atraso',
    ];
    $chaveOrdem = $chavesOrdem[$ordem];
    usort($registos, function (array $a, array $b) use ($chaveOrdem, $sentido) {
        $valorA = $chaveOrdem === 'numero_processo'
            ? $a['crianca']['numero_processo']
            : ($chaveOrdem === 'encarregado_nome'
                ? $a['crianca']['encarregado_nome'] : $a[$chaveOrdem]);
        $valorB = $chaveOrdem === 'numero_processo'
            ? $b['crianca']['numero_processo']
            : ($chaveOrdem === 'encarregado_nome'
                ? $b['crianca']['encarregado_nome'] : $b[$chaveOrdem]);
        if ($valorA === $valorB) {
            $comparacao = (int) $a['crianca']['id'] <=> (int) $b['crianca']['id'];
        } elseif ($valorA === null) {
            $comparacao = -1;
        } elseif ($valorB === null) {
            $comparacao = 1;
        } elseif (is_numeric($valorA) && is_numeric($valorB)) {
            $comparacao = (float) $valorA <=> (float) $valorB;
        } else {
            $comparacao = strnatcasecmp((string) $valorA, (string) $valorB);
        }
        return $sentido === 'asc' ? $comparacao : -$comparacao;
    });

    $total = count($registos);
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($pagina, $paginas);
    return [
        'total' => $total,
        'pagina' => $pagina,
        'paginas' => $paginas,
        'por_pagina' => $porPagina,
        'registos' => array_slice($registos, ($pagina - 1) * $porPagina, $porPagina),
        'dias_aviso' => $diasAviso,
    ];
}

function validar_dados_contacto_faltoso(array $entrada) {
    $erros = [];
    $data = is_string($entrada['data_contacto'] ?? null) ? trim($entrada['data_contacto']) : '';
    $canal = is_string($entrada['canal'] ?? null) ? $entrada['canal'] : '';
    $resultado = is_string($entrada['resultado'] ?? null) ? trim($entrada['resultado']) : '';
    $notas = is_string($entrada['notas'] ?? null) ? trim($entrada['notas']) : '';
    if (!data_iso_valida($data)) $erros[] = 'Indique uma data de contacto válida.';
    elseif ($data > date('Y-m-d')) $erros[] = 'A data de contacto não pode estar no futuro.';
    if (!in_array($canal, ['telefone', 'sms', 'whatsapp'], true)) $erros[] = 'Selecione um canal de contacto válido.';
    if ($resultado === '' || !texto_dentro_limite($resultado, 100)) $erros[] = 'Indique o resultado do contacto (até 100 caracteres).';
    if (!texto_dentro_limite($notas, 2000)) $erros[] = 'As notas não podem exceder 2000 caracteres.';
    return ['erros' => $erros, 'dados' => compact('data', 'canal', 'resultado', 'notas')];
}

function registar_contacto_faltoso(PDO $pdo, $criancaId, array $entrada, $utilizadorId) {
    $validacao = validar_dados_contacto_faltoso($entrada);
    if ($validacao['erros']) throw new RuntimeException($validacao['erros'][0]);
    $stmt = $pdo->prepare('SELECT id FROM criancas WHERE id = ? AND ativo = TRUE AND eliminado_em IS NULL LIMIT 1');
    $stmt->execute([(int) $criancaId]);
    if (!$stmt->fetch()) throw new RuntimeException('Criança não encontrada ou inativa.');
    $dados = $validacao['dados'];
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO contactos_faltosos (crianca_id, data_contacto, canal, resultado, notas, utilizador_id)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $criancaId, $dados['data'], $dados['canal'], $dados['resultado'],
            $dados['notas'] !== '' ? $dados['notas'] : null, (int) $utilizadorId,
        ]);
        $id = (int) $pdo->lastInsertId();
        registrar_auditoria($pdo, 'contactos_faltosos', $id, 'criar', 'registo', null, 'Contacto registado', $utilizadorId);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function obter_contacto_faltoso(PDO $pdo, $id) {
    $stmt = $pdo->prepare('SELECT * FROM contactos_faltosos WHERE id = ? AND eliminado_em IS NULL LIMIT 1');
    $stmt->execute([(int) $id]);
    return $stmt->fetch();
}

function listar_contactos_crianca(PDO $pdo, $criancaId) {
    $stmt = $pdo->prepare(
        'SELECT cf.*, u.nome AS registado_por
         FROM contactos_faltosos cf
         LEFT JOIN utilizadores u ON u.id = cf.utilizador_id
         WHERE cf.crianca_id = ? AND cf.eliminado_em IS NULL
         ORDER BY cf.data_contacto DESC, cf.id DESC'
    );
    $stmt->execute([(int) $criancaId]);
    return $stmt->fetchAll();
}

function eliminar_contacto_faltoso_logica(PDO $pdo, $id, $utilizadorId) {
    $stmt = $pdo->prepare('UPDATE contactos_faltosos SET eliminado_em = NOW() WHERE id = ? AND eliminado_em IS NULL');
    $stmt->execute([(int) $id]);
    if ($stmt->rowCount() === 0) throw new RuntimeException('Contacto não encontrado ou já eliminado.');
    registrar_auditoria($pdo, 'contactos_faltosos', $id, 'eliminar', 'eliminado_em', null, date('Y-m-d H:i:s'), $utilizadorId);
}
