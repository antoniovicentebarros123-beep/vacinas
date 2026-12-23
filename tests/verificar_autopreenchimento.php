<?php
/**
 * Testes isolados do catálogo fictício e da sua API.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/autopreenchimento.php';

function verificar_autopreenchimento_teste($condicao, $descricao, &$falhas, &$total) {
    $total++;
    if (!$condicao) {
        $falhas++;
        fwrite(STDERR, "FALHA: {$descricao}\n");
    }
}

function autopreenchimento_cookie($ficheiro, $nome = 'PHPSESSID') {
    foreach (file($ficheiro, FILE_IGNORE_NEW_LINES) ?: [] as $linha) {
        if (strpos($linha, '#HttpOnly_') === 0) $linha = substr($linha, 9);
        elseif ($linha === '' || $linha[0] === '#') continue;
        $partes = preg_split('/\s+/', $linha);
        if (count($partes) >= 7 && $partes[5] === $nome) return $partes[6];
    }
    return '';
}

function autopreenchimento_login_gestao($base, $utilizador, $password, $ficheiroCookie) {
    $pagina = pedido_http_teste($base . '/gestao/index.php', $ficheiroCookie);
    return pedido_http_teste($base . '/gestao/index.php', $ficheiroCookie, [
        'utilizador' => $utilizador,
        'password' => $password,
        'csrf_token' => csrf_do_html($pagina['corpo']),
    ]);
}

function autopreenchimento_pedido_api($base, $tipo, array $parametros = [], $cookie = '') {
    $parametros = array_merge(['tipo' => $tipo], $parametros);
    $url = $base . '/api/autopreenchimento.php?' . http_build_query($parametros);
    if ($cookie === '' || strpos($cookie, '=') === false) return pedido_http_teste($url, $cookie);
    $cabecalhos = [];
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_COOKIE => $cookie,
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
        'erro' => curl_error($curl),
    ];
    curl_close($curl);
    return $resposta;
}

function autopreenchimento_guardar_config_teste(PDO $pdo, $valor) {
    $stmt = $pdo->prepare(
        "INSERT INTO configuracoes (chave,valor,descricao) VALUES ('autopreenchimento_ativo',?,'Configuração temporária de teste')
         ON DUPLICATE KEY UPDATE valor=VALUES(valor)"
    );
    $stmt->execute([$valor]);
}

$falhas = 0;
$total = 0;
$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtoupper(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_autopreenchimento_' . strtolower($tag);
mkdir($pasta);
$pdo = conexao_teste_root();
$idsUtilizadores = [];
$utilizadores = [];
$passwords = [];
$cookies = [];
$idsPerfis = [];
$idsCriancasReais = [];
$idsEncarregadosReais = [];
$configOriginal = null;
$tagNome = 'demo.autopreenchimento.' . strtolower($tag);

try {
    $stmt = $pdo->prepare("SHOW TABLES LIKE 'perfis_demo'");
    $stmt->execute();
    $tabelaExiste = (bool) $stmt->fetchColumn();
    verificar_autopreenchimento_teste($tabelaExiste, 'migração perfis_demo aplicada', $falhas, $total);
    if (!$tabelaExiste) throw new RuntimeException('Aplique database/migrations/2026_12_22_autopreenchimento_demo.sql antes dos testes.');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM perfis_demo WHERE origem='seed' AND seed_chave IS NOT NULL");
    $stmt->execute();
    verificar_autopreenchimento_teste((int) $stmt->fetchColumn() === 30, 'migração fornece 30 perfis seed fictícios', $falhas, $total);

    $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave=? LIMIT 1');
    $stmt->execute(['autopreenchimento_ativo']);
    $valorOriginal = $stmt->fetchColumn();
    $configOriginal = $valorOriginal === false ? null : (string) $valorOriginal;

    foreach (['administrador','enfermeiro','recepcao','responsavel_stock'] as $perfil) {
        $sufixo = strtolower($perfil);
        $utilizadores[$perfil] = 'teste.auto.auto.' . strtolower($tag) . '.' . $sufixo;
        $passwords[$perfil] = bin2hex(random_bytes(16));
        $idsUtilizadores[] = criar_utilizador_teste($pdo, $utilizadores[$perfil], $perfil, $passwords[$perfil]);
        $cookies[$perfil] = $pasta . '/' . $sufixo . '.txt';
        $login = login_http_teste($base, $utilizadores[$perfil], $passwords[$perfil], $cookies[$perfil]);
        verificar_autopreenchimento_teste($login['status'] === 302, 'login de teste: ' . $perfil, $falhas, $total);
    }

    $perfisEsperados = [
        'administrador' => [true, true],
        'enfermeiro' => [true, false],
        'recepcao' => [true, false],
        'responsavel_stock' => [false, false],
    ];
    foreach ($perfisEsperados as $perfil => $esperado) {
        verificar_autopreenchimento_teste(
            can($perfil, 'autopreenchimento.usar') === $esperado[0]
                && can($perfil, 'autopreenchimento.gerir') === $esperado[1],
            'matriz das duas permissões novas: ' . $perfil,
            $falhas,
            $total
        );
    }
    foreach (['crianca.criar' => 'crianca.criar', 'encarregado.criar_editar' => 'encarregado.criar_editar'] as $permissao => $esperada) {
        verificar_autopreenchimento_teste(
            can('enfermeiro', $permissao) === false
                && can('responsavel_stock', $permissao) === false
                && can('recepcao', $permissao) === true,
            'permissão de formulário pré-existente preservada: ' . $permissao,
            $falhas,
            $total
        );
    }

    $naoAutenticado = autopreenchimento_pedido_api($base, 'crianca', ['q' => 'demo']);
    $tipoInvalido = autopreenchimento_pedido_api($base, 'fora', ['q' => 'demo']);
    verificar_autopreenchimento_teste($naoAutenticado['status'] === 401, 'sem sessão recebe 401 JSON', $falhas, $total);
    verificar_autopreenchimento_teste($tipoInvalido['status'] === 400, 'tipo fora da lista recebe 400 JSON', $falhas, $total);

    $guardianDados = [
        'tipo' => 'encarregado', 'nome' => 'João Demo Apelido ' . $tag,
        'parentesco' => 'Mãe', 'telefone' => '900100001', 'telefone_alt' => '900100101',
        'morada' => 'Rua fictícia, casa 1', 'bairro_nome' => 'Bairro Horizonte', 'origem' => 'manual',
    ];
    $guardianId = autopreenchimento_guardar($pdo, $guardianDados, 0, $idsUtilizadores[0]);
    $idsPerfis[] = $guardianId;
    $childDados = [
        'tipo' => 'crianca', 'nome' => 'Lina Demo Filho ' . $tag, 'data_nascimento' => '2022-05-04',
        'sexo' => 'F', 'encarregado_perfil_id' => $guardianId, 'origem' => 'manual',
    ];
    $childId = autopreenchimento_guardar($pdo, $childDados, 0, $idsUtilizadores[0]);
    $idsPerfis[] = $childId;
    $specialId = autopreenchimento_guardar($pdo, [
        'tipo' => 'encarregado', 'nome' => 'Demo %_\\ Literal ' . $tag,
        'parentesco' => 'Avó', 'telefone' => '900100002', 'origem' => 'manual',
    ], 0, $idsUtilizadores[0]);
    $idsPerfis[] = $specialId;
    $middleId = autopreenchimento_guardar($pdo, [
        'tipo' => 'encarregado', 'nome' => 'Maria Demo Palavra Meio ' . $tag,
        'parentesco' => 'Tia', 'telefone' => '900100003', 'origem' => 'manual',
    ], 0, $idsUtilizadores[0]);
    $idsPerfis[] = $middleId;

    for ($i = 1; $i <= 12; $i++) {
        $idsPerfis[] = autopreenchimento_guardar($pdo, [
            'tipo' => 'encarregado',
            'nome' => 'Demo Limite ' . $tag . ' ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'parentesco' => 'Pai',
            'telefone' => '900200' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            'origem' => 'manual',
        ], 0, $idsUtilizadores[0]);
    }

    autopreenchimento_guardar_config_teste($pdo, '0');
    $sessaoRecepcao = autopreenchimento_cookie($cookies['recepcao']);
    $off = autopreenchimento_pedido_api($base, 'encarregado', ['q' => 'João'], 'PHPSESSID=' . $sessaoRecepcao);
    verificar_autopreenchimento_teste($off['status'] === 404 && is_array(json_decode($off['corpo'], true)), 'flag desligada devolve 404 JSON', $falhas, $total);
    $semPermissao = autopreenchimento_pedido_api($base, 'crianca', ['q' => 'Lina'], 'PHPSESSID=' . autopreenchimento_cookie($cookies['responsavel_stock']));
    verificar_autopreenchimento_teste($semPermissao['status'] === 403, 'perfil sem autopreenchimento.usar recebe 403', $falhas, $total);

    autopreenchimento_guardar_config_teste($pdo, '1');
    foreach (['administrador','enfermeiro','recepcao'] as $perfil) {
        $resposta = autopreenchimento_pedido_api(
            $base,
            'encarregado',
            ['q' => 'João'],
            'PHPSESSID=' . autopreenchimento_cookie($cookies[$perfil])
        );
        verificar_autopreenchimento_teste($resposta['status'] === 200, 'API permitida para ' . $perfil, $falhas, $total);
    }

    $accentos = autopreenchimento_pedido_api($base, 'encarregado', ['q' => 'joao'], 'PHPSESSID=' . $sessaoRecepcao);
    $accentosJson = json_decode($accentos['corpo'], true);
    $encontrouJoao = false;
    foreach (($accentosJson['sugestoes'] ?? []) as $sugestao) {
        if (strpos($sugestao['rotulo'] ?? '', 'João Demo') !== false) $encontrouJoao = true;
    }
    verificar_autopreenchimento_teste(
        $accentos['status'] === 200 && $encontrouJoao,
        'pesquisa sem acento encontra nome acentuado',
        $falhas,
        $total
    );
    $meio = autopreenchimento_pedido_api($base, 'encarregado', ['q' => 'Palavra'], 'PHPSESSID=' . $sessaoRecepcao);
    verificar_autopreenchimento_teste(strpos($meio['corpo'], 'Maria Demo Palavra') !== false, 'pesquisa encontra palavra a meio do nome', $falhas, $total);
    $varias = autopreenchimento_pedido_api($base, 'encarregado', ['q' => 'Demo Apelido'], 'PHPSESSID=' . $sessaoRecepcao);
    verificar_autopreenchimento_teste(strpos($varias['corpo'], 'João Demo Apelido') !== false, 'várias palavras são combinadas com AND', $falhas, $total);
    $escapado = autopreenchimento_pedido_api($base, 'encarregado', ['q' => '%_\\'], 'PHPSESSID=' . $sessaoRecepcao);
    $escapadoJson = json_decode($escapado['corpo'], true);
    $encontrouEscape = false;
    foreach (($escapadoJson['sugestoes'] ?? []) as $sugestao) {
        if (strpos($sugestao['rotulo'] ?? '', 'Demo %_\\ Literal') !== false) $encontrouEscape = true;
    }
    verificar_autopreenchimento_teste($encontrouEscape, '%, _ e barra invertida são literais na pesquisa', $falhas, $total);
    $limite = autopreenchimento_pedido_api($base, 'encarregado', ['q' => 'Demo Limite ' . $tag], 'PHPSESSID=' . $sessaoRecepcao);
    $limiteJson = json_decode($limite['corpo'], true);
    verificar_autopreenchimento_teste($limite['status'] === 200 && count($limiteJson['sugestoes'] ?? []) === 10, 'sugestões limitadas a 10', $falhas, $total);

    $detalhe = autopreenchimento_pedido_api($base, 'crianca', ['id' => (string) $childId], 'PHPSESSID=' . $sessaoRecepcao);
    $detalheJson = json_decode($detalhe['corpo'], true);
    verificar_autopreenchimento_teste(
        $detalhe['status'] === 200
            && ($detalheJson['perfil']['encarregado_nome'] ?? '') === $guardianDados['nome']
            && (int) ($detalheJson['perfil']['encarregado_perfil_id'] ?? 0) === $guardianId
            && ($detalheJson['perfil']['data_nascimento'] ?? '') === '2022-05-04',
        'detalhe contém apenas campos fictícios e a ligação do encarregado',
        $falhas,
        $total
    );

    $nomeReal = 'Real Não Catálogo ' . $tag;
    $stmt = $pdo->prepare('INSERT INTO encarregados (nome,parentesco,telefone,ativo) VALUES (?,?,?,TRUE)');
    $stmt->execute([$nomeReal, 'Mãe', '900300001']);
    $realGuardianId = (int) $pdo->lastInsertId();
    $idsEncarregadosReais[] = $realGuardianId;
    $stmt = $pdo->prepare('INSERT INTO criancas (numero_processo,nome,data_nascimento,sexo,encarregado_id,ativo) VALUES (?,?,?,?,?,TRUE)');
    $stmt->execute(['DA' . $tag, $nomeReal, '2022-01-01', 'F', $realGuardianId]);
    $idsCriancasReais[] = (int) $pdo->lastInsertId();
    $realNoCatalogo = autopreenchimento_pedido_api($base, 'crianca', ['q' => 'Real Não Catálogo ' . $tag], 'PHPSESSID=' . $sessaoRecepcao);
    $realJson = json_decode($realNoCatalogo['corpo'], true);
    verificar_autopreenchimento_teste(
        $realNoCatalogo['status'] === 200 && empty($realJson['sugestoes']),
        'API não pesquisa crianças/encarregados reais',
        $falhas,
        $total
    );

    autopreenchimento_alterar_estado($pdo, $middleId, 0, $idsUtilizadores[0]);
    $eliminado = autopreenchimento_pedido_api($base, 'encarregado', ['id' => (string) $middleId], 'PHPSESSID=' . $sessaoRecepcao);
    verificar_autopreenchimento_teste($eliminado['status'] === 404, 'perfil eliminado não é devolvido', $falhas, $total);
    autopreenchimento_alterar_estado($pdo, $middleId, 1, $idsUtilizadores[0]);
    $restaurado = autopreenchimento_pedido_api($base, 'encarregado', ['id' => (string) $middleId], 'PHPSESSID=' . $sessaoRecepcao);
    verificar_autopreenchimento_teste($restaurado['status'] === 200, 'perfil restaurado volta a ser devolvido', $falhas, $total);
    $stmt = $pdo->prepare('UPDATE perfis_demo SET ativo=0 WHERE id=?');
    $stmt->execute([$middleId]);
    $inactivo = autopreenchimento_pedido_api($base, 'encarregado', ['id' => (string) $middleId], 'PHPSESSID=' . $sessaoRecepcao);
    verificar_autopreenchimento_teste($inactivo['status'] === 404, 'perfil inactivo não é devolvido', $falhas, $total);
    $stmt = $pdo->prepare('UPDATE perfis_demo SET ativo=1 WHERE id=?');
    $stmt->execute([$middleId]);

    $antesEdicao = autopreenchimento_obter($pdo, $specialId);
    $dadosEdicao = $antesEdicao;
    $dadosEdicao['nome'] = $antesEdicao['nome'] . ' Editado';
    autopreenchimento_guardar($pdo, $dadosEdicao, $specialId, $idsUtilizadores[0]);
    $duplicadoId = autopreenchimento_guardar($pdo, [
        'tipo' => 'encarregado', 'nome' => 'Duplicado ' . $tag,
        'parentesco' => $antesEdicao['parentesco'], 'telefone' => '900400001', 'origem' => 'manual',
    ], 0, $idsUtilizadores[0]);
    $idsPerfis[] = $duplicadoId;
    autopreenchimento_alterar_estado($pdo, $duplicadoId, 0, $idsUtilizadores[0]);
    autopreenchimento_alterar_estado($pdo, $duplicadoId, 1, $idsUtilizadores[0]);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM auditoria WHERE entidade='perfis_demo' AND entidade_id=?");
    $stmt->execute([$specialId]);
    verificar_autopreenchimento_teste((int) $stmt->fetchColumn() >= 2, 'edição e duplicação geram auditoria', $falhas, $total);
    $stmt->execute([$duplicadoId]);
    verificar_autopreenchimento_teste((int) $stmt->fetchColumn() >= 3, 'criação, eliminação e restauração geram auditoria', $falhas, $total);

    $cabecalhoCsv = "tipo;nome;data_nascimento;sexo;encarregado_nome;parentesco;telefone;telefone_alt;morada;bairro_nome\r\n";
    $nomeImportado = 'Encarregado Importado ' . $tag;
    $csvValido = "\xEF\xBB\xBF" . $cabecalhoCsv
        . 'encarregado;' . $nomeImportado . ';;;;Mãe;900500001;900500002;"Rua; fictícia";Bairro CSV' . "\r\n"
        . 'crianca;Criança Importada ' . $tag . ';2022-06-01;F;' . $nomeImportado . ';;;;;' . "\r\n";
    $analiseCsv = autopreenchimento_csv_analisar($csvValido, $pdo);
    verificar_autopreenchimento_teste(!$analiseCsv['erros'] && count($analiseCsv['linhas']) === 2, 'CSV UTF-8 BOM, separador ; e aspas analisados', $falhas, $total);
    if (!$analiseCsv['erros']) {
        verificar_autopreenchimento_teste(autopreenchimento_importar_lote($pdo, $analiseCsv['linhas'], $idsUtilizadores[0]) === 2, 'lote CSV válido importado numa transacção', $falhas, $total);
        $stmt = $pdo->prepare('SELECT id FROM perfis_demo WHERE nome IN (?,?)');
        $stmt->execute([$nomeImportado, 'Criança Importada ' . $tag]);
        $idsPerfis = array_merge($idsPerfis, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }
    $csvInvalido = $cabecalhoCsv . "encarregado;Sem Telefone;;;;Mãe;;;;;\r\n";
    $analiseInvalida = autopreenchimento_csv_analisar($csvInvalido, $pdo);
    verificar_autopreenchimento_teste((bool) $analiseInvalida['erros'], 'CSV inválido reporta linhas antes de gravar', $falhas, $total);
    $csvGrande = autopreenchimento_csv_analisar(str_repeat('x', 2097153), $pdo);
    verificar_autopreenchimento_teste(strpos(implode(' ', $csvGrande['erros']), '2 MB') !== false, 'limite de tamanho CSV aplicado', $falhas, $total);
    $csvEncodingInvalido = autopreenchimento_csv_analisar("\xFF\xFE", $pdo);
    verificar_autopreenchimento_teste(strpos(implode(' ', $csvEncodingInvalido['erros']), 'UTF-8') !== false, 'CSV com codificação inválida é recusado', $falhas, $total);
    $csvDemasiadasLinhas = $cabecalhoCsv . str_repeat("encarregado;X; ; ; ;Mãe;900000000;;;;\r\n", 501);
    $analiseLimiteLinhas = autopreenchimento_csv_analisar($csvDemasiadasLinhas, $pdo);
    verificar_autopreenchimento_teste(strpos(implode(' ', $analiseLimiteLinhas['erros']), '500 linhas') !== false, 'limite de linhas CSV aplicado', $falhas, $total);

    $nomeRollback = 'Rollback Importação ' . $tag;
    $rollback = false;
    try {
        autopreenchimento_importar_lote($pdo, [
            ['tipo'=>'encarregado','nome'=>$nomeRollback,'parentesco'=>'Mãe','telefone'=>'900600001','origem'=>'importacao'],
            ['tipo'=>'crianca','nome'=>'Criança Rollback ' . $tag,'data_nascimento'=>'2022-01-01','sexo'=>'M','encarregado_nome'=>'Encarregado inexistente','origem'=>'importacao'],
        ], $idsUtilizadores[0]);
    } catch (RuntimeException $erro) {
        $rollback = true;
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM perfis_demo WHERE nome=?');
    $stmt->execute([$nomeRollback]);
    verificar_autopreenchimento_teste($rollback && (int) $stmt->fetchColumn() === 0, 'falha no lote reverte a transacção inteira', $falhas, $total);

    $gestaoCookie = $pasta . '/gestao.txt';
    $loginGestao = autopreenchimento_login_gestao($base, $utilizadores['administrador'], $passwords['administrador'], $gestaoCookie);
    verificar_autopreenchimento_teste($loginGestao['status'] === 302, 'administrador inicia sessão independente da gestão', $falhas, $total);
    $paginaGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie);
    verificar_autopreenchimento_teste($paginaGestao['status'] === 200 && strpos($paginaGestao['corpo'], 'Catálogo de demonstração') !== false, 'página de gestão autorizada abre HTTP ' . $paginaGestao['status'] . ' ' . substr($paginaGestao['corpo'], 0, 300), $falhas, $total);
    $tokenGestao = csrf_do_html($paginaGestao['corpo']);
    $semCsrfGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie, [
        'accao'=>'alternar_flag','ativo'=>'0',
    ]);
    $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave=?');
    $stmt->execute(['autopreenchimento_ativo']);
    verificar_autopreenchimento_teste($semCsrfGestao['status'] === 302 && $stmt->fetchColumn() === '1', 'POST de gestão sem CSRF é recusado sem alterar a flag', $falhas, $total);
    $desligarGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie, [
        'csrf_token'=>$tokenGestao,'accao'=>'alternar_flag','ativo'=>'0',
    ]);
    $stmt->execute(['autopreenchimento_ativo']);
    verificar_autopreenchimento_teste($desligarGestao['status'] === 302 && $stmt->fetchColumn() === '0', 'gestão alterna flag e regista auditoria', $falhas, $total);
    $paginaGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie);
    $tokenGestao = csrf_do_html($paginaGestao['corpo']);
    $ligarGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie, [
        'csrf_token'=>$tokenGestao,'accao'=>'alternar_flag','ativo'=>'1',
    ]);
    verificar_autopreenchimento_teste($ligarGestao['status'] === 302, 'gestão volta a activar a flag', $falhas, $total);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM auditoria WHERE entidade='configuracoes' AND campo='autopreenchimento_ativo' AND utilizador_id=?");
    $stmt->execute([$idsUtilizadores[0]]);
    verificar_autopreenchimento_teste((int) $stmt->fetchColumn() >= 2, 'alterações da flag ficam auditadas', $falhas, $total);
    $nomeGestao = 'Gestão Catálogo ' . $tag;
    $criarGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie, [
        'csrf_token'=>$tokenGestao,'accao'=>'guardar','id'=>'0','tipo'=>'encarregado',
        'nome'=>$nomeGestao,'parentesco'=>'Mãe','telefone'=>'900700001','origem'=>'manual',
    ]);
    $stmt = $pdo->prepare('SELECT id FROM perfis_demo WHERE nome=?');
    $stmt->execute([$nomeGestao]);
    $idGestao = (int) $stmt->fetchColumn();
    if ($idGestao) $idsPerfis[] = $idGestao;
    verificar_autopreenchimento_teste($criarGestao['status'] === 302 && $idGestao > 0, 'gestão cria perfil protegido por CSRF', $falhas, $total);
    if ($idGestao > 0) {
        $editarPagina = pedido_http_teste($base . '/gestao/autopreenchimento.php?editar=' . $idGestao, $gestaoCookie);
        $tokenGestao = csrf_do_html($editarPagina['corpo']);
        $editarGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie, [
            'csrf_token'=>$tokenGestao,'accao'=>'guardar','id'=>(string) $idGestao,'tipo'=>'encarregado',
            'nome'=>$nomeGestao . ' Editado','parentesco'=>'Mãe','telefone'=>'900700001','origem'=>'manual',
        ]);
        verificar_autopreenchimento_teste($editarGestao['status'] === 302, 'gestão edita perfil', $falhas, $total);
        $paginaGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie);
        $tokenGestao = csrf_do_html($paginaGestao['corpo']);
        $eliminarGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie, [
            'csrf_token'=>$tokenGestao,'accao'=>'eliminar','id'=>(string) $idGestao,
        ]);
        verificar_autopreenchimento_teste($eliminarGestao['status'] === 302, 'gestão elimina logicamente perfil', $falhas, $total);
        $paginaGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php?estado=eliminados', $gestaoCookie);
        $tokenGestao = csrf_do_html($paginaGestao['corpo']);
        $restaurarGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie, [
            'csrf_token'=>$tokenGestao,'accao'=>'restaurar','id'=>(string) $idGestao,
        ]);
        verificar_autopreenchimento_teste($restaurarGestao['status'] === 302, 'gestão restaura perfil logicamente eliminado', $falhas, $total);
        $duplicarPagina = pedido_http_teste($base . '/gestao/autopreenchimento.php?duplicar=' . $idGestao, $gestaoCookie);
        $tokenGestao = csrf_do_html($duplicarPagina['corpo']);
        $nomeDuplicadoGestao = $nomeGestao . ' Variação';
        $duplicarGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie, [
            'csrf_token'=>$tokenGestao,'accao'=>'guardar','id'=>'0','tipo'=>'encarregado',
            'nome'=>$nomeDuplicadoGestao,'parentesco'=>'Mãe','telefone'=>'900700002','origem'=>'manual',
        ]);
        $stmt = $pdo->prepare('SELECT id FROM perfis_demo WHERE nome=?');
        $stmt->execute([$nomeDuplicadoGestao]);
        $idDuplicadoGestao = (int) $stmt->fetchColumn();
        if ($idDuplicadoGestao) $idsPerfis[] = $idDuplicadoGestao;
        verificar_autopreenchimento_teste($duplicarGestao['status'] === 302 && $idDuplicadoGestao > 0, 'gestão duplica um perfil para criar uma variação', $falhas, $total);
    }

    $pesquisaGestao = pedido_http_teste(
        $base . '/api/pesquisa.php?modulo=perfis_demo&q=' . rawurlencode($tag),
        $gestaoCookie
    );
    verificar_autopreenchimento_teste($pesquisaGestao['status'] === 200, 'gestão reutiliza pesquisa dinâmica autorizada', $falhas, $total);

    $rateCookie = $cookies['recepcao'];
    $limiteRecebido = false;
    for ($i = 0; $i < 125; $i++) {
        $resposta = autopreenchimento_pedido_api($base, 'encarregado', ['q' => 'Demo'], $rateCookie);
        if ($resposta['status'] === 429) {
            $limiteRecebido = true;
            break;
        }
    }
    verificar_autopreenchimento_teste($limiteRecebido, 'rate limit por sessão devolve 429 JSON', $falhas, $total);
} catch (Throwable $erro) {
    $falhas++;
    fwrite(STDERR, "ERRO: {$erro->getMessage()}\n");
} finally {
    try {
        if ($idsCriancasReais) {
            $placeholders = implode(',', array_fill(0, count($idsCriancasReais), '?'));
            $stmt = $pdo->prepare("DELETE FROM criancas WHERE id IN ({$placeholders})");
            $stmt->execute($idsCriancasReais);
        }
        if ($idsEncarregadosReais) {
            $placeholders = implode(',', array_fill(0, count($idsEncarregadosReais), '?'));
            $stmt = $pdo->prepare("DELETE FROM encarregados WHERE id IN ({$placeholders})");
            $stmt->execute($idsEncarregadosReais);
        }
        if ($idsPerfis) {
            $idsPerfis = array_values(array_unique(array_filter(array_map('intval', $idsPerfis))));
            $children = [];
            foreach ($idsPerfis as $idPerfil) {
                $stmt = $pdo->prepare('SELECT id FROM perfis_demo WHERE encarregado_perfil_id=?');
                $stmt->execute([$idPerfil]);
                $children = array_merge($children, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
            }
            $todosIds = array_values(array_unique(array_merge($idsPerfis, $children)));
            $placeholders = implode(',', array_fill(0, count($todosIds), '?'));
            $stmt = $pdo->prepare("DELETE FROM perfis_demo WHERE id IN ({$placeholders}) AND tipo='crianca'");
            $stmt->execute($todosIds);
            $stmt = $pdo->prepare("DELETE FROM perfis_demo WHERE id IN ({$placeholders}) AND tipo='encarregado'");
            $stmt->execute($todosIds);
            $stmt = $pdo->prepare("DELETE FROM auditoria WHERE entidade='perfis_demo' AND entidade_id IN ({$placeholders})");
            $stmt->execute($todosIds);
        }
        if ($configOriginal === null) {
            $stmt = $pdo->prepare("DELETE FROM configuracoes WHERE chave='autopreenchimento_ativo'");
            $stmt->execute();
        } else {
            autopreenchimento_guardar_config_teste($pdo, $configOriginal);
        }
        if ($idsUtilizadores) {
            $placeholders = implode(',', array_fill(0, count($idsUtilizadores), '?'));
            $stmt = $pdo->prepare("DELETE FROM auditoria WHERE utilizador_id IN ({$placeholders})");
            $stmt->execute($idsUtilizadores);
            $stmt = $pdo->prepare("DELETE FROM utilizadores WHERE id IN ({$placeholders})");
            $stmt->execute($idsUtilizadores);
        }
        if ($utilizadores) {
            $placeholders = implode(',', array_fill(0, count($utilizadores), '?'));
            $stmt = $pdo->prepare("DELETE FROM login_tentativas WHERE utilizador IN ({$placeholders})");
            $stmt->execute(array_values($utilizadores));
        }
    } catch (Throwable $erroLimpeza) {
        $falhas++;
        fwrite(STDERR, "ERRO na limpeza dos dados demo.*: {$erroLimpeza->getMessage()}\n");
    }
    foreach (glob($pasta . '/*.txt') ?: [] as $ficheiro) unlink($ficheiro);
    if (is_dir($pasta)) rmdir($pasta);
}

fwrite($falhas === 0 ? STDOUT : STDERR, "Autopreenchimento: {$total} verificações, {$falhas} falhas.\n");
exit($falhas === 0 ? 0 : 1);
