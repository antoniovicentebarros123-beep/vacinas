<?php
/**
 * Registo, validação e rejeição de doses transcritas de cartões externos.
 */

require_once __DIR__ . '/vacinacao.php';

function transcricao_listar_pendentes(PDO $pdo, $criancaId = 0) {
    $where = 'vc.transcrita = TRUE AND vc.validada_em IS NULL
              AND NOT EXISTS (SELECT 1 FROM vacinacao_anulacoes va WHERE va.vacinacao_id = vc.id)';
    $parametros = [];
    if ($criancaId > 0) {
        $where .= ' AND vc.crianca_id = ?';
        $parametros[] = (int) $criancaId;
    }
    $stmt = $pdo->prepare(
        "SELECT vc.id, vc.crianca_id, vc.vacina_id, vc.calendario_id, vc.numero_dose,
                vc.data_administracao, vc.data_desconhecida, vc.centro_origem, vc.transcrita_em,
                c.nome AS crianca_nome, c.numero_processo, v.nome AS vacina_nome,
                cv.rotulo_idade, u.nome AS transcrita_por
         FROM vacinacoes vc
         INNER JOIN criancas c ON c.id = vc.crianca_id
         INNER JOIN vacinas v ON v.id = vc.vacina_id
         LEFT JOIN calendario_vacinal cv ON cv.id = vc.calendario_id
         LEFT JOIN utilizadores u ON u.id = vc.transcrita_por_id
         WHERE {$where} AND c.ativo = TRUE AND c.eliminado_em IS NULL
         ORDER BY c.nome, c.id, cv.idade_ideal_meses, vc.numero_dose, vc.id"
    );
    $stmt->execute($parametros);
    return $stmt->fetchAll();
}

function transcricao_doses_registadas(PDO $pdo, $criancaId) {
    $stmt = $pdo->prepare(
        'SELECT vc.*, v.nome AS vacina_nome, cv.rotulo_idade, va.id AS anulacao_id,
                va.motivo AS anulacao_motivo
         FROM vacinacoes vc
         INNER JOIN vacinas v ON v.id = vc.vacina_id
         LEFT JOIN calendario_vacinal cv ON cv.id = vc.calendario_id
         LEFT JOIN vacinacao_anulacoes va ON va.vacinacao_id = vc.id
         WHERE vc.crianca_id = ?
         ORDER BY cv.idade_ideal_meses, vc.numero_dose, vc.id'
    );
    $stmt->execute([(int) $criancaId]);
    return $stmt->fetchAll();
}

function transcricao_validar_data($data, $desconhecida, $nascimento, $rotulo) {
    if ($desconhecida) {
        return [null, []];
    }
    if (!is_string($data) || !data_iso_valida($data)) {
        throw new RuntimeException($rotulo . ': indique uma data válida ou marque «Data desconhecida».');
    }
    if ($data < $nascimento) {
        throw new RuntimeException($rotulo . ': a data não pode ser anterior ao nascimento.');
    }
    if ($data > date('Y-m-d')) {
        throw new RuntimeException($rotulo . ': a data não pode estar no futuro.');
    }
    return [$data, []];
}

function transcricao_aviso_data_precoce(array $calendario, $nascimento, $data, $rotulo) {
    if ($data === null || $calendario['idade_minima_meses'] === null) {
        return null;
    }
    $dataMinima = data_mais_meses($nascimento, (int) $calendario['idade_minima_meses']);
    if ($data < $dataMinima) {
        return $rotulo . ': dose indicada antes da idade mínima (' . data_pt_simples($dataMinima) . ').';
    }
    return null;
}

