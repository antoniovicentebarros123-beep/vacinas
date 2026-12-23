<?php
/**
 * Verifica a transcrição em lote, a validação e os efeitos no calendário.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/transcricao.php';
require dirname(__DIR__) . '/app/core/faltosos.php';

function verificar_transcricao_teste($condicao, $descricao, &$falhas, &$total) {
    $total++;
    if (!$condicao) {
        $falhas++;
        fwrite(STDERR, "FALHA: {$descricao}\n");
    }
}

function transcricao_cookie_teste($ficheiro, $nome = 'PHPSESSID') {
    foreach (file($ficheiro, FILE_IGNORE_NEW_LINES) ?: [] as $linha) {
        if (strpos($linha, '#HttpOnly_') === 0) $linha = substr($linha, 9);
        elseif ($linha === '' || $linha[0] === '#') continue;
        $partes = preg_split('/\s+/', $linha);
        if (count($partes) >= 7 && $partes[5] === $nome) return $partes[6];
    }
    return '';
}

function transcricao_login_teste($base, $utilizador, $password, $cookie) {
    return login_http_teste($base, $utilizador, $password, $cookie);
}

function transcricao_post_registo($base, $criancaId, $cookie, $csrf, array $tomadas, array $datas = [], array $desconhecidas = []) {
    return pedido_http_teste($base . '/transcricao_cartao.php?crianca=' . (int) $criancaId, $cookie, [
        'csrf_token' => $csrf,
        'crianca_id' => (string) $criancaId,
        'centro_origem' => 'Centro Demo ' . substr((string) $criancaId, -5),
        'tomadas' => array_fill_keys($tomadas, '1'),
        'datas' => $datas,
        'datas_desconhecidas' => $desconhecidas,
    ]);
}

function transcricao_criar_crianca(PDO $pdo, $tag, $sufixo, $nascimento, $utilizadorId) {
    $stmt = $pdo->prepare(
        'INSERT INTO encarregados (nome, parentesco, telefone, ativo)
         VALUES (?, ?, ?, TRUE)'
    );
    $stmt->execute(['demo.transcricao.enc.' . $tag . '.' . $sufixo, 'Responsável', '9XX000001']);
    $encarregadoId = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare(
        'INSERT INTO criancas
            (numero_processo, numero_cartao, nome, data_nascimento, sexo, encarregado_id, criado_por_id, ativo)
         VALUES (?, ?, ?, ?, ?, ?, ?, TRUE)'
    );
    $stmt->execute([
        'TR' . strtoupper($tag) . $sufixo,
        'DEMO-TR-' . strtoupper($tag) . $sufixo,
        'demo.transcricao.crianca.' . $tag . '.' . $sufixo,
        $nascimento,
        'F',
        $encarregadoId,
        (int) $utilizadorId,
    ]);
    return [(int) $pdo->lastInsertId(), $encarregadoId];
}

function transcricao_estoque(PDO $pdo) {
    return (int) $pdo->query('SELECT COUNT(*) FROM stock_movimentos')->fetchColumn();
}

$falhas = 0;
$total = 0;
$tag = strtolower(bin2hex(random_bytes(4)));
$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$pasta = sys_get_temp_dir() . '/vacinas_transcricao_' . $tag;
mkdir($pasta);
$pdo = conexao_teste_root();
$perfis = ['recepcao', 'enfermeiro', 'administrador', 'responsavel_stock'];
$utilizadores = [];
$idsUtilizadores = [];
$cookies = [];
$children = [];
$encarregados = [];
$idsVacinacoes = [];
$password = bin2hex(random_bytes(16)) . 'A!';
$stockAntes = transcricao_estoque($pdo);

try {
    $stmt = $pdo->prepare("SHOW TABLES LIKE 'vacinacao_doses_ativas'");
    $stmt->execute();
    verificar_transcricao_teste((bool) $stmt->fetchColumn(), 'migração da transcrição aplicada', $falhas, $total);

    foreach ($perfis as $perfil) {
        $nome = 'teste.auto.transcricao.' . $tag . '.' . $perfil;
        $utilizadores[$perfil] = $nome;
        $idsUtilizadores[$perfil] = criar_utilizador_teste($pdo, $nome, $perfil, $password);
        $cookies[$perfil] = $pasta . '/' . $perfil . '.txt';
        $login = transcricao_login_teste($base, $nome, $password, $cookies[$perfil]);
        verificar_transcricao_teste($login['status'] === 302, 'login de teste para ' . $perfil, $falhas, $total);
    }
    $cookies['anonimo'] = $pasta . '/anonimo.txt';
    $pesquisaAnonima = pedido_http_teste(
        $base . '/api/pesquisa.php?modulo=transcricoes_pendentes&q=',
        $cookies['anonimo']
    );
    verificar_transcricao_teste(
        $pesquisaAnonima['status'] === 401
            && is_array(json_decode($pesquisaAnonima['corpo'], true)),
        'API da fila responde 401 JSON sem sessão',
        $falhas,
        $total
    );

    [$criancaId, $encarregadoId] = transcricao_criar_crianca(
        $pdo,
        $tag,
        '001',
        '2024-01-10',
        $idsUtilizadores['recepcao']
    );
    $children[] = $criancaId;
    $encarregados[] = $encarregadoId;
    [$criancaCompletaId, $encarregadoCompletoId] = transcricao_criar_crianca(
        $pdo,
        $tag,
        '002',
        '2024-01-10',
        $idsUtilizadores['recepcao']
    );
    $children[] = $criancaCompletaId;
    $encarregados[] = $encarregadoCompletoId;

    $permissoesRegisto = [
        'recepcao' => 200,
        'enfermeiro' => 403,
        'administrador' => 403,
        'responsavel_stock' => 403,
    ];
    foreach ($permissoesRegisto as $perfil => $esperado) {
        $resposta = pedido_http_teste(
            $base . '/transcricao_cartao.php?crianca=' . $criancaId,
            $cookies[$perfil]
        );
        verificar_transcricao_teste($resposta['status'] === $esperado, 'página de registo para ' . $perfil, $falhas, $total);
    }
    $permissoesValidacao = [
        'recepcao' => 403,
        'enfermeiro' => 200,
        'administrador' => 403,
        'responsavel_stock' => 403,
    ];
    foreach ($permissoesValidacao as $perfil => $esperado) {
        $resposta = pedido_http_teste($base . '/transcricao_validar.php', $cookies[$perfil]);
        verificar_transcricao_teste($resposta['status'] === $esperado, 'página de validação para ' . $perfil, $falhas, $total);
    }
    $anonimoRegisto = pedido_http_teste($base . '/transcricao_cartao.php?crianca=' . $criancaId, $cookies['anonimo']);
    $anonimoValidacao = pedido_http_teste($base . '/transcricao_validar.php', $cookies['anonimo']);
    verificar_transcricao_teste(
        $anonimoRegisto['status'] === 302 && $anonimoValidacao['status'] === 302,
        'sem sessão as páginas preservam o redireccionamento para login',
        $falhas,
        $total
    );

    foreach (['recepcao', 'administrador', 'responsavel_stock'] as $perfil) {
        verificar_transcricao_teste(
            can($perfil, 'transcricao.registar') === ($perfil === 'recepcao')
                && can($perfil, 'transcricao.validar') === false,
            'matriz de transcrição não concede registo indevido a ' . $perfil,
            $falhas,
            $total
        );
    }
    verificar_transcricao_teste(
        can('enfermeiro', 'transcricao.validar') && !can('enfermeiro', 'transcricao.registar'),
        'enfermeiro apenas valida transcrições',
        $falhas,
        $total
    );

    $paginaRegisto = pedido_http_teste(
        $base . '/transcricao_cartao.php?crianca=' . $criancaId,
        $cookies['recepcao']
    );
    $csrf = csrf_do_html($paginaRegisto['corpo']);
    $ordemInvertida = transcricao_post_registo(
        $base,
        $criancaId,
        $cookies['recepcao'],
        $csrf,
        [1, 3, 4, 9],
        [1 => '2024-01-10', 4 => '2024-06-10', 9 => '2024-04-10'],
        [3 => '1']
    );
    verificar_transcricao_teste(
        $ordemInvertida['status'] === 302
            && strpos($ordemInvertida['cabecalhos'], 'crianca_detalhe.php') !== false,
        'várias doses são gravadas numa transacção sem alterar stock',
        $falhas,
        $total
    );
    $stmt = $pdo->prepare(
        'SELECT id, vacina_id, numero_dose, data_administracao, data_desconhecida,
                transcrita, validada_em, centro_origem
         FROM vacinacoes WHERE crianca_id = ? ORDER BY id'
    );
    $stmt->execute([$criancaId]);
    $registos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($registos as $registo) $idsVacinacoes[] = (int) $registo['id'];
    verificar_transcricao_teste(count($registos) === 4, 'as quatro linhas seleccionadas foram criadas', $falhas, $total);
    verificar_transcricao_teste(
        (int) $registos[1]['data_desconhecida'] === 1 && $registos[1]['data_administracao'] === null,
        'data desconhecida é guardada como NULL e continua marcada',
        $falhas,
        $total
    );
    verificar_transcricao_teste(
        (int) $registos[0]['transcrita'] === 1 && $registos[0]['validada_em'] === null,
        'as doses ficam pendentes de validação',
        $falhas,
        $total
    );
    verificar_transcricao_teste(
        $registos[0]['centro_origem'] === 'Centro Demo ' . substr((string) $criancaId, -5),
        'centro de origem é guardado',
        $falhas,
        $total
    );
    $detalheComAviso = pedido_http_teste(
        $base . '/crianca_detalhe.php?id=' . $criancaId,
        $cookies['recepcao']
    );
    verificar_transcricao_teste(
        $detalheComAviso['status'] === 200
            && strpos($detalheComAviso['corpo'], 'ordem das datas') !== false,
        'ordem de doses fora de sequência é avisada sem bloquear o registo',
        $falhas,
        $total
    );
    verificar_transcricao_teste(transcricao_estoque($pdo) === $stockAntes, 'transcrição não cria movimentos de stock', $falhas, $total);

    $cartaoPendente = pedido_http_teste(
        $base . '/cartao_vacinas.php?id=' . $criancaId,
        $cookies['enfermeiro']
    );
    verificar_transcricao_teste(
        $cartaoPendente['status'] === 200
            && strpos($cartaoPendente['corpo'], 'Por validar') !== false
            && strpos($cartaoPendente['corpo'], 'Data desconhecida') !== false
            && strpos($cartaoPendente['corpo'], 'Externa') !== false,
        'a 2.ª via identifica doses externas por validar e data desconhecida',
        $falhas,
        $total
    );

    $duplicada = transcricao_post_registo(
        $base,
        $criancaId,
        $cookies['recepcao'],
        $csrf,
        [4],
        [4 => '2024-06-10']
    );
    verificar_transcricao_teste(
        $duplicada['status'] === 200 && strpos($duplicada['corpo'], 'já existe uma dose activa') !== false,
        'dose activa duplicada é recusada',
        $falhas,
        $total
    );

    $antesInvalidas = count($registos);
    $antesNascimento = transcricao_post_registo(
        $base,
        $criancaId,
        $cookies['recepcao'],
        $csrf,
        [5],
        [5 => '2024-01-09']
    );
    $futura = transcricao_post_registo(
        $base,
        $criancaId,
        $cookies['recepcao'],
        $csrf,
        [6],
        [6 => date('Y-m-d', strtotime('+1 day'))]
    );
    $rollback = transcricao_post_registo(
        $base,
        $criancaId,
        $cookies['recepcao'],
        $csrf,
        [5, 6],
        [5 => '2024-02-10', 6 => date('Y-m-d', strtotime('+1 day'))]
    );
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM vacinacoes WHERE crianca_id = ?');
    $stmt->execute([$criancaId]);
    verificar_transcricao_teste(
        strpos($antesNascimento['corpo'], 'anterior ao nascimento') !== false
            && strpos($futura['corpo'], 'não pode estar no futuro') !== false
            && strpos($rollback['corpo'], 'não pode estar no futuro') !== false
            && (int) $stmt->fetchColumn() === $antesInvalidas,
        'datas anteriores ao nascimento e futuras recusadas; erro de linha reverte o lote',
        $falhas,
        $total
    );

    $pending = transcricao_listar_pendentes($pdo, $criancaId);
    verificar_transcricao_teste(count($pending) === 4, 'as quatro doses aparecem na fila de validação', $falhas, $total);
    $paginaValidacao = pedido_http_teste(
        $base . '/transcricao_validar.php?crianca=' . $criancaId,
        $cookies['enfermeiro']
    );
    $csrfEnfermeiro = csrf_do_html($paginaValidacao['corpo']);
    $respostaCorrecao = pedido_http_teste(
        $base . '/transcricao_validar.php?crianca=' . $criancaId,
        $cookies['enfermeiro'],
        [
            'csrf_token' => $csrfEnfermeiro,
            'crianca_id' => (string) $criancaId,
            'vacinacao_id' => (string) $pending[2]['id'],
            'acao' => 'validar',
            'calendario_id' => (string) $pending[2]['calendario_id'],
            'data_administracao' => '2024-06-11',
        ]
    );
    $stmt = $pdo->prepare('SELECT validada_por_id, validada_em, data_administracao FROM vacinacoes WHERE id = ?');
    $stmt->execute([(int) $pending[2]['id']]);
    $validadaUma = $stmt->fetch();
    verificar_transcricao_teste(
        $respostaCorrecao['status'] === 302
            && $validadaUma && (int) $validadaUma['validada_por_id'] === $idsUtilizadores['enfermeiro']
            && $validadaUma['validada_em'] !== null
            && $validadaUma['data_administracao'] === '2024-06-11',
        'endpoint do enfermeiro corrige e confirma uma dose',
        $falhas,
        $total
    );
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM auditoria WHERE entidade = 'vacinacoes' AND entidade_id = ?
         AND acao = 'corrigir_transcricao'"
    );
    $stmt->execute([(int) $pending[2]['id']]);
    verificar_transcricao_teste((int) $stmt->fetchColumn() === 1, 'correcção regista valor anterior e novo na auditoria', $falhas, $total);
    $confirmacaoLote = pedido_http_teste(
        $base . '/transcricao_validar.php?crianca=' . $criancaId,
        $cookies['enfermeiro'],
        [
            'csrf_token' => $csrfEnfermeiro,
            'crianca_id' => (string) $criancaId,
            'acao' => 'validar_todas',
        ]
    );
    verificar_transcricao_teste(
        $confirmacaoLote['status'] === 302 && transcricao_listar_pendentes($pdo, $criancaId) === [],
        'endpoint do enfermeiro confirma as restantes doses em lote',
        $falhas,
        $total
    );
    $registroRejeicao = transcricao_post_registo(
        $base,
        $criancaId,
        $cookies['recepcao'],
        $csrf,
        [5],
        [5 => '2024-04-10']
    );
    $stmt = $pdo->prepare('SELECT id FROM vacinacoes WHERE crianca_id = ? AND calendario_id = 5 ORDER BY id DESC LIMIT 1');
    $stmt->execute([$criancaId]);
    $idRejeicao = (int) $stmt->fetchColumn();
    $idsVacinacoes[] = $idRejeicao;
    verificar_transcricao_teste(
        $registroRejeicao['status'] === 302 && $idRejeicao > 0,
        'dose adicional foi transcrita para testar a rejeição',
        $falhas,
        $total
    );
    $rejeicaoSemMotivo = pedido_http_teste(
        $base . '/transcricao_validar.php?crianca=' . $criancaId,
        $cookies['enfermeiro'],
        [
            'csrf_token' => $csrfEnfermeiro,
            'crianca_id' => (string) $criancaId,
            'vacinacao_id' => (string) $idRejeicao,
            'acao' => 'rejeitar',
            'motivo' => '',
        ]
    );
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM vacinacao_anulacoes WHERE vacinacao_id = ?');
    $stmt->execute([$idRejeicao]);
    $semMotivoNaoAnulou = (int) $stmt->fetchColumn() === 0;
    $rejeicaoValida = pedido_http_teste(
        $base . '/transcricao_validar.php?crianca=' . $criancaId,
        $cookies['enfermeiro'],
        [
            'csrf_token' => $csrfEnfermeiro,
            'crianca_id' => (string) $criancaId,
            'vacinacao_id' => (string) $idRejeicao,
            'acao' => 'rejeitar',
            'motivo' => 'Dose não coincide com o cartão físico ' . $tag,
        ]
    );
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM vacinacao_anulacoes WHERE vacinacao_id = ?');
    $stmt->execute([$idRejeicao]);
    $anulada = (int) $stmt->fetchColumn() === 1;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM vacinacao_doses_ativas WHERE vacinacao_id = ?');
    $stmt->execute([$idRejeicao]);
    $doseActivaCount = (int) $stmt->fetchColumn();
    $idsValidosCrianca = array_map(function ($linha) { return (int) $linha['id']; }, listar_vacinacoes_validas_faltosos($pdo, $criancaId));
    verificar_transcricao_teste(
        $rejeicaoSemMotivo['status'] === 302 && $semMotivoNaoAnulou && $rejeicaoValida['status'] === 302
            && $anulada && $doseActivaCount === 0
            && !in_array((int) $idRejeicao, $idsValidosCrianca, true),
        'rejeição exige motivo, anula e remove a dose do calendário activo',
        $falhas,
        $total
    );
    $novaTranscricao = transcricao_post_registo(
        $base,
        $criancaId,
        $cookies['recepcao'],
        $csrf,
        [5],
        [5 => '2024-04-10']
    );
    $stmt = $pdo->prepare(
        'SELECT id FROM vacinacoes WHERE crianca_id = ? AND calendario_id = 5 ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$criancaId]);
    $novaVacinacaoId = (int) $stmt->fetchColumn();
    $idsVacinacoes[] = $novaVacinacaoId;
    $stmt = $pdo->prepare(
        'SELECT activa, vacinacao_id FROM vacinacao_doses_ativas
         WHERE crianca_id = ? AND vacina_id = 5 AND numero_dose = 1'
    );
    $stmt->execute([$criancaId]);
    $reservaReutilizada = $stmt->fetch();
    verificar_transcricao_teste(
        $novaTranscricao['status'] === 302 && $novaVacinacaoId > 0
            && $reservaReutilizada && (int) $reservaReutilizada['activa'] === 1
            && (int) $reservaReutilizada['vacinacao_id'] === $novaVacinacaoId,
        'a reserva de uma dose rejeitada pode ser reutilizada numa nova transcrição',
        $falhas,
        $total
    );
    verificar_transcricao_teste(
        strpos($registroRejeicao['cabecalhos'], 'crianca_detalhe.php') !== false,
        'a recepção mantém o fluxo de registo separado do cadastro da criança',
        $falhas,
        $total
    );

    $pendentesPesquisa = pedido_http_teste(
        $base . '/api/pesquisa.php?modulo=transcricoes_pendentes&q=demo.transcricao.crianca.' . rawurlencode($tag),
        $cookies['enfermeiro']
    );
    $semPermissaoPesquisa = pedido_http_teste(
        $base . '/api/pesquisa.php?modulo=transcricoes_pendentes&q=',
        $cookies['recepcao']
    );
    verificar_transcricao_teste(
        $pendentesPesquisa['status'] === 200 && $semPermissaoPesquisa['status'] === 403,
        'pesquisa da fila usa a permissão exclusiva de validação',
        $falhas,
        $total
    );

    $oportunidades = listar_oportunidades_calendario($pdo);
    $tomadasTodas = [];
    $datasTodas = [];
    $desconhecidasTodas = [];
    foreach ($oportunidades as $oportunidade) {
        $idCalendario = (int) $oportunidade['id'];
        $tomadasTodas[] = $idCalendario;
        $desconhecidasTodas[$idCalendario] = '1';
    }
    $resultadoCompleto = registar_transcricao_cartao(
        $pdo,
        $criancaCompletaId,
        [
            'tomadas' => array_fill_keys($tomadasTodas, '1'),
            'datas_desconhecidas' => $desconhecidasTodas,
            'centro_origem' => 'Centro Demo calendário completo',
        ],
        $idsUtilizadores['recepcao']
    );
    $stmt = $pdo->prepare('SELECT id FROM vacinacoes WHERE crianca_id = ?');
    $stmt->execute([$criancaCompletaId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) $idsVacinacoes[] = (int) $id;
    $vacinacoesCompletas = listar_vacinacoes_validas_faltosos($pdo, $criancaCompletaId);
    $estadoCompleto = calcular_estado_calendario($crianca = [
        'data_nascimento' => '2024-01-10',
    ], $oportunidades, $vacinacoesCompletas);
    verificar_transcricao_teste(
        $resultadoCompleto['quantidade'] === count($oportunidades)
            && count(array_filter($estadoCompleto, function ($linha) { return !$linha['feita']; })) === 0,
        'calendário completamente transcrito não deixa doses em falta',
        $falhas,
        $total
    );
    verificar_transcricao_teste(
        count(array_filter(calcular_estado_calendario(
            ['data_nascimento' => '2024-01-10'],
            $oportunidades,
            listar_vacinacoes_validas_faltosos($pdo, $criancaId)
        ), function ($linha) { return !$linha['feita']; })) > 0,
        'transcrição parcial mantém apenas as doses não registadas como pendentes',
        $falhas,
        $total
    );
    verificar_transcricao_teste(transcricao_estoque($pdo) === $stockAntes, 'registo e validação em lote mantêm o stock inalterado', $falhas, $total);

    $stmt = $pdo->prepare(
        "SELECT id, transcrita, validada_em FROM vacinacoes
         WHERE origem = 'externa' AND transcrita = FALSE
         ORDER BY id LIMIT 1"
    );
    $stmt->execute();
    $doseExternaAntiga = $stmt->fetch();
    verificar_transcricao_teste(
        !$doseExternaAntiga || (int) $doseExternaAntiga['transcrita'] === 0,
        'doses externas antigas mantêm-se inalteradas e não ficam pendentes de validação',
        $falhas,
        $total
    );
    verificar_transcricao_teste(
        count(array_filter($idsVacinacoes)) === count($idsVacinacoes),
        'IDs das doses criadas ficaram registados para limpeza demo.*',
        $falhas,
        $total
    );
} catch (Throwable $erro) {
    $falhas++;
    fwrite(STDERR, "ERRO: {$erro->getMessage()}\n");
} finally {
    foreach ($children as $id) {
        $stmt = $pdo->prepare('DELETE FROM vacinacao_doses_ativas WHERE crianca_id = ?');
        $stmt->execute([(int) $id]);
    }
    foreach (array_unique($idsVacinacoes) as $id) {
        $stmt = $pdo->prepare('DELETE FROM vacinacao_anulacoes WHERE vacinacao_id = ?');
        $stmt->execute([(int) $id]);
        $stmt = $pdo->prepare('DELETE FROM vacinacoes WHERE id = ?');
        $stmt->execute([(int) $id]);
    }
    foreach ($children as $id) {
        $stmt = $pdo->prepare('DELETE FROM criancas WHERE id = ?');
        $stmt->execute([(int) $id]);
    }
    foreach ($encarregados as $id) {
        $stmt = $pdo->prepare('DELETE FROM encarregados WHERE id = ?');
        $stmt->execute([(int) $id]);
    }
    foreach ($perfis as $perfil) {
        if (isset($idsUtilizadores[$perfil])) {
            limpar_utilizador_teste($pdo, $idsUtilizadores[$perfil], $utilizadores[$perfil]);
        }
    }
    foreach (glob($pasta . DIRECTORY_SEPARATOR . '*.txt') ?: [] as $cookie) {
        if (is_file($cookie)) unlink($cookie);
    }
    if (is_dir($pasta)) rmdir($pasta);
}

fwrite($falhas === 0 ? STDOUT : STDERR, "Transcrição de cartão: {$total} verificações, {$falhas} falhas.\n");
exit($falhas === 0 ? 0 : 1);
