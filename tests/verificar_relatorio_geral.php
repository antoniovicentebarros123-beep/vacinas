<?php
/**
 * Testes do relatório geral administrativo e da exportação CSV.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/relatorio_geral.php';

$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtolower(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_relatorio_geral_' . $tag;
mkdir($pasta);
$pdo = conexao_teste_root();
$falhas = 0;
$total = 0;
$utilizadores = [];
$passwords = [];
$cookies = [];
$encarregadoId = 0;
$criancaId = 0;

try {
    foreach (['administrador', 'enfermeiro'] as $perfil) {
        $utilizador = 'teste.auto.relgeral.' . $tag . '.' . $perfil;
        $password = bin2hex(random_bytes(16));
        $utilizadores[$perfil] = [
            'id' => criar_utilizador_teste($pdo, $utilizador, $perfil, $password),
            'utilizador' => $utilizador,
        ];
        $passwords[$perfil] = $password;
        $cookies[$perfil] = $pasta . '/' . $perfil . '.txt';
    }

    $stmt = $pdo->prepare(
        'INSERT INTO encarregados (nome, parentesco, telefone, ativo)
         VALUES (?, ?, ?, TRUE)'
    );
    $stmt->execute(['Demo Encarregado Relatório ' . $tag, 'Responsável', '900000001']);
    $encarregadoId = (int) $pdo->lastInsertId();

    $processo = 'RELGERAL-' . strtoupper($tag);
    $stmt = $pdo->prepare(
        'INSERT INTO criancas
         (numero_processo, numero_cartao, nome, data_nascimento, sexo, encarregado_id, ativo)
         VALUES (?, ?, ?, ?, ?, ?, TRUE)'
    );
    $stmt->execute([
        $processo,
        'DEMO-RELGERAL-' . strtoupper($tag),
        'Demo Criança Relatório ' . $tag,
        '2020-05-10',
        'M',
        $encarregadoId,
    ]);
    $criancaId = (int) $pdo->lastInsertId();

    foreach ($utilizadores as $perfil => $dados) {
        $login = login_http_teste($base, $dados['utilizador'], $passwords[$perfil], $cookies[$perfil]);
        verificar_teste($login['status'] === 302, "login demo {$perfil}", $falhas, $total);
    }

    foreach (['administrador', 'enfermeiro', 'recepcao', 'responsavel_stock'] as $perfil) {
        $esperado = $perfil === 'administrador';
        verificar_teste(
            can($perfil, 'relatorio.gerar') === $esperado
                && can($perfil, 'relatorio.exportar_csv.geral') === $esperado
                && !isset(PERMISSOES_RESERVADAS['relatorio.gerar'])
                && !isset(PERMISSOES_RESERVADAS['relatorio.exportar_csv.geral']),
            "permissões gerais activas apenas para {$perfil}",
            $falhas,
            $total
        );
    }

    $paginaAdmin = pedido_http_teste($base . '/relatorio_geral.php', $cookies['administrador']);
    verificar_teste(
        $paginaAdmin['status'] === 200
            && strpos($paginaAdmin['corpo'], 'Este relatório pode conter dados pessoais de crianças') !== false
            && strpos($paginaAdmin['corpo'], 'name="csrf_token"') !== false,
        'a página administrativa mostra aviso pessoal e token CSRF',
        $falhas,
        $total
    );
    $csrf = csrf_do_html($paginaAdmin['corpo']);
    $hoje = date('Y-m-d');
    $dadosRelatorio = [
        'csrf_token' => $csrf,
        'data_inicio' => $hoje,
        'data_fim' => $hoje,
        'seccoes' => ['criancas'],
        'formato' => 'ecra',
    ];
    $relatorio = pedido_http_teste($base . '/relatorio_geral.php', $cookies['administrador'], $dadosRelatorio);
    verificar_teste(
        $relatorio['status'] === 200
            && strpos($relatorio['corpo'], $processo) !== false
            && strpos($relatorio['corpo'], 'Demo Criança Relatório ' . $tag) === false,
        'o relatório apresenta o processo no período sem expor o nome da criança',
        $falhas,
        $total
    );

    $periodoVazio = $dadosRelatorio;
    $periodoVazio['data_inicio'] = '2000-01-01';
    $periodoVazio['data_fim'] = '2000-01-31';
    $relatorioAntigo = pedido_http_teste($base . '/relatorio_geral.php', $cookies['administrador'], $periodoVazio);
    verificar_teste(
        $relatorioAntigo['status'] === 200
            && strpos($relatorioAntigo['corpo'], $processo) === false
            && strpos($relatorioAntigo['corpo'], 'Nenhum registo encontrado neste período.') !== false,
        'o filtro de período exclui registos fora do intervalo',
        $falhas,
        $total
    );

    $pedidoImpressao = $dadosRelatorio;
    $pedidoImpressao['formato'] = 'impressao';
    $impressao = pedido_http_teste($base . '/relatorio_geral.php', $cookies['administrador'], $pedidoImpressao);
    verificar_teste(
        $impressao['status'] === 200
            && strpos($impressao['corpo'], 'data-imprimir-relatorio="true"') !== false,
        'a impressão prepara o relatório e inicia a impressão',
        $falhas,
        $total
    );

    $csvDados = $dadosRelatorio;
    $csvDados['formato'] = 'CSV';
    $csv = pedido_http_teste($base . '/relatorio_geral.csv.php', $cookies['administrador'], $csvDados);
    verificar_teste(
        $csv['status'] === 200
            && substr($csv['corpo'], 0, 3) === "\xEF\xBB\xBF"
            && strpos($csv['corpo'], ';') !== false
            && strpos($csv['corpo'], $processo) !== false
            && stripos($csv['cabecalhos'], 'no-store') !== false,
        'o CSV é UTF-8 com BOM, separador ponto-e-vírgula e sem cache',
        $falhas,
        $total
    );

    $stmtAuditoria = $pdo->prepare(
        "SELECT acao, valor_novo FROM auditoria
         WHERE entidade = 'relatorio_geral' AND entidade_id = 0 AND utilizador_id = ?
         ORDER BY id"
    );
    $stmtAuditoria->execute([$utilizadores['administrador']['id']]);
    $auditorias = $stmtAuditoria->fetchAll(PDO::FETCH_ASSOC);
    $auditoriaValida = count($auditorias) === 4;
    $formatos = [];
    foreach ($auditorias as $indice => $auditoria) {
        $detalhes = json_decode($auditoria['valor_novo'], true);
        $formatos[] = is_array($detalhes) ? ($detalhes['formato'] ?? '') : '';
        $inicioEsperado = $indice === 1 ? '2000-01-01' : $hoje;
        $fimEsperado = $indice === 1 ? '2000-01-31' : $hoje;
        $auditoriaValida = $auditoriaValida
            && is_array($detalhes)
            && ($detalhes['periodo']['inicio'] ?? '') === $inicioEsperado
            && ($detalhes['periodo']['fim'] ?? '') === $fimEsperado
            && ($detalhes['seccoes'] ?? []) === ['criancas'];
    }
    $auditoriaFinalValida = $auditoriaValida
        && $formatos === ['ecra', 'ecra', 'impressao', 'CSV']
        && array_column($auditorias, 'acao') === ['gerar', 'gerar', 'imprimir', 'exportar'];
    verificar_teste(
        $auditoriaFinalValida,
        'geração, impressão e exportação registam período, secções, formato e autor',
        $falhas,
        $total
    );

    $paginaEnfermeiro = pedido_http_teste($base . '/relatorio_geral.php', $cookies['enfermeiro']);
    $csvEnfermeiro = pedido_http_teste($base . '/relatorio_geral.csv.php', $cookies['enfermeiro'], [
        'formato' => 'CSV',
    ]);
    verificar_teste(
        $paginaEnfermeiro['status'] === 403 && $csvEnfermeiro['status'] === 403,
        'página e exportação devolvem 403 a não-administrador',
        $falhas,
        $total
    );

    echo "{$total} verificações, {$falhas} falhas.\n";
} catch (Throwable $erro) {
    fwrite(STDERR, 'ERRO: ' . $erro->getMessage() . "\n");
    $falhas++;
} finally {
    if ($criancaId > 0) {
        $stmt = $pdo->prepare('DELETE FROM criancas WHERE id = ?');
        $stmt->execute([$criancaId]);
    }
    if ($encarregadoId > 0) {
        $stmt = $pdo->prepare('DELETE FROM encarregados WHERE id = ?');
        $stmt->execute([$encarregadoId]);
    }
    foreach ($utilizadores as $dados) {
        limpar_utilizador_teste($pdo, $dados['id'], $dados['utilizador']);
    }
    foreach (glob($pasta . '/*') ?: [] as $ficheiro) {
        unlink($ficheiro);
    }
    rmdir($pasta);
}

exit($falhas === 0 ? 0 : 1);
