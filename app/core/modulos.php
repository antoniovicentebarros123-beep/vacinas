<?php
/**
 * Rotinas comuns aos módulos funcionais.
 */

require_once __DIR__ . '/helpers.php';

// Permissões reservadas para pontos futuros; não são consultadas por can().
const PERMISSOES_RESERVADAS = [];

function conexao_app() {
    static $pdo = null;

    if ($pdo === null) {
        $config = config();
        $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']};charset={$config['charset']}";
        $pdo = new PDO($dsn, $config['username'], $config['password'], $config['options']);
    }

    return $pdo;
}

function perfil_atual() {
    return (string) ($_SESSION['utilizador_perfil'] ?? '');
}

function tem_perfil(...$perfis) {
    return in_array(perfil_atual(), $perfis, true);
}

function matriz_permissoes() {
    $perfis = [
        'administrador',
        'enfermeiro',
        'recepcao',
        'responsavel_stock',
    ];

    $matriz = [
        'painel.ver' => $perfis,
        'crianca.listar' => ['administrador', 'enfermeiro', 'recepcao'],
        'pesquisa.criancas' => ['administrador', 'enfermeiro', 'recepcao'],
        'crianca.ver' => ['administrador', 'enfermeiro', 'recepcao'],
        'crianca.criar' => ['recepcao'],
        'crianca.editar' => ['recepcao'],
        'crianca.eliminar' => ['recepcao'],
        'encarregado.listar' => ['administrador', 'enfermeiro', 'recepcao'],
        'pesquisa.encarregados' => ['administrador', 'enfermeiro', 'recepcao'],
        'encarregado.criar_editar' => ['recepcao'],
        'encarregado.eliminar' => ['recepcao'],
        'atendimento.listar' => ['administrador', 'enfermeiro', 'recepcao'],
        'atendimento.criar' => ['recepcao'],
        'atendimento.iniciar' => ['enfermeiro'],
        'atendimento.cancelar' => ['recepcao'],
        'atendimento.sem_vacina' => ['recepcao'],
        'atendimento.transicao' => ['enfermeiro', 'recepcao'],
        'fila.ver' => ['administrador', 'enfermeiro'],
        'fila.api' => ['administrador', 'enfermeiro'],
        'disponibilidade.ver' => $perfis,
        'vacinacao.listar' => ['administrador', 'enfermeiro'],
        'vacinacao.registar' => ['enfermeiro'],
        'vacinacao.externa' => ['enfermeiro'],
        'vacinacao.anular' => ['administrador', 'enfermeiro'],
        'stock.listar' => ['administrador', 'enfermeiro', 'responsavel_stock'],
        'pesquisa.stock' => ['administrador', 'enfermeiro', 'responsavel_stock'],
        'stock.ver_lote' => ['administrador', 'enfermeiro', 'responsavel_stock'],
        'stock.criar_editar_lote' => ['responsavel_stock'],
        'stock.movimento' => ['responsavel_stock'],
        'faltoso.listar' => ['administrador', 'enfermeiro', 'recepcao'],
        'faltoso.ver' => ['administrador', 'enfermeiro', 'recepcao'],
        'faltoso.contacto_registar' => ['enfermeiro', 'recepcao'],
        'faltoso.contacto_eliminar' => ['enfermeiro', 'recepcao'],
        'relatorio.sem_vacina' => ['administrador', 'enfermeiro', 'responsavel_stock'],
        'relatorio.vacinacoes' => ['administrador', 'enfermeiro'],
        'relatorio.stock' => ['administrador', 'responsavel_stock'],
        'relatorio.faltosos' => ['administrador', 'enfermeiro'],
        'relatorio.auditoria' => ['administrador'],
        'relatorio.gerar' => ['administrador'],
        'relatorio.exportar_csv.geral' => ['administrador'],
        'cartao.segunda_via' => ['administrador', 'enfermeiro', 'recepcao'],
        'cartao.imprimir' => ['administrador', 'enfermeiro'],
        'funcionario.listar' => ['administrador'],
        'pesquisa.utilizadores' => ['administrador'],
        'pesquisa.faltosos' => ['administrador', 'enfermeiro', 'recepcao'],
        'whatsapp.preparar' => ['administrador', 'enfermeiro', 'recepcao'],
        'funcionario.criar' => ['administrador'],
        'funcionario.editar' => ['administrador'],
        'funcionario.desativar' => ['administrador'],
        'funcionario.reativar' => ['administrador'],
        'funcionario.repor_password' => ['administrador'],
        'autopreenchimento.usar' => ['administrador', 'enfermeiro', 'recepcao'],
        'autopreenchimento.gerir' => ['administrador'],
        'transcricao.registar' => ['recepcao'],
        'transcricao.validar' => ['enfermeiro'],
    ];

    return $matriz;
}

