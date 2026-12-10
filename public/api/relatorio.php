<?php
/**
 * Filtros dinâmicos de relatórios: GET de leitura, com permissão por tipo.
 */

require_once __DIR__ . '/../../app/core/relatorios.php';
ini_set('display_errors', '0');
header('Referrer-Policy: same-origin');

function relatorio_responder_erro($estado, $mensagem) {
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['ok' => false, 'erro' => $mensagem], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    relatorio_responder_erro(405, 'Este endpoint aceita apenas pedidos GET.');
}

$tipo = isset($_GET['tipo']) && is_string($_GET['tipo']) ? trim($_GET['tipo']) : '';
$permissao = relatorios_permissao_tipo($tipo);
if ($permissao === null) {
    relatorio_responder_erro(400, 'Tipo de relatório inválido.');
}

iniciar_sessao_segura();
if (!sessao_ativa_e_valida()) {
    relatorio_responder_erro(401, 'A sessão expirou. Inicie sessão novamente.');
}
exigirPermissao($permissao);

try {
    $filtros = normalizar_filtros_relatorio($_GET, $tipo);
    $linhas = obter_linhas_relatorio(conexao_app(), $tipo, $filtros);
    $total = count($linhas);
    $limite = relatorios_limite_linhas($tipo);
    $linhas = array_slice($linhas, 0, $limite);
    $podeAbrirCrianca = can(perfil_atual(), 'crianca.ver');

    ob_start();
    relatorios_renderizar_linhas($tipo, $linhas, $podeAbrirCrianca);
    $fragmento = ob_get_clean();

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Resultado-Total: ' . $total);
    header('X-Resultado-Mostrado: ' . count($linhas));
    header('X-Resultado-Tem-Mais: ' . ($total > count($linhas) ? '1' : '0'));
    echo $fragmento;
} catch (PDOException $erro) {
    error_log('Erro de base de dados ao aplicar filtros do relatório ' . $tipo . '.');
    relatorio_responder_erro(500, 'Não foi possível concluir o relatório.');
} catch (RuntimeException $erro) {
    relatorio_responder_erro(400, $erro->getMessage());
} catch (Throwable $erro) {
    error_log('Erro ao aplicar filtros dinâmicos do relatório ' . $tipo . '.');
    relatorio_responder_erro(500, 'Não foi possível concluir o relatório.');
}
