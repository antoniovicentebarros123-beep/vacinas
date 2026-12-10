<?php
/**
 * Exportação CSV em fluxo do relatório geral, só para administração.
 */

require_once __DIR__ . '/../app/core/relatorio_geral.php';
ini_set('display_errors', '0');
iniciar_sessao_segura();
exigirPermissao('relatorio.exportar_csv.geral');
exigir_post_csrf();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function relatorio_geral_csv_erro($mensagem) {
    mensagem_flash('erro', $mensagem);
    header('Location: ' . url_publica() . 'relatorio_geral.php', true, 303);
    exit;
}

if (($_POST['formato'] ?? null) !== 'CSV') {
    http_response_code(400);
    relatorio_geral_csv_erro('O formato da exportação é inválido.');
}

try {
    $filtros = relatorio_geral_validar($_POST);
    $pdo = conexao_app();
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    relatorio_geral_auditar($pdo, $filtros, 'CSV');
} catch (PDOException $erro) {
    error_log('Erro de base de dados ao preparar o CSV do relatório geral: ' . $erro->getMessage());
    http_response_code(500);
    relatorio_geral_csv_erro('Não foi possível gerar a exportação CSV.');
} catch (RuntimeException $erro) {
    http_response_code(400);
    relatorio_geral_csv_erro($erro->getMessage());
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="relatorio_geral_' . date('Ymd_His') . '.csv"');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$saida = fopen('php://output', 'w');
if ($saida === false) {
    error_log('Não foi possível abrir o fluxo de saída do CSV do relatório geral.');
    http_response_code(500);
    exit;
}
fwrite($saida, "\xEF\xBB\xBF");

try {
    foreach ($filtros['seccoes'] as $seccao) {
        $consulta = relatorio_geral_preparar(
            $pdo,
            $seccao,
            $filtros['data_inicio'],
            $filtros['data_fim']
        );
        fputcsv($saida, ['Secção', relatorio_geral_seccoes()[$seccao]], ';');
        fputcsv($saida, $consulta['colunas'], ';');
        while (($linha = $consulta['stmt']->fetch(PDO::FETCH_NUM)) !== false) {
            fputcsv($saida, array_map('relatorio_geral_csv_valor', $linha), ';');
        }
        $consulta['stmt']->closeCursor();
        fputcsv($saida, [], ';');
    }
} catch (PDOException $erro) {
    error_log('Erro de base de dados durante o fluxo CSV do relatório geral: ' . $erro->getMessage());
} finally {
    fclose($saida);
}