function can($perfil, $permissao) {
    $matriz = matriz_permissoes();
    return isset($matriz[$permissao])
        && in_array((string) $perfil, $matriz[$permissao], true);
}

function normalizar_retorno_login($retorno) {
    if (!is_string($retorno) || $retorno === '' || trim($retorno) !== $retorno
        || preg_match('/[\x00-\x20\x7f]/', $retorno)
        || strpos($retorno, '\\') !== false
        || preg_match('/^[a-z][a-z0-9+.-]*:/i', $retorno)
        || strpos($retorno, '//') === 0) {
        return null;
    }

    $partes = parse_url($retorno);
    if ($partes === false || isset($partes['scheme']) || isset($partes['host'])
        || isset($partes['user']) || isset($partes['pass']) || isset($partes['port'])) {
        return null;
    }
    $caminho = (string) ($partes['path'] ?? '');
    if ($caminho === '') return null;
    $caminhoDescodificado = rawurldecode($caminho);
    if (strpos($caminhoDescodificado, '\\') !== false
        || preg_match('/[\x00-\x20\x7f]/', $caminhoDescodificado)
        || strpos($caminhoDescodificado, '//') === 0) {
        return null;
    }
    foreach (explode('/', $caminhoDescodificado) as $segmento) {
        if ($segmento === '.' || $segmento === '..') return null;
    }

    if ($caminho[0] === '/') {
        $destino = $caminho;
    } else {
        $basePublica = (string) parse_url(url_publica(), PHP_URL_PATH);
        $basePublica = rtrim($basePublica, '/') . '/';
        if (strpos($caminhoDescodificado, 'public/') === 0) {
            $baseProjecto = preg_replace('#/public/$#', '/', $basePublica);
            $base = $baseProjecto !== null ? $baseProjecto : $basePublica;
        } else {
            $base = $basePublica;
        }
        $destino = $base . $caminho;
    }

    if (array_key_exists('query', $partes)) $destino .= '?' . $partes['query'];
    if (array_key_exists('fragment', $partes)) $destino .= '#' . $partes['fragment'];
    return $destino;
}

