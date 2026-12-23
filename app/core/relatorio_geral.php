<?php
/**
 * Consultas do relatório geral restrito à administração.
 */

require_once __DIR__ . '/relatorios.php';

function relatorio_geral_seccoes() {
    return [
        'criancas' => 'Crianças',
        'encarregados' => 'Encarregados',
        'atendimentos' => 'Atendimentos',
        'vacinacoes' => 'Vacinações',
        'stock' => 'Stock',
        'faltosos' => 'Faltosos',
        'pedidos_sem_vacina' => 'Pedidos sem vacina',
    ];
}

function relatorio_geral_validar(array $entrada) {
    $inicio = is_string($entrada['data_inicio'] ?? null) ? trim($entrada['data_inicio']) : '';
    $fim = is_string($entrada['data_fim'] ?? null) ? trim($entrada['data_fim']) : '';
    if (!data_iso_valida($inicio) || !data_iso_valida($fim)) {
        throw new RuntimeException('Indique um período válido.');
    }
    if ($inicio > $fim) {
        throw new RuntimeException('A data inicial não pode ser posterior à data final.');
    }
    $entradaSeccoes = $entrada['seccoes'] ?? [];
    if (!is_array($entradaSeccoes)) {
        throw new RuntimeException('A selecção de secções é inválida.');
    }
    $permitidas = relatorio_geral_seccoes();
    $seccoes = [];
    foreach ($entradaSeccoes as $seccao) {
        if (!is_string($seccao) || !isset($permitidas[$seccao])) {
            throw new RuntimeException('A selecção de secções é inválida.');
        }
        if (!in_array($seccao, $seccoes, true)) {
            $seccoes[] = $seccao;
        }
    }
    if (!$seccoes) {
        throw new RuntimeException('Seleccione pelo menos uma secção.');
    }
    return [
        'data_inicio' => $inicio,
        'data_fim' => $fim,
        'seccoes' => $seccoes,
    ];
}

