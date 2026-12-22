<?php
require_once __DIR__ . '/../../app/core/autopreenchimento.php';
ini_set('display_errors', '0');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function autopreenchimento_responder($estado, array $dados) {
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    autopreenchimento_responder(405, ['ok' => false, 'erro' => 'Este endpoint aceita apenas pedidos GET.']);
}

$tipo = isset($_GET['tipo']) && is_string($_GET['tipo']) ? $_GET['tipo'] : '';
if (!in_array($tipo, ['crianca', 'encarregado'], true)) {
    autopreenchimento_responder(400, ['ok' => false, 'erro' => 'Tipo de perfil inválido.']);
}

iniciar_sessao_segura();
if (!sessao_ativa_e_valida()) {
    autopreenchimento_responder(401, ['ok' => false, 'erro' => 'A sessão expirou. Inicie sessão novamente.']);
}
if (!can(perfil_atual(), 'autopreenchimento.usar')) {
    autopreenchimento_responder(403, ['ok' => false, 'erro' => 'Não tem permissão para usar o preenchimento de demonstração.']);
}

$agora = time();
$pedidos = $_SESSION['autopreenchimento_pedidos'] ?? [];
if (!is_array($pedidos)) $pedidos = [];
$pedidos = array_values(array_filter($pedidos, function ($instante) use ($agora) {
    return is_int($instante) && $instante > $agora - 60;
}));
if (count($pedidos) >= 120) {
    $_SESSION['autopreenchimento_pedidos'] = $pedidos;
    autopreenchimento_responder(429, ['ok' => false, 'erro' => 'Limite de pedidos excedido. Aguarde um minuto.']);
}
$pedidos[] = $agora;
$_SESSION['autopreenchimento_pedidos'] = $pedidos;

$temId = array_key_exists('id', $_GET);
$temTermo = array_key_exists('q', $_GET);
if ($temId === $temTermo) {
    autopreenchimento_responder(400, ['ok' => false, 'erro' => 'Indique um identificador ou um termo de pesquisa.']);
}
if ($temId && (!is_string($_GET['id']) || preg_match('/^[1-9]\d*$/', $_GET['id']) !== 1)) {
    autopreenchimento_responder(400, ['ok' => false, 'erro' => 'Identificador inválido.']);
}
if ($temTermo && (!is_string($_GET['q']) || !texto_dentro_limite(trim($_GET['q']), 100) || preg_match('/^.{2,}$/us', trim($_GET['q'])) !== 1)) {
    autopreenchimento_responder(400, ['ok' => false, 'erro' => 'Indique pelo menos dois caracteres e no máximo 100.']);
}

try {
    $pdo = conexao_app();
    if (!autopreenchimento_ativo($pdo)) {
        autopreenchimento_responder(404, ['ok' => false, 'erro' => 'O modo de demonstração está desligado.']);
    }
    if ($temId) {
        $perfil = autopreenchimento_obter($pdo, (int) $_GET['id'], $tipo);
        if (!$perfil) autopreenchimento_responder(404, ['ok' => false, 'erro' => 'Perfil de demonstração não encontrado.']);
        autopreenchimento_responder(200, ['ok' => true, 'perfil' => [
            'id' => (int) $perfil['id'],
            'tipo' => $perfil['tipo'],
            'nome' => $perfil['nome'],
            'data_nascimento' => $perfil['data_nascimento'],
            'sexo' => $perfil['sexo'],
            'encarregado_perfil_id' => $perfil['encarregado_perfil_id'] === null ? null : (int) $perfil['encarregado_perfil_id'],
            'encarregado_nome' => $perfil['encarregado_nome'],
            'parentesco' => $perfil['parentesco'],
            'telefone' => $perfil['telefone'],
            'telefone_alt' => $perfil['telefone_alt'],
            'morada' => $perfil['morada'],
            'bairro_nome' => $perfil['bairro_nome'],
        ]]);
    }
    $sugestoes = autopreenchimento_pesquisar($pdo, $tipo, trim($_GET['q']), 10);
    autopreenchimento_responder(200, ['ok' => true, 'sugestoes' => $sugestoes]);
} catch (Throwable $erro) {
    error_log('Erro ao consultar o catálogo de demonstração.');
    autopreenchimento_responder(500, ['ok' => false, 'erro' => 'Não foi possível consultar os perfis de demonstração.']);
}
