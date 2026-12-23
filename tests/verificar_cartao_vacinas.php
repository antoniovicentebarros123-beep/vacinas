<?php
/**
 * Testes da 2.ª via do cartão de vacinação com registos demo próprios.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';

$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtolower(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_cartao_' . $tag;
mkdir($pasta);
$pdo = conexao_teste_root();
$falhas = 0;
$total = 0;
$utilizadores = [];
$passwords = [];
$encarregadoId = 0;
$criancaId = 0;
$vacinacoes = [];
$cookies = [];

try {
    foreach (['enfermeiro', 'recepcao'] as $perfil) {
        $utilizador = 'teste.auto.cartao.' . $tag . '.' . $perfil;
        $password = bin2hex(random_bytes(16));
        $utilizadores[$perfil] = [
            'nome' => 'Demo Cartão ' . $tag . ' ' . $perfil,
            'utilizador' => $utilizador,
            'id' => criar_utilizador_teste($pdo, $utilizador, $perfil, $password),
        ];
        $passwords[$perfil] = $password;
        $cookies[$perfil] = $pasta . '/' . $perfil . '.txt';
    }

    $calendarios = $pdo->query(
        'SELECT c.id, c.vacina_id, c.numero_dose, v.nome AS vacina_nome
         FROM calendario_vacinal c
         INNER JOIN vacinas v ON v.id = c.vacina_id
         WHERE c.ativo = TRUE AND c.eliminado_em IS NULL
           AND v.ativo = TRUE AND v.eliminado_em IS NULL
         ORDER BY c.id'
    )->fetchAll(PDO::FETCH_ASSOC);
    $calendarioValido = $calendarios[0] ?? null;
    $calendarioAnulado = null;
    foreach ($calendarios as $calendario) {
        if ($calendario['vacina_id'] !== ($calendarioValido['vacina_id'] ?? null)) {
            $calendarioAnulado = $calendario;
            break;
        }
    }
    if (!$calendarioValido || !$calendarioAnulado) {
        throw new RuntimeException('São necessárias duas vacinas activas no calendário para os testes.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO encarregados (nome, parentesco, telefone, ativo)
         VALUES (?, ?, ?, TRUE)'
    );
    $stmt->execute(['Demo Encarregado Cartão ' . $tag, 'Responsável', '900000001']);
    $encarregadoId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        'INSERT INTO criancas
         (numero_processo, numero_cartao, nome, data_nascimento, sexo, encarregado_id, ativo)
         VALUES (?, ?, ?, ?, ?, ?, TRUE)'
    );
    $stmt->execute([
        'CARTAO-' . strtoupper($tag),
        'DEMO-CARTAO-' . strtoupper($tag),
        'Demo Criança Cartão ' . $tag,
        '2020-01-15',
        'F',
        $encarregadoId,
    ]);
    $criancaId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        "INSERT INTO vacinacoes
         (crianca_id, vacina_id, calendario_id, numero_dose, data_administracao,
          administrado_por_nome, origem)
         VALUES (?, ?, ?, ?, ?, ?, 'externa')"
    );
    $stmt->execute([
        $criancaId,
        $calendarioValido['vacina_id'],
        $calendarioValido['id'],
        $calendarioValido['numero_dose'],
        '2021-02-03',
        'Profissional Externo Cartão ' . $tag,
    ]);
    $vacinacoes[] = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        "INSERT INTO vacinacoes
         (crianca_id, vacina_id, calendario_id, numero_dose, data_administracao,
          administrado_por_id, origem)
         VALUES (?, ?, ?, ?, ?, ?, 'posto')"
    );
    $stmt->execute([
        $criancaId,
        $calendarioAnulado['vacina_id'],
        $calendarioAnulado['id'],
        $calendarioAnulado['numero_dose'],
        '2000-01-01',
        $utilizadores['enfermeiro']['id'],
    ]);
    $vacinacoes[] = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        'INSERT INTO vacinacao_anulacoes (vacinacao_id, motivo, utilizador_id)
         VALUES (?, ?, ?)'
    );
    $stmt->execute([
        $vacinacoes[1],
        'Anulação de demonstração ' . $tag,
        $utilizadores['enfermeiro']['id'],
    ]);

    foreach (['enfermeiro', 'recepcao'] as $perfil) {
        $login = login_http_teste(
            $base,
            $utilizadores[$perfil]['utilizador'],
            $passwords[$perfil],
            $cookies[$perfil]
        );
        verificar_teste($login['status'] === 302, "login demo {$perfil}", $falhas, $total);
    }

    $urlCartao = $base . '/cartao_vacinas.php?id=' . $criancaId;
    $pagina = pedido_http_teste($urlCartao, $cookies['enfermeiro']);
    verificar_teste(
        $pagina['status'] === 200
            && strpos($pagina['corpo'], 'Externa') !== false
            && strpos($pagina['corpo'], 'Profissional Externo Cartão ' . $tag) !== false,
        'o cartão identifica a dose externa e o profissional',
        $falhas,
        $total
    );
    verificar_teste(
        strpos($pagina['corpo'], '2000-01-01') === false
            && strpos($pagina['corpo'], '01/01/2000') === false,
        'o cartão exclui a data da dose anulada',
        $falhas,
        $total
    );
    verificar_teste(
        strpos($pagina['corpo'], 'Por fazer') !== false
            && strpos($pagina['corpo'], 'Data prevista / administração') !== false,
        'o cartão identifica doses por fazer e a data prevista',
        $falhas,
        $total
    );

    $csrf = csrf_do_html($pagina['corpo']);
    $respostaImprimir = pedido_http_teste($urlCartao, $cookies['enfermeiro'], [
        'csrf_token' => $csrf,
        'formato' => 'A4',
    ]);
    verificar_teste(
        $respostaImprimir['status'] === 200
            && strpos($respostaImprimir['corpo'], '2.ª VIA') !== false
            && strpos($respostaImprimir['corpo'], 'data-imprimir-automatico="true"') !== false
            && strpos($respostaImprimir['corpo'], 'data-formato-impressao="A4"') !== false,
        'a impressão autorizada prepara a 2.ª via em A4',
        $falhas,
        $total
    );
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM auditoria
         WHERE entidade = 'cartoes_vacinacao' AND entidade_id = ?
           AND acao = 'imprimir_segunda_via' AND campo = 'formato'
           AND valor_novo = 'A4' AND utilizador_id = ?"
    );
    $stmt->execute([$criancaId, $utilizadores['enfermeiro']['id']]);
    verificar_teste(
        (int) $stmt->fetchColumn() === 1,
        'a emissão fica registada na auditoria com autor e formato',
        $falhas,
        $total
    );

    $paginaRecepcao = pedido_http_teste($urlCartao, $cookies['recepcao']);
    $postRecepcao = pedido_http_teste($urlCartao, $cookies['recepcao'], [
        'csrf_token' => csrf_do_html($paginaRecepcao['corpo']),
        'formato' => 'A5',
    ]);
    verificar_teste(
        $postRecepcao['status'] === 403,
        'a recepção não pode imprimir a 2.ª via por POST',
        $falhas,
        $total
    );

} catch (Throwable $erro) {
    fwrite(STDERR, 'ERRO: ' . $erro->getMessage() . "\n");
    $falhas++;
} finally {
    if ($vacinacoes) {
        $placeholders = implode(',', array_fill(0, count($vacinacoes), '?'));
        $stmt = $pdo->prepare("DELETE FROM vacinacao_anulacoes WHERE vacinacao_id IN ({$placeholders})");
        $stmt->execute($vacinacoes);
        $stmt = $pdo->prepare("DELETE FROM vacinacoes WHERE id IN ({$placeholders})");
        $stmt->execute($vacinacoes);
    }
    if ($criancaId > 0) {
        $stmt = $pdo->prepare("DELETE FROM auditoria WHERE entidade = 'cartoes_vacinacao' AND entidade_id = ?");
        $stmt->execute([$criancaId]);
        $stmt = $pdo->prepare('DELETE FROM criancas WHERE id = ?');
        $stmt->execute([$criancaId]);
    }
    if ($encarregadoId > 0) {
        $stmt = $pdo->prepare('DELETE FROM encarregados WHERE id = ?');
        $stmt->execute([$encarregadoId]);
    }
    foreach ($utilizadores as $utilizador) {
        limpar_utilizador_teste($pdo, $utilizador['id'], $utilizador['utilizador']);
    }
    foreach (glob($pasta . '/*') ?: [] as $ficheiro) {
        unlink($ficheiro);
    }
    rmdir($pasta);
}

echo "{$total} verificações, {$falhas} falhas.\n";
exit($falhas === 0 ? 0 : 1);
