<?php
/**
 * Verifica a validação e a autorização do retorno após o login.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

$scriptOriginal = $_SERVER['SCRIPT_NAME'] ?? null;
$_SERVER['SCRIPT_NAME'] = '/vacinacao-infantil-fase1a/vacinas/public/login.php';
require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/modulos.php';

function verificar_retorno_teste($condicao, $descricao, &$falhas, &$total) {
    $total++;
    if (!$condicao) {
        $falhas++;
        fwrite(STDERR, "FALHA: {$descricao}\n");
    }
}

function login_com_retorno_teste($base, $rota, $retorno, $cookie, $utilizador, $password) {
    $url = $base . '/' . $rota . '?retorno=' . rawurlencode($retorno);
    $pagina = pedido_http_teste($url, $cookie);
    return pedido_http_teste($url, $cookie, [
        'csrf_token' => csrf_do_html($pagina['corpo']),
        'utilizador' => $utilizador,
        'password' => $password,
    ]);
}

function location_retorno_teste($cabecalhos) {
    return preg_match('/^Location:\s*(.+)$/mi', $cabecalhos, $matches)
        ? trim($matches[1])
        : '';
}

function pedido_ajax_sem_sessao_retorno_teste($url) {
    $cabecalhos = [];
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_HEADERFUNCTION => function ($ch, $linha) use (&$cabecalhos) {
            $cabecalhos[] = trim($linha);
            return strlen($linha);
        },
    ]);
    $corpo = curl_exec($curl);
    $resposta = [
        'status' => (int) curl_getinfo($curl, CURLINFO_HTTP_CODE),
        'cabecalhos' => implode("\n", $cabecalhos),
        'corpo' => $corpo === false ? '' : $corpo,
    ];
    curl_close($curl);
    return $resposta;
}

function session_id_cookie_retorno_teste($ficheiro, $nome) {
    foreach (file($ficheiro, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linha) {
        if (strpos($linha, '#HttpOnly_') === 0) $linha = substr($linha, 9);
        elseif ($linha[0] === '#') continue;
        $colunas = preg_split('/\s+/', $linha);
        if (count($colunas) >= 7 && $colunas[5] === $nome) return $colunas[6];
    }
    return '';
}

$falhas = 0;
$total = 0;
$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtolower(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_retorno_login_' . $tag;
mkdir($pasta);
$pdo = conexao_teste_root();
$cookies = [];
$ficheirosSessao = [];
$idsUtilizadores = [];
$nomesUtilizadores = [];

try {
    $destinoValido = '/vacinacao-infantil-fase1a/vacinas/public/painel.php?separador=vacinas';
    verificar_retorno_teste(
        normalizar_retorno_login($destinoValido) === $destinoValido,
        'caminho interno absoluto e query são aceites',
        $falhas,
        $total
    );
    verificar_retorno_teste(
        normalizar_retorno_login('public/painel.php?origem=teste')
            === '/vacinacao-infantil-fase1a/vacinas/public/painel.php?origem=teste',
        'caminho relativo ao projecto é resolvido para public/',
        $falhas,
        $total
    );
    verificar_retorno_teste(
        normalizar_retorno_login('painel.php?origem=teste')
            === '/vacinacao-infantil-fase1a/vacinas/public/painel.php?origem=teste',
        'caminho relativo à aplicação é aceite',
        $falhas,
        $total
    );

    foreach (['//evil.com', 'https://x', 'javascript:', '\\\\host'] as $invalido) {
        verificar_retorno_teste(
            normalizar_retorno_login($invalido) === null,
            'retorno externo ou inválido rejeitado: ' . $invalido,
            $falhas,
            $total
        );
    }
    verificar_retorno_teste(
        normalizar_retorno_login('../segredo.php') === null
            && normalizar_retorno_login('/%2f%2fevil.com') === null,
        'retorno com travessia ou barras codificadas é rejeitado',
        $falhas,
        $total
    );
    verificar_retorno_teste(
        retorno_login_autorizado($destinoValido, 'recepcao')
            && !retorno_login_autorizado('/vacinacao-infantil-fase1a/vacinas/public/stock.php', 'recepcao'),
        'retorno só é permitido se o perfil tiver a permissão da página',
        $falhas,
        $total
    );
    verificar_retorno_teste(
        retorno_login_autorizado('/vacinacao-infantil-fase1a/vacinas/public/gestao/autopreenchimento.php', 'administrador', true)
            && !retorno_login_autorizado('/vacinacao-infantil-fase1a/vacinas/public/gestao/autopreenchimento.php', 'recepcao', true),
        'retorno da gestão respeita as permissões existentes',
        $falhas,
        $total
    );
    $ajaxSemSessao = pedido_ajax_sem_sessao_retorno_teste($base . '/fila.php');
    $corpoAjaxSemSessao = json_decode($ajaxSemSessao['corpo'], true);
    verificar_retorno_teste(
        $ajaxSemSessao['status'] === 401
            && strpos($ajaxSemSessao['cabecalhos'], 'application/json') !== false
            && is_array($corpoAjaxSemSessao)
            && ($corpoAjaxSemSessao['ok'] ?? null) === false,
        'pedido AJAX sem sessão recebe 401 em JSON',
        $falhas,
        $total
    );

    $password = bin2hex(random_bytes(16)) . 'A!';
    foreach (['administrador', 'recepcao'] as $perfil) {
        $nome = 'teste.auto.retorno.' . $tag . '.' . $perfil;
        $nomesUtilizadores[$perfil] = $nome;
        $idsUtilizadores[$perfil] = criar_utilizador_teste($pdo, $nome, $perfil, $password);
    }

    $cookies['principal_valido'] = $pasta . '/principal_valido.txt';
    $loginValido = login_com_retorno_teste(
        $base,
        'login.php',
        $destinoValido,
        $cookies['principal_valido'],
        $nomesUtilizadores['administrador'],
        $password
    );
    verificar_retorno_teste(
        $loginValido['status'] === 302 && location_retorno_teste($loginValido['cabecalhos']) === $destinoValido,
        'login principal regressa ao caminho interno válido',
        $falhas,
        $total
    );
    $idSessao = session_id_cookie_retorno_teste($cookies['principal_valido'], 'PHPSESSID');
    if ($idSessao !== '') $ficheirosSessao[] = session_save_path() . DIRECTORY_SEPARATOR . 'sess_' . $idSessao;

    $cookies['externo'] = $pasta . '/externo.txt';
    $loginExterno = login_com_retorno_teste(
        $base,
        'login.php',
        '//evil.com',
        $cookies['externo'],
        $nomesUtilizadores['administrador'],
        $password
    );
    $locationExterno = location_retorno_teste($loginExterno['cabecalhos']);
    verificar_retorno_teste(
        $loginExterno['status'] === 302
            && strpos($locationExterno, 'evil.com') === false
            && strpos($locationExterno, 'painel.php') !== false,
        'login nunca redirecciona para destino externo',
        $falhas,
        $total
    );
    $idSessao = session_id_cookie_retorno_teste($cookies['externo'], 'PHPSESSID');
    if ($idSessao !== '') $ficheirosSessao[] = session_save_path() . DIRECTORY_SEPARATOR . 'sess_' . $idSessao;

    $cookies['sem_permissao'] = $pasta . '/sem_permissao.txt';
    $loginSemPermissao = login_com_retorno_teste(
        $base,
        'login.php',
        '/vacinacao-infantil-fase1a/vacinas/public/stock.php',
        $cookies['sem_permissao'],
        $nomesUtilizadores['recepcao'],
        $password
    );
    verificar_retorno_teste(
        $loginSemPermissao['status'] === 302
            && strpos(location_retorno_teste($loginSemPermissao['cabecalhos']), 'painel.php') !== false,
        'perfil sem permissão regressa ao painel',
        $falhas,
        $total
    );
    $idSessao = session_id_cookie_retorno_teste($cookies['sem_permissao'], 'PHPSESSID');
    if ($idSessao !== '') $ficheirosSessao[] = session_save_path() . DIRECTORY_SEPARATOR . 'sess_' . $idSessao;

    $destinoGestao = '/vacinacao-infantil-fase1a/vacinas/public/gestao/autopreenchimento.php?tipo=crianca';
    $cookies['gestao'] = $pasta . '/gestao.txt';
    $loginGestao = login_com_retorno_teste(
        $base,
        'gestao/index.php',
        $destinoGestao,
        $cookies['gestao'],
        $nomesUtilizadores['administrador'],
        $password
    );
    verificar_retorno_teste(
        $loginGestao['status'] === 302 && location_retorno_teste($loginGestao['cabecalhos']) === $destinoGestao,
        'login da gestão regressa ao próprio destino autorizado',
        $falhas,
        $total
    );
    $idSessao = session_id_cookie_retorno_teste($cookies['gestao'], 'VACINAS_GESTAO');
    if ($idSessao !== '') $ficheirosSessao[] = session_save_path() . DIRECTORY_SEPARATOR . 'sess_' . $idSessao;
} catch (Throwable $erro) {
    $falhas++;
    fwrite(STDERR, "ERRO: {$erro->getMessage()}\n");
} finally {
    foreach (array_unique($ficheirosSessao) as $ficheiroSessao) {
        if (is_file($ficheiroSessao)) unlink($ficheiroSessao);
    }
    foreach ($cookies as $cookie) {
        if (is_file($cookie)) unlink($cookie);
    }
    if (is_dir($pasta)) rmdir($pasta);
    foreach ($idsUtilizadores as $perfil => $id) {
        limpar_utilizador_teste($pdo, $id, $nomesUtilizadores[$perfil]);
    }
    if ($scriptOriginal === null) {
        unset($_SERVER['SCRIPT_NAME']);
    } else {
        $_SERVER['SCRIPT_NAME'] = $scriptOriginal;
    }
}

fwrite($falhas === 0 ? STDOUT : STDERR, "Retorno de login: {$total} verificações, {$falhas} falhas.\n");
exit($falhas === 0 ? 0 : 1);