function registar_transcricao_cartao(PDO $pdo, $criancaId, array $entrada, $utilizadorId) {
    $tomadas = is_array($entrada['tomadas'] ?? null) ? $entrada['tomadas'] : [];
    $datas = is_array($entrada['datas'] ?? null) ? $entrada['datas'] : [];
    $desconhecidas = is_array($entrada['datas_desconhecidas'] ?? null) ? $entrada['datas_desconhecidas'] : [];
    $centro = is_string($entrada['centro_origem'] ?? null) ? trim($entrada['centro_origem']) : '';
    if (!texto_dentro_limite($centro, 120)) {
        throw new RuntimeException('O centro de origem não pode exceder 120 caracteres.');
    }
    $seleccionadas = [];
    foreach ($tomadas as $idCalendario => $valor) {
        if (!is_scalar($valor) || (string) $valor !== '1'
            || !is_scalar($idCalendario) || !preg_match('/^[1-9][0-9]*$/D', (string) $idCalendario)) {
            throw new RuntimeException('A selecção de doses contém uma linha inválida.');
        }
        $seleccionadas[(int) $idCalendario] = true;
    }
    if (!$seleccionadas) {
        throw new RuntimeException('Seleccione pelo menos uma dose que conste do cartão.');
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, data_nascimento FROM criancas WHERE id = ? AND ativo = TRUE AND eliminado_em IS NULL FOR UPDATE');
        $stmt->execute([(int) $criancaId]);
        $crianca = $stmt->fetch();
        if (!$crianca) {
            throw new RuntimeException('Criança não encontrada ou inativa.');
        }

        $placeholders = implode(',', array_fill(0, count($seleccionadas), '?'));
        $stmt = $pdo->prepare(
            "SELECT cv.*, v.nome AS vacina_nome
             FROM calendario_vacinal cv
             INNER JOIN vacinas v ON v.id = cv.vacina_id
             WHERE cv.id IN ({$placeholders}) AND cv.ativo = TRUE AND cv.eliminado_em IS NULL
               AND v.ativo = TRUE AND v.eliminado_em IS NULL
             ORDER BY cv.idade_ideal_meses, cv.id"
        );
        $stmt->execute(array_keys($seleccionadas));
        $calendarios = [];
        foreach ($stmt->fetchAll() as $linha) {
            $calendarios[(int) $linha['id']] = $linha;
        }
        if (count($calendarios) !== count($seleccionadas)) {
            throw new RuntimeException('Uma das linhas seleccionadas já não está activa no calendário.');
        }

        $preparadas = [];
        $chavesDose = [];
        $avisos = [];
        foreach ($calendarios as $idCalendario => $calendario) {
            $rotulo = $calendario['vacina_nome'] . ' — ' . $calendario['rotulo_idade']
                . ', dose ' . (int) $calendario['numero_dose'];
            $valorDesconhecida = $desconhecidas[$idCalendario] ?? null;
            if ($valorDesconhecida !== null && !is_scalar($valorDesconhecida)) {
                throw new RuntimeException($rotulo . ': a opção de data desconhecida é inválida.');
            }
            $desconhecida = (string) $valorDesconhecida === '1';
            [$data, $avisosData] = transcricao_validar_data(
                $datas[$idCalendario] ?? '',
                $desconhecida,
                $crianca['data_nascimento'],
                $rotulo
            );
            $chave = (int) $calendario['vacina_id'] . ':' . (int) $calendario['numero_dose'];
            if (isset($chavesDose[$chave])) {
                throw new RuntimeException($rotulo . ': a mesma dose foi seleccionada mais do que uma vez.');
            }
            $chavesDose[$chave] = true;
            $avisoPrecoce = transcricao_aviso_data_precoce($calendario, $crianca['data_nascimento'], $data, $rotulo);
            if ($avisoPrecoce !== null) $avisos[] = $avisoPrecoce;
            $preparadas[] = [
                'calendario' => $calendario,
                'data' => $data,
                'desconhecida' => $desconhecida,
                'rotulo' => $rotulo,
            ];
        }

        $datasPorVacina = [];
        $stmt = $pdo->prepare(
            'SELECT vacina_id, numero_dose, data_administracao, data_desconhecida
             FROM vacinacoes vc
             WHERE crianca_id = ?
               AND NOT EXISTS (SELECT 1 FROM vacinacao_anulacoes va WHERE va.vacinacao_id = vc.id)'
        );
        $stmt->execute([(int) $criancaId]);
        foreach ($stmt->fetchAll() as $existente) {
            if (data_iso_valida($existente['data_administracao'] ?? null)) {
                $datasPorVacina[(int) $existente['vacina_id']][] = [
                    'dose' => (int) $existente['numero_dose'],
                    'data' => $existente['data_administracao'],
                    'rotulo' => 'Dose ' . (int) $existente['numero_dose'],
                ];
            }
        }
        foreach ($preparadas as $dose) {
            if ($dose['data'] !== null) {
                $chaveVacina = (int) $dose['calendario']['vacina_id'];
                $datasPorVacina[$chaveVacina][] = [
                    'dose' => (int) $dose['calendario']['numero_dose'],
                    'data' => $dose['data'],
                    'rotulo' => $dose['rotulo'],
                ];
            }
        }
        foreach ($datasPorVacina as $dosesVacina) {
            usort($dosesVacina, function ($a, $b) { return $a['dose'] <=> $b['dose']; });
            for ($i = 1; $i < count($dosesVacina); $i++) {
                if ($dosesVacina[$i]['data'] < $dosesVacina[$i - 1]['data']) {
                    $avisos[] = $dosesVacina[$i]['rotulo'] . ': a ordem das datas é anterior à dose precedente.';
                }
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO vacinacoes
                (crianca_id, vacina_id, calendario_id, numero_dose, data_administracao,
                 administrado_por_id, origem, transcrita, transcrita_por_id, transcrita_em,
                 centro_origem, data_desconhecida, observacoes)
             VALUES (?, ?, ?, ?, ?, NULL, \'externa\', TRUE, ?, NOW(), ?, ?, ?)'
        );
        foreach ($preparadas as $dose) {
            $calendario = $dose['calendario'];
            if (existe_vacinacao_valida($pdo, $criancaId, $calendario['vacina_id'], $calendario['numero_dose'])) {
                throw new RuntimeException($dose['rotulo'] . ': já existe uma dose activa para esta criança.');
            }
            $stmt->execute([
                (int) $criancaId,
                (int) $calendario['vacina_id'],
                (int) $calendario['id'],
                (int) $calendario['numero_dose'],
                $dose['data'],
                (int) $utilizadorId,
                $centro !== '' ? $centro : null,
                $dose['desconhecida'] ? 1 : 0,
                'Transcrição de cartão',
            ]);
            $vacinacaoId = (int) $pdo->lastInsertId();
            reservar_dose_vacinacao(
                $pdo,
                $criancaId,
                $calendario['vacina_id'],
                $calendario['numero_dose'],
                $vacinacaoId
            );
            registrar_auditoria(
                $pdo,
                'vacinacoes',
                $vacinacaoId,
                'transcrever',
                'transcricao_cartao',
                null,
                json_encode([
                    'calendario_id' => (int) $calendario['id'],
                    'centro_origem' => $centro,
                    'data_desconhecida' => $dose['desconhecida'],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $utilizadorId
            );
        }
        $pdo->commit();
        return ['quantidade' => count($preparadas), 'avisos' => array_values(array_unique($avisos))];
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function validar_transcricao_dose(PDO $pdo, $vacinacaoId, array $entrada, $utilizadorId) {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT vc.*, c.data_nascimento, cv.rotulo_idade, v.nome AS vacina_nome,
                    va.id AS anulacao_id
             FROM vacinacoes vc
             INNER JOIN criancas c ON c.id = vc.crianca_id
             INNER JOIN vacinas v ON v.id = vc.vacina_id
             LEFT JOIN calendario_vacinal cv ON cv.id = vc.calendario_id
             LEFT JOIN vacinacao_anulacoes va ON va.vacinacao_id = vc.id
             WHERE vc.id = ? FOR UPDATE'
        );
        $stmt->execute([(int) $vacinacaoId]);
        $actual = $stmt->fetch();
        if (!$actual || !(bool) $actual['transcrita'] || $actual['validada_em'] !== null
            || !empty($actual['anulacao_id'])) {
            throw new RuntimeException('A dose não está pendente de validação.');
        }

        $valorDesconhecida = $entrada['data_desconhecida'] ?? '';
        if (!is_scalar($valorDesconhecida)) {
            throw new RuntimeException('A opção de data desconhecida é inválida.');
        }
        $desconhecida = (string) $valorDesconhecida === '1';
        $dataEnviada = is_string($entrada['data_administracao'] ?? null)
            ? trim($entrada['data_administracao'])
            : '';
        $data = $actual['data_administracao'];
        $novaDataDesconhecida = (bool) $actual['data_desconhecida'];
        if (array_key_exists('data_administracao', $entrada) || array_key_exists('data_desconhecida', $entrada)) {
            [$data, $avisosData] = transcricao_validar_data(
                $dataEnviada,
                $desconhecida,
                $actual['data_nascimento'],
                $actual['vacina_nome'] . ' — dose ' . (int) $actual['numero_dose']
            );
            $novaDataDesconhecida = $desconhecida;
        }

        $calendarioId = (int) $actual['calendario_id'];
        $numeroDose = (int) $actual['numero_dose'];
        if (isset($entrada['calendario_id']) && !is_scalar($entrada['calendario_id'])) {
            throw new RuntimeException('A dose seleccionada é inválida.');
        }
        if (isset($entrada['calendario_id']) && (string) $entrada['calendario_id'] !== '') {
            $stmt = $pdo->prepare(
                'SELECT numero_dose FROM calendario_vacinal
                 WHERE id = ? AND vacina_id = ? AND ativo = TRUE AND eliminado_em IS NULL'
            );
            $stmt->execute([(int) $entrada['calendario_id'], (int) $actual['vacina_id']]);
            $doseCalendario = $stmt->fetch();
            if (!$doseCalendario) throw new RuntimeException('A dose seleccionada não pertence a esta vacina ou já não está activa.');
            $numeroDose = (int) $doseCalendario['numero_dose'];
            $calendarioId = calendario_valido_vacinacao(
                $pdo,
                (int) $actual['vacina_id'],
                $numeroDose,
                (int) $entrada['calendario_id']
            );
            $stmt = $pdo->prepare('SELECT numero_dose, rotulo_idade, idade_minima_meses FROM calendario_vacinal WHERE id = ?');
            $stmt->execute([$calendarioId]);
            $calendario = $stmt->fetch();
            if (!$calendario) throw new RuntimeException('A dose seleccionada não existe no calendário.');
            $numeroDose = (int) $calendario['numero_dose'];
        }

        $alterouDose = $calendarioId !== (int) $actual['calendario_id']
            || $numeroDose !== (int) $actual['numero_dose'];
        $alterouData = $data !== $actual['data_administracao']
            || $novaDataDesconhecida !== (bool) $actual['data_desconhecida'];
        if ($alterouDose || $alterouData) {
            if (existe_vacinacao_valida($pdo, $actual['crianca_id'], $actual['vacina_id'], $numeroDose)) {
                $stmt = $pdo->prepare(
                    'SELECT id FROM vacinacoes
                     WHERE crianca_id = ? AND vacina_id = ? AND numero_dose = ? AND id <> ?
                       AND NOT EXISTS (SELECT 1 FROM vacinacao_anulacoes va WHERE va.vacinacao_id = vacinacoes.id)
                     LIMIT 1 FOR UPDATE'
                );
                $stmt->execute([$actual['crianca_id'], $actual['vacina_id'], $numeroDose, $actual['id']]);
                if ($stmt->fetch()) throw new RuntimeException('Já existe outra dose activa com esta vacina e número.');
            }
            $antes = [
                'calendario_id' => (int) $actual['calendario_id'],
                'numero_dose' => (int) $actual['numero_dose'],
                'data_administracao' => $actual['data_administracao'],
                'data_desconhecida' => (bool) $actual['data_desconhecida'],
            ];
            $depois = [
                'calendario_id' => $calendarioId,
                'numero_dose' => $numeroDose,
                'data_administracao' => $data,
                'data_desconhecida' => $novaDataDesconhecida,
            ];
            $stmt = $pdo->prepare(
                'UPDATE vacinacoes
                 SET calendario_id = ?, numero_dose = ?, data_administracao = ?, data_desconhecida = ?
                 WHERE id = ?'
            );
            $stmt->execute([$calendarioId, $numeroDose, $data, $novaDataDesconhecida ? 1 : 0, (int) $actual['id']]);
            if ($numeroDose !== (int) $actual['numero_dose']) {
                $stmt = $pdo->prepare(
                    'UPDATE vacinacao_doses_ativas
                     SET vacinacao_id = NULL, activa = FALSE
                     WHERE vacinacao_id = ?'
                );
                $stmt->execute([(int) $actual['id']]);
            }
            reservar_dose_vacinacao($pdo, $actual['crianca_id'], $actual['vacina_id'], $numeroDose, $actual['id']);
            registrar_auditoria(
                $pdo,
                'vacinacoes',
                $actual['id'],
                'corrigir_transcricao',
                'dados_dose',
                json_encode($antes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($depois, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $utilizadorId
            );
        }

        $avisos = [];
        if (isset($calendario) && $alterouData) {
            $avisoPrecoce = transcricao_aviso_data_precoce(
                $calendario,
                $actual['data_nascimento'],
                $data,
                $actual['vacina_nome'] . ' — ' . $calendario['rotulo_idade']
            );
            if ($avisoPrecoce !== null) $avisos[] = $avisoPrecoce;
        }
        $stmt = $pdo->prepare(
            'UPDATE vacinacoes SET validada_por_id = ?, validada_em = NOW() WHERE id = ? AND validada_em IS NULL'
        );
        $stmt->execute([(int) $utilizadorId, (int) $actual['id']]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('A dose já foi validada por outro utilizador.');
        registrar_auditoria($pdo, 'vacinacoes', $actual['id'], 'validar_transcricao', 'validacao', 'por_validar', 'validada', $utilizadorId);
        $pdo->commit();
        return ['avisos' => $avisos];
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function validar_todas_transcricoes(PDO $pdo, $criancaId, $utilizadorId) {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id FROM criancas WHERE id = ? AND ativo = TRUE AND eliminado_em IS NULL FOR UPDATE');
        $stmt->execute([(int) $criancaId]);
        if (!$stmt->fetch()) throw new RuntimeException('Criança não encontrada ou inativa.');
        $stmt = $pdo->prepare(
            'SELECT vc.id FROM vacinacoes vc
             WHERE vc.crianca_id = ? AND vc.transcrita = TRUE AND vc.validada_em IS NULL
               AND NOT EXISTS (SELECT 1 FROM vacinacao_anulacoes va WHERE va.vacinacao_id = vc.id)
             ORDER BY vc.id FOR UPDATE'
        );
        $stmt->execute([(int) $criancaId]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!$ids) throw new RuntimeException('Não existem doses pendentes de validação.');
        $actualiza = $pdo->prepare('UPDATE vacinacoes SET validada_por_id = ?, validada_em = NOW() WHERE id = ? AND validada_em IS NULL');
        foreach ($ids as $id) {
            $actualiza->execute([(int) $utilizadorId, (int) $id]);
            if ($actualiza->rowCount() !== 1) throw new RuntimeException('Não foi possível validar uma das doses.');
            registrar_auditoria($pdo, 'vacinacoes', $id, 'validar_transcricao', 'validacao', 'por_validar', 'validada', $utilizadorId);
        }
        $pdo->commit();
        return count($ids);
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function rejeitar_transcricao(PDO $pdo, $vacinacaoId, $motivo, $utilizadorId) {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT vc.id FROM vacinacoes vc
             LEFT JOIN vacinacao_anulacoes va ON va.vacinacao_id = vc.id
             WHERE vc.id = ? AND vc.transcrita = TRUE AND vc.validada_em IS NULL
               AND va.id IS NULL FOR UPDATE'
        );
        $stmt->execute([(int) $vacinacaoId]);
        if (!$stmt->fetch()) throw new RuntimeException('A dose não está pendente de validação.');
        anular_vacinacao_interna($pdo, $vacinacaoId, $motivo, $utilizadorId);
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}