function retorno_login_autorizado($retorno, $perfil, $areaGestao = false) {
    $retorno = normalizar_retorno_login($retorno);
    if ($retorno === null) return false;
    $partes = parse_url($retorno);
    $caminho = (string) ($partes['path'] ?? '');
    $basePublica = rtrim((string) parse_url(url_publica(), PHP_URL_PATH), '/') . '/';
    if (strpos($caminho, $basePublica) !== 0) return false;

    $pagina = substr($caminho, strlen($basePublica));
    $parametros = [];
    if (isset($partes['query'])) parse_str($partes['query'], $parametros);

    if ($areaGestao) {
        $permissoesGestao = [
            'gestao/index.php' => 'funcionario.listar',
            'gestao/funcionarios.php' => 'funcionario.listar',
            'gestao/funcionario_form.php' => 'funcionario.listar',
            'gestao/autopreenchimento.php' => 'autopreenchimento.gerir',
            'gestao/alterar_password.php' => 'funcionario.listar',
        ];
        $permissao = $permissoesGestao[$pagina] ?? null;
        return $permissao !== null && can($perfil, $permissao);
    }

    $permissoes = [
        'painel.php' => 'painel.ver',
        'login.php' => 'painel.ver',
        'alterar_password.php' => 'painel.ver',
        'criancas.php' => 'crianca.listar',
        'crianca_detalhe.php' => 'crianca.ver',
        'transcricao_cartao.php' => 'transcricao.registar',
        'transcricao_validar.php' => 'transcricao.validar',
        'encarregados.php' => 'encarregado.listar',
        'encarregado_form.php' => 'encarregado.criar_editar',
        'atendimento.php' => 'atendimento.listar',
        'atendimento_detalhe.php' => 'atendimento.listar',
        'atendimento_form.php' => 'atendimento.criar',
        'atendimento_estado.php' => 'atendimento.transicao',
        'vacinacao.php' => 'vacinacao.listar',
        'vacinacao_form.php' => 'vacinacao.registar',
        'vacinacao_registar.php' => 'vacinacao.registar',
        'vacinacao_externa_form.php' => 'vacinacao.externa',
        'vacinacao_anular.php' => 'vacinacao.anular',
        'fila.php' => 'fila.api',
        'disponibilidade.php' => 'disponibilidade.ver',
        'faltosos.php' => 'faltoso.listar',
        'faltoso_detalhe.php' => 'faltoso.ver',
        'faltoso_contacto.php' => 'faltoso.contacto_registar',
        'faltoso_contacto_eliminar.php' => 'faltoso.contacto_eliminar',
        'stock.php' => 'stock.listar',
        'stock_lote_detalhe.php' => 'stock.ver_lote',
        'stock_lote_form.php' => 'stock.criar_editar_lote',
        'stock_movimento.php' => 'stock.movimento',
        'stock_movimento_form.php' => 'stock.movimento',
        'relatorio_geral.php' => 'relatorio.gerar',
        'relatorio_geral.csv.php' => 'relatorio.exportar_csv.geral',
        'cartao_vacinas.php' => 'cartao.segunda_via',
    ];
    if ($pagina === 'crianca_form.php') {
        $permissoes[$pagina] = !empty($parametros['id']) ? 'crianca.editar' : 'crianca.criar';
    } elseif ($pagina === 'relatorios.php') {
        $permissoes[$pagina] = [
            'sem_vacina' => 'relatorio.sem_vacina',
            'vacinacoes' => 'relatorio.vacinacoes',
            'stock' => 'relatorio.stock',
            'faltosos' => 'relatorio.faltosos',
            'auditoria' => 'relatorio.auditoria',
        ][$parametros['tipo'] ?? 'sem_vacina'] ?? null;
    } elseif ($pagina === 'relatorios.csv.php') {
        $permissoes[$pagina] = [
            'sem_vacina' => 'relatorio.sem_vacina',
            'vacinacoes' => 'relatorio.vacinacoes',
            'stock' => 'relatorio.stock',
            'faltosos' => 'relatorio.faltosos',
            'auditoria' => 'relatorio.auditoria',
        ][$parametros['tipo'] ?? ''] ?? null;
    }

    $permissao = $permissoes[$pagina] ?? null;
    if ($pagina === 'cartao_vacinas.php' && ($parametros['acao'] ?? '') === 'imprimir') {
        return can($perfil, 'cartao.segunda_via') && can($perfil, 'cartao.imprimir');
    }
    return $permissao !== null && can($perfil, $permissao);
}

