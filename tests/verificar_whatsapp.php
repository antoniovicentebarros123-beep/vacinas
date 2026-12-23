<?php
/**
 * Testes da preparação manual de contactos WhatsApp.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/whatsapp.php';

function whatsapp_pedido_ajax_teste($url, $cookie, array $dados) {
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($dados),
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'X-Requested-With: XMLHttpRequest',
        ],
    ]);
    $corpo = curl_exec($curl);
    $resultado = [
        'status' => (int) curl_getinfo($curl, CURLINFO_HTTP_CODE),
        'cabecalhos' => '',
        'corpo' => $corpo === false ? '' : $corpo,
        'erro' => curl_error($curl),
    ];
    curl_close($curl);
    return $resultado;
}

function whatsapp_definir_configuracao_teste(PDO $pdo, $chave, $valor) {
    $stmt = $pdo->prepare(
        'INSERT INTO configuracoes (chave, valor, descricao)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
    );
    $stmt->execute([$chave, $valor, 'Configuração temporária de teste WhatsApp']);
}

$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtolower(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_whatsapp_' . $tag;
mkdir($pasta);
$pdo = conexao_teste_root();
$falhas = 0;
$total = 0;
$utilizadores = [];
$passwords = [];
$cookies = [];
$bairros = [];
$encarregados = [];
$criancas = [];
$configuracoes = [];
$chavesConfiguracao = [
    'whatsapp_faltosos_ativo',
    'whatsapp_indicativo',
    'whatsapp_mensagem_modelo',
];

try {
    foreach ($chavesConfiguracao as $chave) {
        $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave = ? LIMIT 1');
        $stmt->execute([$chave]);
        $valor = $stmt->fetchColumn();
        $configuracoes[$chave] = $valor === false ? null : (string) $valor;
    }
    whatsapp_definir_configuracao_teste($pdo, 'whatsapp_faltosos_ativo', '1');
    whatsapp_definir_configuracao_teste($pdo, 'whatsapp_indicativo', '244');
    whatsapp_definir_configuracao_teste($pdo, 'whatsapp_mensagem_modelo', 'Olá {primeiro_nome}. Convite do centro.');

    foreach ([
        ['923 123 456', '244923123456'],
        ['+244 923 123 456', '244923123456'],
        ['00244 (923) 123-456', '244923123456'],
        ['000 923 123 456', '244923123456'],
    ] as $caso) {
        verificar_teste(
            whatsapp_normalizar_numero($caso[0]) === $caso[1],
            'normalização de número válido: ' . $caso[0],
            $falhas,
            $total
        );
    }
    foreach ([null, '', '12', '00000000', '923123456789012345'] as $numeroInvalido) {
        verificar_teste(
            whatsapp_normalizar_numero($numeroInvalido) === null,
            'número inválido é recusado',
            $falhas,
            $total
        );
    }
    verificar_teste(
        whatsapp_gerar_mensagem('Olá {primeiro_nome}.', '', 'Ana Silva Demo') === 'Olá Ana.',
        'a mensagem usa apenas o primeiro nome',
        $falhas,
        $total
    );

    foreach (['administrador', 'enfermeiro', 'recepcao', 'responsavel_stock'] as $perfil) {
        $utilizador = 'teste.auto.whatsapp.' . $tag . '.' . $perfil;
        $password = bin2hex(random_bytes(16));
        $utilizadores[$perfil] = [
            'id' => criar_utilizador_teste($pdo, $utilizador, $perfil, $password),
            'utilizador' => $utilizador,
        ];
        $passwords[$perfil] = $password;
        $cookies[$perfil] = $pasta . '\\' . $perfil . '.txt';
    }
    $cookieAnonimo = $pasta . '\\anonimo.txt';

    $stmt = $pdo->prepare('INSERT INTO bairros (nome, ativo) VALUES (?, TRUE)');
    $stmt->execute(['Demo WhatsApp ' . $tag]);
    $bairros[] = (int) $pdo->lastInsertId();

    foreach ([
        ['Ana Silva Demo ' . $tag, '923 123 456'],
        ['Bruno Silva Demo ' . $tag, '123'],
    ] as $indice => $dadosCrianca) {
        $stmt = $pdo->prepare(
            'INSERT INTO encarregados (nome, parentesco, telefone, bairro_id, ativo)
             VALUES (?, ?, ?, ?, TRUE)'
        );
        $stmt->execute([
            'Demo Encarregado ' . $indice . ' ' . $tag,
            'Responsável',
            $dadosCrianca[1],
            $bairros[0],
        ]);
        $encarregadoId = (int) $pdo->lastInsertId();
        $encarregados[] = $encarregadoId;

        $stmt = $pdo->prepare(
            'INSERT INTO criancas
             (numero_processo, numero_cartao, nome, data_nascimento, sexo, encarregado_id, ativo)
             VALUES (?, ?, ?, ?, ?, ?, TRUE)'
        );
        $stmt->execute([
            'PROC-WA-' . strtoupper($tag) . '-' . $indice,
            'DEMO-WA-' . strtoupper($tag) . '-' . $indice,
            $dadosCrianca[0],
            '2019-01-01',
            'F',
            $encarregadoId,
        ]);
        $criancas[] = (int) $pdo->lastInsertId();
    }

    foreach ($utilizadores as $perfil => $dados) {
        $login = login_http_teste($base, $dados['utilizador'], $passwords[$perfil], $cookies[$perfil]);
        verificar_teste($login['status'] === 302, "login demo {$perfil}", $falhas, $total);
    }

    $listaDoTeste = listar_faltosos_recepcao($pdo, [
        'q' => 'PROC-WA-' . strtoupper($tag) . '-0',
        'estado' => 'todos',
    ], 50);
    verificar_teste(
        count($listaDoTeste['registos']) === 1
            && (int) $listaDoTeste['registos'][0]['crianca']['id'] === $criancas[0],
        'a criança de demonstração está na lista de faltosos antes do envio',
        $falhas,
        $total
    );

    $endpoint = $base . '/api/whatsapp_faltoso.php';
    $anonimo = whatsapp_pedido_ajax_teste($endpoint, $cookieAnonimo, [
        'crianca_id' => (string) $criancas[0],
        'csrf_token' => 'sem-sessao',
    ]);
    $jsonAnonimo = json_decode($anonimo['corpo'], true);
    verificar_teste(
        $anonimo['status'] === 401 && is_array($jsonAnonimo) && isset($jsonAnonimo['erro']),
        'sessão inexistente recebe 401 JSON',
        $falhas,
        $total
    );

    $acessos = [
        'administrador' => true,
        'enfermeiro' => true,
        'recepcao' => true,
        'responsavel_stock' => false,
    ];
    foreach ($acessos as $perfil => $permitido) {
        verificar_teste(
            can($perfil, 'whatsapp.preparar') === $permitido,
            "matriz whatsapp.preparar para {$perfil}",
            $falhas,
            $total
        );
        $paginaPainel = pedido_http_teste($base . '/painel.php', $cookies[$perfil]);
        $csrf = csrf_do_html($paginaPainel['corpo']);
        $resposta = whatsapp_pedido_ajax_teste($endpoint, $cookies[$perfil], [
            'crianca_id' => (string) $criancas[0],
            'csrf_token' => $csrf,
        ]);
        $esperado = $permitido ? 200 : 403;
        verificar_teste(
            $resposta['status'] === $esperado,
            "endpoint WhatsApp {$esperado} para {$perfil}",
            $falhas,
            $total
        );
        if ($permitido && $perfil === 'enfermeiro') {
            $dadosResposta = json_decode($resposta['corpo'], true);
            $consultaUrl = [];
            parse_str((string) parse_url($dadosResposta['url'] ?? '', PHP_URL_QUERY), $consultaUrl);
            verificar_teste(
                is_array($dadosResposta)
                    && ($dadosResposta['ok'] ?? false) === true
                    && parse_url($dadosResposta['url'] ?? '', PHP_URL_HOST) === 'wa.me'
                    && ($consultaUrl['text'] ?? '') === 'Olá Ana. Convite do centro.',
                'o link WhatsApp contém apenas o primeiro nome e a mensagem configurada',
                $falhas,
                $total
            );
        } elseif (!$permitido) {
            $dadosErro = json_decode($resposta['corpo'], true);
            verificar_teste(
                is_array($dadosErro) && isset($dadosErro['erro']) && !isset($dadosErro['url']),
                'o acesso negado não devolve um link WhatsApp',
                $falhas,
                $total
            );
        }
    }

    $respostaCsrf = whatsapp_pedido_ajax_teste($endpoint, $cookies['recepcao'], [
        'crianca_id' => (string) $criancas[0],
        'csrf_token' => 'token-invalido',
    ]);
    verificar_teste(
        $respostaCsrf['status'] === 403
            && isset(json_decode($respostaCsrf['corpo'], true)['erro']),
        'token CSRF inválido recebe 403 JSON',
        $falhas,
        $total
    );

    whatsapp_definir_configuracao_teste($pdo, 'whatsapp_faltosos_ativo', '0');
    $painelAdministrador = pedido_http_teste($base . '/painel.php', $cookies['administrador']);
    $respostaFlagDesactivada = whatsapp_pedido_ajax_teste($endpoint, $cookies['administrador'], [
        'crianca_id' => (string) $criancas[0],
        'csrf_token' => csrf_do_html($painelAdministrador['corpo']),
    ]);
    $dadosFlagDesactivada = json_decode($respostaFlagDesactivada['corpo'], true);
    verificar_teste(
        $respostaFlagDesactivada['status'] === 403
            && is_array($dadosFlagDesactivada)
            && isset($dadosFlagDesactivada['erro'])
            && !isset($dadosFlagDesactivada['url']),
        'a flag desactivada bloqueia o envio sem devolver link',
        $falhas,
        $total
    );
    whatsapp_definir_configuracao_teste($pdo, 'whatsapp_faltosos_ativo', '1');

    $painelRecepcao = pedido_http_teste($base . '/painel.php', $cookies['recepcao']);
    $respostaSemJavaScript = pedido_http_teste($endpoint, $cookies['recepcao'], [
        'crianca_id' => (string) $criancas[0],
        'csrf_token' => csrf_do_html($painelRecepcao['corpo']),
    ]);
    verificar_teste(
        $respostaSemJavaScript['status'] === 303
            && strpos($respostaSemJavaScript['cabecalhos'], 'https://wa.me/244923123456') !== false,
        'o formulário sem JavaScript redirecciona para o WhatsApp após registar',
        $falhas,
        $total
    );
    $paginaFaltosos = pedido_http_teste(
        $base . '/faltosos.php?q=' . rawurlencode('PROC-WA-' . strtoupper($tag) . '-1'),
        $cookies['enfermeiro']
    );
    verificar_teste(
        $paginaFaltosos['status'] === 200
            && strpos($paginaFaltosos['corpo'], 'Indisponível: sem telefone válido associado.') !== false,
        'a lista mostra o motivo do botão desactivado para telefone inválido',
        $falhas,
        $total
    );
    preg_match('/<form[^>]*class="whatsapp-preparar-form"[^>]*>.*?<\/form>/s', $paginaFaltosos['corpo'], $formularioWhatsapp);
    verificar_teste(
        isset($formularioWhatsapp[0]) && strpos($formularioWhatsapp[0], '123</') === false,
        'o formulário não expõe o telefone em atributos ou campos',
        $falhas,
        $total
    );

    $paginaRecepcao = pedido_http_teste($base . '/painel.php', $cookies['recepcao']);
    $respostaTelefoneInvalido = whatsapp_pedido_ajax_teste($endpoint, $cookies['recepcao'], [
        'crianca_id' => (string) $criancas[1],
        'csrf_token' => csrf_do_html($paginaRecepcao['corpo']),
    ]);
    $dadosTelefoneInvalido = json_decode($respostaTelefoneInvalido['corpo'], true);
    verificar_teste(
        $respostaTelefoneInvalido['status'] === 400
            && is_array($dadosTelefoneInvalido)
            && isset($dadosTelefoneInvalido['erro'])
            && !isset($dadosTelefoneInvalido['url']),
        'falha de validação não devolve link para abrir o WhatsApp',
        $falhas,
        $total
    );

    $stmt = $pdo->prepare(
        "SELECT id, canal, resultado, utilizador_id, data_contacto, criado_em
         FROM contactos_faltosos
         WHERE crianca_id = ? AND canal = 'whatsapp' AND utilizador_id = ?
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$criancas[0], $utilizadores['enfermeiro']['id']]);
    $contacto = $stmt->fetch(PDO::FETCH_ASSOC);
    $contactoEnfermeiro = (int) ($contacto['id'] ?? 0);
    verificar_teste(
        $contacto
            && $contacto['canal'] === 'whatsapp'
            && $contacto['resultado'] === 'Mensagem preparada'
            && (int) $contacto['utilizador_id'] === $utilizadores['enfermeiro']['id']
            && $contacto['data_contacto'] === date('Y-m-d')
            && !empty($contacto['criado_em']),
        'o contacto regista canal, estado, actor e data/hora',
        $falhas,
        $total
    );
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM auditoria
         WHERE entidade = 'contactos_faltosos' AND entidade_id = ? AND acao = 'criar' AND utilizador_id = ?"
    );
    $stmt->execute([$contactoEnfermeiro, $utilizadores['enfermeiro']['id']]);
    verificar_teste((int) $stmt->fetchColumn() === 1, 'o registo WhatsApp cria uma entrada de auditoria', $falhas, $total);

    $qtdContactos = $pdo->prepare(
        "SELECT COUNT(*) FROM contactos_faltosos
         WHERE crianca_id = ? AND canal = 'whatsapp' AND resultado = 'Mensagem preparada'"
    );
    $qtdContactos->execute([$criancas[1]]);
    verificar_teste((int) $qtdContactos->fetchColumn() === 0, 'telefone inválido não regista contacto', $falhas, $total);

    echo "{$total} verificações, {$falhas} falhas.\n";
} catch (Throwable $erro) {
    fwrite(STDERR, 'ERRO: ' . $erro->getMessage() . "\n");
    $falhas++;
} finally {
    if ($criancas) {
        $stmt = $pdo->prepare(
            'DELETE FROM contactos_faltosos WHERE crianca_id IN (' . implode(',', array_fill(0, count($criancas), '?')) . ')'
        );
        $stmt->execute($criancas);
    }
    foreach ($criancas as $criancaId) {
        $stmt = $pdo->prepare('DELETE FROM criancas WHERE id = ?');
        $stmt->execute([$criancaId]);
    }
    foreach ($encarregados as $encarregadoId) {
        $stmt = $pdo->prepare('DELETE FROM encarregados WHERE id = ?');
        $stmt->execute([$encarregadoId]);
    }
    foreach ($bairros as $bairroId) {
        $stmt = $pdo->prepare('DELETE FROM bairros WHERE id = ?');
        $stmt->execute([$bairroId]);
    }
    foreach ($utilizadores as $dados) {
        limpar_utilizador_teste($pdo, $dados['id'], $dados['utilizador']);
    }
    foreach ($chavesConfiguracao as $chave) {
        if ($configuracoes[$chave] === null) {
            $stmt = $pdo->prepare('DELETE FROM configuracoes WHERE chave = ?');
            $stmt->execute([$chave]);
        } else {
            $stmt = $pdo->prepare('UPDATE configuracoes SET valor = ? WHERE chave = ?');
            $stmt->execute([$configuracoes[$chave], $chave]);
        }
    }
    foreach (glob($pasta . '\\*') ?: [] as $ficheiro) {
        unlink($ficheiro);
    }
    rmdir($pasta);
}

exit($falhas === 0 ? 0 : 1);
