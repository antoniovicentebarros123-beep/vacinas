<?php
require_once __DIR__ . '/../../app/core/criancas.php';
require_once __DIR__ . '/../../app/core/autopreenchimento.php';

ini_set('display_errors', '0');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function autopreenchimento_criar_encarregado_responder($estado, array $dados) {
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    autopreenchimento_criar_encarregado_responder(405, ['ok' => false, 'erro' => 'Este endpoint aceita apenas pedidos POST.']);
}

iniciar_sessao_segura();
if (!sessao_ativa_e_valida()) {
    autopreenchimento_criar_encarregado_responder(401, ['ok' => false, 'erro' => 'A sessão expirou. Inicie sessão novamente.']);
}
if (!can(perfil_atual(), 'encarregado.criar_editar')) {
    autopreenchimento_criar_encarregado_responder(403, ['ok' => false, 'erro' => 'Não tem permissão para criar encarregados.']);
}
if (!validate_csrf($_POST['csrf_token'] ?? null)) {
    autopreenchimento_criar_encarregado_responder(403, ['ok' => false, 'erro' => 'Token CSRF inválido ou expirado.']);
}

$camposPermitidos = ['id', 'csrf_token'];
if (array_diff(array_keys($_POST), $camposPermitidos)) {
    autopreenchimento_criar_encarregado_responder(400, ['ok' => false, 'erro' => 'O pedido contém campos não permitidos.']);
}
if (!isset($_POST['id']) || !is_string($_POST['id']) || preg_match('/^[1-9]\d*$/', $_POST['id']) !== 1) {
    autopreenchimento_criar_encarregado_responder(400, ['ok' => false, 'erro' => 'Identificador do perfil de criança inválido.']);
}

$utilizadorId = (int) $_SESSION['utilizador_id'];
$idPerfilCrianca = (int) $_POST['id'];

try {
    $pdo = conexao_app();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave = ? FOR UPDATE');
    $stmt->execute(['autopreenchimento_ativo']);
    if ($stmt->fetchColumn() !== '1') {
        $pdo->rollBack();
        autopreenchimento_criar_encarregado_responder(404, ['ok' => false, 'erro' => 'O modo de demonstração está desligado.']);
    }

    $stmt = $pdo->prepare(
        "SELECT c.id AS crianca_perfil_id, e.nome, e.parentesco, e.telefone, e.telefone_alt, e.morada, e.bairro_nome
         FROM perfis_demo c
         INNER JOIN perfis_demo e ON e.id = c.encarregado_perfil_id
         WHERE c.id = ? AND c.tipo = 'crianca' AND c.ativo = 1 AND c.eliminado_em IS NULL
           AND e.tipo = 'encarregado' AND e.ativo = 1 AND e.eliminado_em IS NULL
         LIMIT 1 FOR UPDATE"
    );
    $stmt->execute([$idPerfilCrianca]);
    $perfil = $stmt->fetch();
    if (!$perfil) {
        $pdo->rollBack();
        autopreenchimento_criar_encarregado_responder(404, ['ok' => false, 'erro' => 'Perfil de criança ou encarregado associado não encontrado no catálogo.']);
    }

    $validacao = validar_dados_encarregado([
        'nome' => $perfil['nome'],
        'parentesco' => $perfil['parentesco'],
        'telefone' => $perfil['telefone'],
        'telefone_alt' => $perfil['telefone_alt'],
        'morada' => $perfil['morada'],
        'bairro_id' => 0,
        'novo_bairro' => $perfil['bairro_nome'],
    ]);
    if ($validacao['erros']) {
        $pdo->rollBack();
        autopreenchimento_criar_encarregado_responder(400, [
            'ok' => false,
            'erro' => 'O perfil de encarregado do catálogo não passou a validação.',
            'erros' => $validacao['erros'],
        ]);
    }

    $dados = $validacao['dados'];
    $stmt = $pdo->prepare(
        'SELECT id, nome, telefone
         FROM encarregados
         WHERE nome = ? AND telefone = ? AND ativo = 1 AND eliminado_em IS NULL
         ORDER BY id
         LIMIT 1
         FOR UPDATE'
    );
    $stmt->execute([$dados['nome'], $dados['telefone']]);
    $existente = $stmt->fetch();
    if ($existente) {
        $idEncarregado = (int) $existente['id'];
        registrar_auditoria(
            $pdo,
            'encarregados',
            $idEncarregado,
            'reutilizar',
            'perfil_demo_origem',
            null,
            (string) $perfil['crianca_perfil_id'],
            $utilizadorId
        );
        $pdo->commit();
        autopreenchimento_criar_encarregado_responder(200, ['ok' => true, 'encarregado' => [
            'id' => $idEncarregado,
            'nome' => $existente['nome'],
            'telefone' => $existente['telefone'],
            'existente' => true,
        ]]);
    }

    $bairroId = resolver_bairro($pdo, $dados, $utilizadorId);
    $stmt = $pdo->prepare(
        'INSERT INTO encarregados (nome, parentesco, telefone, telefone_alt, morada, bairro_id, ativo, criado_por_id)
         VALUES (?, ?, ?, ?, ?, ?, TRUE, ?)'
    );
    $stmt->execute([
        $dados['nome'],
        $dados['parentesco'],
        $dados['telefone'],
        $dados['telefone_alt'],
        $dados['morada'],
        $bairroId,
        $utilizadorId,
    ]);
    $idEncarregado = (int) $pdo->lastInsertId();
    registrar_auditoria(
        $pdo,
        'encarregados',
        $idEncarregado,
        'criar',
        'perfil_demo_origem',
        null,
        (string) $perfil['crianca_perfil_id'],
        $utilizadorId
    );
    $pdo->commit();

    autopreenchimento_criar_encarregado_responder(200, ['ok' => true, 'encarregado' => [
        'id' => $idEncarregado,
        'nome' => $dados['nome'],
        'telefone' => $dados['telefone'],
        'existente' => false,
    ]]);
} catch (PDOException $erro) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Erro de base de dados ao criar encarregado do catálogo demo.');
    $conflito = isset($erro->errorInfo[0]) && $erro->errorInfo[0] === '23000';
    autopreenchimento_criar_encarregado_responder(
        $conflito ? 409 : 500,
        ['ok' => false, 'erro' => $conflito
            ? 'O registo entrou em conflito com outro pedido. Actualize e tente novamente.'
            : 'Não foi possível criar o encarregado de demonstração.']
    );
} catch (Throwable $erro) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Erro ao criar encarregado do catálogo demo: ' . $erro->getMessage());
    autopreenchimento_criar_encarregado_responder(500, ['ok' => false, 'erro' => 'Não foi possível criar o encarregado de demonstração.']);
}