function pedido_ajax() {
    $aceite = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        || strpos($aceite, 'application/json') !== false
        || strpos((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/') !== false
        || basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'fila.php';
}

function pedido_ajax_explicito() {
    $aceite = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        || strpos($aceite, 'application/json') !== false
        || strpos((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/') !== false;
}

function negar_sem_permissao($permissao) {
    if (sessao_ativa_e_valida()) {
        try {
            registrar_auditoria(
                conexao_app(),
                'acesso',
                0,
                'negado',
                'permissao',
                null,
                (string) $permissao
            );
        } catch (Throwable $e) {
            error_log('Não foi possível auditar a tentativa de acesso negado.');
        }
    }

    http_response_code(403);
    if (pedido_ajax()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        echo json_encode([
            'ok' => false,
            'erro' => 'Não tem permissão para realizar esta operação.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    $favicon = '';
    if (file_exists(dirname(__DIR__) . '/views/partials/favicon.php')) {
        ob_start();
        require dirname(__DIR__) . '/views/partials/favicon.php';
        $favicon = ob_get_clean();
    }
    echo '<!DOCTYPE html><html lang="pt-AO"><head><meta charset="UTF-8"><title>Acesso negado</title>' . $favicon . '</head>';
    echo '<body><main><h1>Acesso negado</h1><p>O seu perfil não tem permissão para esta página.</p>';
    echo '<p><a href="' . e(url_publica() . 'painel.php') . '">Voltar ao painel</a></p></main></body></html>';
    exit;
}

function exigirPermissao($permissao) {
    if (!sessao_ativa_e_valida()) {
        if (pedido_ajax_explicito()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, private');
            echo json_encode([
                'ok' => false,
                'erro' => 'A sessão expirou. Inicie sessão novamente.',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        header('Location: ' . url_publica() . 'login.php');
        exit;
    }
    if (!can(perfil_atual(), $permissao)) {
        negar_sem_permissao($permissao);
    }
}

function requer_perfil(...$perfis) {
    if (!sessao_ativa_e_valida()) {
        header('Location: ' . url_publica() . 'login.php');
        exit;
    }

    if (!tem_perfil(...$perfis)) {
        negar_sem_permissao('perfil:' . implode(',', $perfis));
    }
}

function exigir_post_csrf() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit;
    }

    $token = $_POST['csrf_token'] ?? null;
    if (!validate_csrf($token)) {
        http_response_code(403);
        if (pedido_ajax()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, private');
            echo json_encode([
                'ok' => false,
                'erro' => 'O pedido expirou ou o token de segurança é inválido.',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        $baseAssets = url_publica();
        ob_start();
        require dirname(__DIR__) . '/views/partials/favicon.php';
        $favicon = ob_get_clean();
        echo '<!DOCTYPE html><html lang="pt-AO"><head><meta charset="UTF-8"><title>Pedido inválido</title>' . $favicon . '</head>';
        echo '<body><main><h1>Pedido inválido</h1><p>O token de segurança é inválido ou expirou.</p></main></body></html>';
        exit;
    }
}

function mensagem_flash($tipo, $texto) {
    $_SESSION['mensagens_modulo'][] = [
        'tipo' => in_array($tipo, ['sucesso', 'erro', 'aviso'], true) ? $tipo : 'aviso',
        'texto' => (string) $texto,
    ];
}

function mensagens_modulo() {
    $mensagens = $_SESSION['mensagens_modulo'] ?? [];
    unset($_SESSION['mensagens_modulo']);
    return is_array($mensagens) ? $mensagens : [];
}

function redirecionar_modulo($caminho, $tipo = null, $texto = '') {
    if ($tipo !== null) {
        mensagem_flash($tipo, $texto);
    }
    header('Location: ' . url_publica() . ltrim($caminho, '/'));
    exit;
}

function registrar_auditoria(PDO $pdo, $entidade, $entidadeId, $acao, $campo = null, $anterior = null, $novo = null, $utilizadorId = null) {
    $stmt = $pdo->prepare(
        'INSERT INTO auditoria
         (entidade, entidade_id, acao, campo, valor_anterior, valor_novo, utilizador_id)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (string) $entidade,
        (int) $entidadeId,
        (string) $acao,
        $campo === null ? null : (string) $campo,
        $anterior === null ? null : (string) $anterior,
        $novo === null ? null : (string) $novo,
        $utilizadorId === null ? (int) ($_SESSION['utilizador_id'] ?? 0) : (int) $utilizadorId,
    ]);
}

function auditar_alteracoes(PDO $pdo, $entidade, $entidadeId, array $antes, array $depois, array $campos, $utilizadorId = null) {
    foreach ($campos as $campo) {
        $anterior = array_key_exists($campo, $antes) ? $antes[$campo] : null;
        $novo = array_key_exists($campo, $depois) ? $depois[$campo] : null;
        if ((string) $anterior !== (string) $novo) {
            registrar_auditoria($pdo, $entidade, $entidadeId, 'alterar', $campo, $anterior, $novo, $utilizadorId);
        }
    }
}

function texto_dentro_limite($valor, $limite) {
    return function_exists('mb_strlen') ? mb_strlen($valor, 'UTF-8') <= $limite : strlen($valor) <= $limite;
}

function normalizar_telefone($valor) {
    return preg_replace('/\D/', '', (string) $valor);
}

function data_iso_valida($valor) {
    if (!is_string($valor) || $valor === '') {
        return false;
    }
    $data = DateTime::createFromFormat('Y-m-d', $valor);
    return $data instanceof DateTime && $data->format('Y-m-d') === $valor;
}

function data_pt_simples($valor) {
    if (!is_string($valor) || $valor === '') {
        return '—';
    }
    $data = DateTime::createFromFormat('Y-m-d', $valor);
    if (!$data instanceof DateTime) {
        return e($valor);
    }
    return $data->format('d/m/Y');
}

function data_hora_pt_simples($valor) {
    if (!is_string($valor) || $valor === '') {
        return '—';
    }
    $data = DateTime::createFromFormat('Y-m-d H:i:s', $valor);
    if (!$data instanceof DateTime) {
        return e($valor);
    }
    return $data->format('d/m/Y H:i');
}

function idade_por_extenso_curta($dataNascimento, $dataReferencia = null) {
    if (!data_iso_valida($dataNascimento)) {
        return '—';
    }
    $nascimento = new DateTime($dataNascimento);
    $referencia = $dataReferencia instanceof DateTime ? clone $dataReferencia : new DateTime('today');
    if ($nascimento > $referencia) {
        return '—';
    }
    $meses = (($referencia->format('Y') - $nascimento->format('Y')) * 12)
        + ($referencia->format('n') - $nascimento->format('n'));
    if ($referencia->format('d') < $nascimento->format('d')) {
        $meses--;
    }
    $meses = max(0, $meses);
    if ($meses < 12) {
        return $meses . ($meses === 1 ? ' mês' : ' meses');
    }
    $anos = intdiv($meses, 12);
    return $anos . ($anos === 1 ? ' ano' : ' anos');
}

function rotulo_perfil($perfil) {
    $rotulos = [
        'administrador' => 'Administrador do posto',
        'enfermeiro' => 'Enfermeiro(a)',
        'recepcao' => 'Recepção',
        'responsavel_stock' => 'Responsável de stock',
    ];
    return $rotulos[$perfil] ?? $perfil;
}

function gerar_numero_processo(PDO $pdo) {
    $prefixo = strtoupper(trim(obter_configuracao_bd($pdo, 'prefixo_processo', 'RG')));
    if ($prefixo === '') {
        $prefixo = 'RG';
    }
    $stmt = $pdo->prepare(
        'SELECT numero_processo
         FROM criancas
         WHERE numero_processo LIKE ?
         ORDER BY LENGTH(numero_processo) DESC, numero_processo DESC
         LIMIT 1'
    );
    $stmt->execute([$prefixo . '%']);
    $ultimo = $stmt->fetch();
    $sequencia = 0;
    if ($ultimo && preg_match('/(\d+)$/', $ultimo['numero_processo'], $matches)) {
        $sequencia = (int) $matches[1];
    }
    return $prefixo . str_pad((string) ($sequencia + 1), 6, '0', STR_PAD_LEFT);
}

function item_menu_modulo($arquivo, $rotulo, $icone, $menuAtivo, $permissao) {
    // O nome do argumento evita conflito com a variável local dos layouts incluídos.
    $url = url_publica() . $arquivo;
    if (!can(perfil_atual(), $permissao)) {
        return '';
    }
    if (!file_exists(dirname(__DIR__, 2) . '/public/' . $arquivo)) {
        return '<span class="item-menu em-breve" aria-disabled="true">' . icone($icone) . e($rotulo) . '<small>Módulo indisponível</small></span>';
    }
    $atual = $menuAtivo === $arquivo ? ' aria-current="page"' : '';
    return '<a href="' . e($url) . '"' . $atual . '>' . icone($icone) . e($rotulo) . '</a>';
}
