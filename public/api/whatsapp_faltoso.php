<?php
/**
 * Regista e prepara a abertura manual de uma mensagem WhatsApp.
 */

require_once __DIR__ . '/../../app/core/whatsapp.php';
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function whatsapp_responder_erro($estado, $mensagem) {
    http_response_code($estado);
    echo json_encode(['ok' => false, 'erro' => $mensagem], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function whatsapp_pedido_ajax() {
    $aceite = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        || strpos($aceite, 'application/json') !== false;
}

iniciar_sessao_segura();
if (!sessao_ativa_e_valida()) {
    whatsapp_responder_erro(401, 'A sessão expirou. Inicie sessão novamente.');
}
exigirPermissao('whatsapp.preparar');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    whatsapp_responder_erro(405, 'Este endpoint aceita apenas pedidos POST.');
}
exigir_post_csrf();

$criancaId = $_POST['crianca_id'] ?? null;
if (!is_string($criancaId) || preg_match('/^[1-9][0-9]*$/D', $criancaId) !== 1) {
    whatsapp_responder_erro(400, 'Indique uma criança válida.');
}

try {
    $preparacao = whatsapp_preparar_contacto(
        conexao_app(),
        (int) $criancaId,
        (int) $_SESSION['utilizador_id']
    );
    if (whatsapp_pedido_ajax()) {
        echo json_encode([
            'ok' => true,
            'url' => $preparacao['url'],
            'data_contacto' => $preparacao['data_contacto'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    header('Location: ' . $preparacao['url'], true, 303);
    exit;
} catch (DomainException $erro) {
    whatsapp_responder_erro(403, $erro->getMessage());
} catch (InvalidArgumentException $erro) {
    whatsapp_responder_erro(400, $erro->getMessage());
} catch (PDOException $erro) {
    error_log('Não foi possível registar a preparação de um contacto WhatsApp: ' . $erro->getMessage());
    whatsapp_responder_erro(500, 'Não foi possível registar o contacto.');
} catch (Throwable $erro) {
    error_log('Erro ao preparar um contacto WhatsApp: ' . $erro->getMessage());
    whatsapp_responder_erro(500, 'Não foi possível preparar a mensagem.');
}
