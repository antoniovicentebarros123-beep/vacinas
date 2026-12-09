<?php
/**
 * Endpoint das transições de atendimento.
 */

require __DIR__ . '/../app/core/modulos.php';
require_once __DIR__ . '/../app/core/atendimentos.php';
ini_set('display_errors', config('display_errors', config('debug', false)) ? '1' : '0');
iniciar_sessao_segura();
exigirPermissao('atendimento.transicao');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
$pdo = conexao_app();
$id = isset($_POST['id']) && is_scalar($_POST['id']) ? (int) $_POST['id'] : 0;
$transicao = is_string($_POST['transicao'] ?? null) ? $_POST['transicao'] : '';
$motivo = is_string($_POST['motivo'] ?? null) ? $_POST['motivo'] : '';
if ($transicao !== '') {
    $permissaoTransicao = [
        'iniciar' => 'atendimento.iniciar',
        'cancelado' => 'atendimento.cancelar',
        'sem_vacina' => 'atendimento.sem_vacina',
    ][$transicao] ?? null;
    if ($permissaoTransicao !== null) {
        exigirPermissao($permissaoTransicao);
    }
}
exigir_post_csrf();
try {
    transicionar_atendimento($pdo, $id, $transicao, $motivo, (int) $_SESSION['utilizador_id'], perfil_atual());
    redirecionar_modulo('atendimento_detalhe.php?id=' . $id, 'sucesso', 'Estado do atendimento atualizado.');
} catch (PDOException $e) {
    error_log('Erro de base de dados na transição de atendimento: ' . $e->getMessage());
    redirecionar_modulo('atendimento.php', 'erro', 'Não foi possível atualizar o atendimento.');
} catch (RuntimeException $e) {
    redirecionar_modulo('atendimento_detalhe.php?id=' . $id, 'erro', $e->getMessage());
} catch (Throwable $e) {
    error_log('Erro na transição de atendimento: ' . $e->getMessage());
    redirecionar_modulo('atendimento.php', 'erro', 'Não foi possível atualizar o atendimento.');
}
