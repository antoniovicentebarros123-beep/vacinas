<?php
/**
 * Endpoint de pesquisa dinâmica. GET apenas; os módulos são uma lista branca.
 */

require_once __DIR__ . '/../../app/core/pesquisa.php';
require_once __DIR__ . '/../../app/core/whatsapp.php';
ini_set('display_errors', '0');
header('Referrer-Policy: same-origin');

function pesquisa_responder_erro($estado, $mensagem) {
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    echo json_encode(['ok' => false, 'erro' => $mensagem], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$modulo = isset($_GET['modulo']) && is_string($_GET['modulo']) ? $_GET['modulo'] : '';
$modulos = pesquisa_modulos();
if (!isset($modulos[$modulo])) {
    pesquisa_responder_erro(400, 'Módulo de pesquisa inválido.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    pesquisa_responder_erro(405, 'Este endpoint aceita apenas pedidos GET.');
}

if (in_array($modulo, ['utilizadores', 'perfis_demo'], true)) {
    session_name('VACINAS_GESTAO');
}
iniciar_sessao_segura();
if (!sessao_ativa_e_valida()) {
    pesquisa_responder_erro(401, 'A sessão expirou. Inicie sessão novamente.');
}
if ($modulo === 'perfis_demo' && !can(perfil_atual(), $modulos[$modulo]['permissao'])) {
    pesquisa_responder_erro(403, 'Não tem permissão para pesquisar estes registos.');
}

if (in_array($modulo, ['utilizadores', 'perfis_demo'], true)) {
    try {
        $stmt = conexao_app()->prepare('SELECT perfil, ativo FROM utilizadores WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $_SESSION['utilizador_id']]);
        $conta = $stmt->fetch();
        if (!$conta || (int) $conta['ativo'] !== 1) {
            destruir_sessao();
            pesquisa_responder_erro(401, 'A sessão expirou. Inicie sessão novamente.');
        }
        $_SESSION['utilizador_perfil'] = (string) $conta['perfil'];
    } catch (Throwable $erro) {
        error_log('Não foi possível validar a sessão de gestão no endpoint de pesquisa.');
        pesquisa_responder_erro(500, 'Não foi possível concluir a pesquisa.');
    }
}

exigirPermissao($modulos[$modulo]['permissao']);
$termo = $_GET['q'] ?? null;
if (!is_string($termo)) {
    pesquisa_responder_erro(400, 'Indique um termo de pesquisa válido.');
}
$termo = trim($termo);
$termoVazioPermitido = in_array($modulo, ['stock', 'faltosos', 'perfis_demo', 'transcricoes_pendentes'], true) && $termo === '';
if (!$termoVazioPermitido && !pesquisa_exigir_termo($termo)) {
    pesquisa_responder_erro(400, 'Indique pelo menos dois caracteres ou um número de processo.');
}

$filtros = [];
if ($modulo === 'stock') {
    $vacinaId = $_GET['vacina_id'] ?? '0';
    if (!is_string($vacinaId) || preg_match('/^\d+$/', $vacinaId) !== 1) {
        pesquisa_responder_erro(400, 'O filtro de vacina é inválido.');
    }
    $filtros['vacina_id'] = (int) $vacinaId;
} elseif ($modulo === 'faltosos') {
    $valoresPermitidos = [
        'estado' => ['em_atraso', 'a_vencer', 'em_dia', 'todos'],
        'faixa_atraso' => ['', '1_30', '31_90', 'mais_90'],
        'ordem' => ['dias_atraso', 'processo', 'encarregado', 'contacto', 'doses'],
        'sentido' => ['asc', 'desc'],
    ];
    foreach ($valoresPermitidos as $campo => $permitidos) {
        $valor = $_GET[$campo] ?? ($campo === 'estado' ? 'em_atraso' : ($campo === 'ordem' ? 'dias_atraso' : ($campo === 'sentido' ? 'desc' : '')));
        if (!is_string($valor) || !in_array($valor, $permitidos, true)) {
            pesquisa_responder_erro(400, 'Um filtro dos faltosos é inválido.');
        }
        $filtros[$campo] = $valor;
    }
    foreach (['bairro_id', 'vacina_id'] as $campo) {
        $valor = $_GET[$campo] ?? '0';
        if (!is_string($valor) || preg_match('/^\d+$/', $valor) !== 1) {
            pesquisa_responder_erro(400, 'Um filtro dos faltosos é inválido.');
        }
        $filtros[$campo] = (int) $valor;
    }
    $nuncaContactado = $_GET['nunca_contactado'] ?? '';
    if (!is_string($nuncaContactado) || !in_array($nuncaContactado, ['', '1'], true)) {
        pesquisa_responder_erro(400, 'O filtro de contactos é inválido.');
    }
    $filtros['nunca_contactado'] = $nuncaContactado === '1';
} elseif ($modulo === 'perfis_demo') {
    $permitidos = [
        'tipo' => ['', 'crianca', 'encarregado'],
        'origem' => ['', 'seed', 'manual', 'importacao', 'gerado'],
        'estado' => ['activos', 'eliminados', 'todos'],
    ];
    foreach ($permitidos as $campo => $valores) {
        $valor = $_GET[$campo] ?? ($campo === 'estado' ? 'activos' : '');
        if (!is_string($valor) || !in_array($valor, $valores, true)) {
            pesquisa_responder_erro(400, 'Um filtro do catálogo de demonstração é inválido.');
        }
        $filtros[$campo] = $valor;
    }
} elseif (array_key_exists('vacina_id', $_GET)) {
    pesquisa_responder_erro(400, 'Este módulo não aceita o filtro de vacina.');
}

try {
    $filtros['q'] = $termo;
    $pdo = conexao_app();
    if ($modulo === 'faltosos') {
        $whatsappAtivo = obter_configuracao_bd($pdo, 'whatsapp_faltosos_ativo', '1') === '1';
        $whatsappIndicativo = obter_configuracao_bd($pdo, 'whatsapp_indicativo', '244');
    }
    $resultado = pesquisa_executar($pdo, $modulo, $termo, 50, $filtros);
    $itens = $resultado['itens'];
    $nivelBufferInicial = ob_get_level();
    ob_start();
    if (!$itens) {
        pesquisa_renderizar_vazio($modulo, $modulos[$modulo]['vazio']);
    } else {
        pesquisa_renderizar_linhas(
            $modulo,
            $itens,
            $modulos[$modulo]['vazio'],
            $resultado['limiares'] ?? []
        );
    }
    $fragmento = ob_get_clean();
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Resultado-Total: ' . (int) $resultado['total']);
    header('X-Resultado-Mostrado: ' . count($itens));
    header('X-Resultado-Tem-Mais: ' . ((int) $resultado['total'] > count($itens) ? '1' : '0'));
    if (isset($resultado['doses'], $resultado['alertas'])) {
        header('X-Resultado-Doses: ' . (int) $resultado['doses']);
        header('X-Resultado-Alertas: ' . (int) $resultado['alertas']);
    }
    echo $fragmento;
} catch (Throwable $erro) {
    while (isset($nivelBufferInicial) && ob_get_level() > $nivelBufferInicial) {
        ob_end_clean();
    }
    error_log('Erro ao executar pesquisa dinâmica no módulo ' . $modulo . '.');
    pesquisa_responder_erro(500, 'Não foi possível concluir a pesquisa.');
}