function relatorio_geral_preparar(PDO $pdo, $seccao, $inicio, $fim) {
    $consultas = [
        'criancas' => [
            'colunas' => ['Processo', 'Nascimento', 'Sexo', 'Registada em'],
            'sql' => 'SELECT c.numero_processo AS processo, c.data_nascimento, c.sexo, c.criado_em
                      FROM criancas c
                      WHERE c.criado_em >= ? AND c.criado_em < DATE_ADD(?, INTERVAL 1 DAY)
                        AND c.ativo = TRUE AND c.eliminado_em IS NULL
                      ORDER BY c.criado_em, c.numero_processo',
        ],
        'encarregados' => [
            'colunas' => ['ID', 'Parentesco', 'Bairro', 'Registado em'],
            'sql' => 'SELECT e.id, e.parentesco, b.nome AS bairro, e.criado_em
                      FROM encarregados e
                      LEFT JOIN bairros b ON b.id = e.bairro_id
                      WHERE e.criado_em >= ? AND e.criado_em < DATE_ADD(?, INTERVAL 1 DAY)
                        AND e.ativo = TRUE AND e.eliminado_em IS NULL
                      ORDER BY e.criado_em, e.id',
        ],
        'atendimentos' => [
            'colunas' => ['Atendimento', 'Processo', 'Data', 'Estado'],
            'sql' => 'SELECT a.id AS atendimento, c.numero_processo AS processo, a.criado_em, a.estado
                      FROM atendimentos a
                      INNER JOIN criancas c ON c.id = a.crianca_id
                      WHERE a.criado_em >= ? AND a.criado_em < DATE_ADD(?, INTERVAL 1 DAY)
                        AND c.ativo = TRUE AND c.eliminado_em IS NULL
                      ORDER BY a.criado_em, a.id',
        ],
        'vacinacoes' => [
            'colunas' => ['Processo', 'Vacina', 'Dose', 'Data', 'Origem', 'Profissional'],
            'sql' => "SELECT c.numero_processo AS processo, v.nome AS vacina, vc.numero_dose,
                             vc.data_administracao,
                             CASE WHEN vc.transcrita = TRUE AND vc.validada_em IS NULL
                                  THEN 'Externa, por validar'
                                  WHEN vc.origem = 'externa' THEN 'Externa'
                                  ELSE 'Posto' END AS origem,
                             CASE WHEN vc.origem = 'externa'
                                  THEN COALESCE(NULLIF(vc.administrado_por_nome, ''), 'Não identificado')
                                  ELSE COALESCE(u.nome, 'Não identificado') END AS profissional
                      FROM vacinacoes vc
                      INNER JOIN criancas c ON c.id = vc.crianca_id
                      INNER JOIN vacinas v ON v.id = vc.vacina_id
                      LEFT JOIN utilizadores u ON u.id = vc.administrado_por_id
                      WHERE vc.data_administracao >= ? AND vc.data_administracao < DATE_ADD(?, INTERVAL 1 DAY)
                        AND c.ativo = TRUE AND c.eliminado_em IS NULL
                        AND NOT EXISTS (
                            SELECT 1 FROM vacinacao_anulacoes va WHERE va.vacinacao_id = vc.id
                        )
                      ORDER BY vc.data_administracao, vc.id",
        ],
        'stock' => [
            'colunas' => ['Vacina', 'Lote', 'Movimento', 'Quantidade', 'Data', 'Saldo actual'],
            'sql' => 'SELECT v.nome AS vacina, sl.numero_lote, sm.tipo, sm.quantidade,
                             sm.data_movimento, s.saldo_atual
                      FROM stock_movimentos sm
                      INNER JOIN stock_lotes sl ON sl.id = sm.lote_id
                      INNER JOIN vacinas v ON v.id = sl.vacina_id
                      INNER JOIN stock_saldo_lotes s ON s.id = sl.id
                      WHERE sm.data_movimento >= ? AND sm.data_movimento < DATE_ADD(?, INTERVAL 1 DAY)
                      ORDER BY sm.data_movimento, sm.id',
        ],
        'faltosos' => [
            'colunas' => ['Processo', 'Data do contacto', 'Canal', 'Resultado'],
            'sql' => 'SELECT c.numero_processo AS processo, cf.data_contacto, cf.canal, cf.resultado
                      FROM contactos_faltosos cf
                      INNER JOIN criancas c ON c.id = cf.crianca_id
                      WHERE cf.data_contacto >= ? AND cf.data_contacto < DATE_ADD(?, INTERVAL 1 DAY)
                        AND cf.eliminado_em IS NULL
                        AND c.ativo = TRUE AND c.eliminado_em IS NULL
                      ORDER BY cf.data_contacto, cf.id',
        ],
        'pedidos_sem_vacina' => [
            'colunas' => ['Atendimento', 'Processo', 'Vacina solicitada', 'Data'],
            'sql' => "SELECT a.id AS atendimento, c.numero_processo AS processo,
                             v.nome AS vacina, a.criado_em
                      FROM atendimentos a
                      INNER JOIN criancas c ON c.id = a.crianca_id
                      INNER JOIN atendimento_vacinas av ON av.atendimento_id = a.id
                      INNER JOIN vacinas v ON v.id = av.vacina_id
                      WHERE a.estado = 'sem_vacina'
                        AND a.criado_em >= ? AND a.criado_em < DATE_ADD(?, INTERVAL 1 DAY)
                        AND c.ativo = TRUE AND c.eliminado_em IS NULL
                      ORDER BY a.criado_em, a.id, v.nome",
        ],
    ];
    if (!isset($consultas[$seccao])) {
        throw new RuntimeException('A secção do relatório é inválida.');
    }
    $consulta = $consultas[$seccao];
    $stmt = $pdo->prepare($consulta['sql']);
    $stmt->execute([$inicio . ' 00:00:00', $fim . ' 00:00:00']);
    return ['colunas' => $consulta['colunas'], 'stmt' => $stmt];
}

function relatorio_geral_auditar(PDO $pdo, array $filtros, $formato) {
    $detalhes = [
        'periodo' => [
            'inicio' => $filtros['data_inicio'],
            'fim' => $filtros['data_fim'],
        ],
        'seccoes' => $filtros['seccoes'],
        'formato' => $formato,
    ];
    $acao = $formato === 'CSV' ? 'exportar' : ($formato === 'impressao' ? 'imprimir' : 'gerar');
    registrar_auditoria(
        $pdo,
        'relatorio_geral',
        0,
        $acao,
        'periodo_seccoes',
        null,
        json_encode($detalhes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
}

function relatorio_geral_formatar_valor($valor) {
    if ($valor === null) {
        return '';
    }
    $texto = (string) $valor;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) === 1) {
        return data_pt_simples($texto);
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $texto) === 1) {
        $data = DateTime::createFromFormat('Y-m-d H:i:s', $texto);
        return $data instanceof DateTime ? $data->format('d/m/Y H:i') : $texto;
    }
    return $texto;
}

function relatorio_geral_csv_valor($valor) {
    return texto_csv_seguro(relatorio_geral_formatar_valor($valor));
}
