<?php
/**
 * Testes do endpoint que cria/reutiliza o encarregado de um perfil infantil demo.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/autopreenchimento.php';

function verificar_criar_encarregado_teste($condicao, $descricao, &$falhas, &$total) {
    $total++;
    if (!$condicao) {
        $falhas++;
        fwrite(STDERR, "FALHA: {$descricao}\n");
    }
}

function criar_encarregado_pedido_teste($base, $cookie, array $dados) {
    return pedido_http_teste($base . '/api/autopreenchimento_criar_encarregado.php', $cookie, $dados);
}

function criar_encarregado_flag_teste(PDO $pdo, $valor) {
    $stmt = $pdo->prepare(
        "INSERT INTO configuracoes (chave,valor,descricao) VALUES ('autopreenchimento_ativo',?,'Configuração temporária de teste')
         ON DUPLICATE KEY UPDATE valor=VALUES(valor)"
    );
    $stmt->execute([$valor]);
}

$falhas = 0;
$total = 0;
$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtolower(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_autopreenchimento_criar_' . $tag;
mkdir($pasta);
$pdo = conexao_teste_root();
$idsUtilizadores = [];
$utilizadores = [];
$passwords = [];
$cookies = [];
$idsPerfis = [];
$idsEncarregadosReais = [];
$configOriginal = null;
$perfilDados = [];

try {
    $stmt = $pdo->prepare("SHOW TABLES LIKE 'perfis_demo'");
    $stmt->execute();
    verificar_criar_encarregado_teste((bool) $stmt->fetchColumn(), 'migração perfis_demo aplicada', $falhas, $total);

    $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave=? LIMIT 1');
    $stmt->execute(['autopreenchimento_ativo']);
    $valorOriginal = $stmt->fetchColumn();
    $configOriginal = $valorOriginal === false ? null : (string) $valorOriginal;

    foreach (['administrador', 'enfermeiro', 'recepcao', 'responsavel_stock'] as $perfil) {
        $nome = 'teste.auto.autocriar.' . $tag . '.' . $perfil;
        $utilizadores[$perfil] = $nome;
        $passwords[$perfil] = bin2hex(random_bytes(16));
        $idsUtilizadores[$perfil] = criar_utilizador_teste($pdo, $nome, $perfil, $passwords[$perfil]);
        $cookies[$perfil] = $pasta . '/' . $perfil . '.txt';
        $login = login_http_teste($base, $nome, $passwords[$perfil], $cookies[$perfil]);
        verificar_criar_encarregado_teste($login['status'] === 302, 'login de teste: ' . $perfil, $falhas, $total);
    }

    $paginaFormulario = pedido_http_teste($base . '/encarregado_form.php', $cookies['recepcao']);
    $csrf = csrf_do_html($paginaFormulario['corpo']);
    verificar_criar_encarregado_teste($paginaFormulario['status'] === 200 && $csrf !== '', 'token CSRF obtido no formulário autorizado', $falhas, $total);

    $idsPerfis[] = autopreenchimento_guardar($pdo, [
        'tipo' => 'encarregado',
        'nome' => 'Demo Autocriar Duplicado ' . $tag,
        'parentesco' => 'Mãe',
        'telefone' => '900810001',
        'telefone_alt' => '900810002',
        'morada' => 'Rua demo autocriar, 1',
        'bairro_nome' => '',
        'origem' => 'manual',
    ], 0, $idsUtilizadores['administrador']);
    $perfilDados['duplicado'] = [
        'id_encarregado_demo' => $idsPerfis[0],
        'nome' => 'Demo Autocriar Duplicado ' . $tag,
        'telefone' => '900810001',
    ];
    $idsPerfis[] = autopreenchimento_guardar($pdo, [
        'tipo' => 'crianca',
        'nome' => 'Demo Criança Duplicado ' . $tag,
        'data_nascimento' => '2022-01-03',
        'sexo' => 'F',
        'encarregado_perfil_id' => $perfilDados['duplicado']['id_encarregado_demo'],
        'origem' => 'manual',
    ], 0, $idsUtilizadores['administrador']);
    $perfilDados['duplicado']['id_crianca_demo'] = $idsPerfis[1];

    $idsPerfis[] = autopreenchimento_guardar($pdo, [
        'tipo' => 'encarregado',
        'nome' => 'Demo Autocriar Novo ' . $tag,
        'parentesco' => 'Avó',
        'telefone' => '900810101',
        'telefone_alt' => '900810102',
        'morada' => 'Rua demo autocriar, 2',
        'bairro_nome' => '',
        'origem' => 'manual',
    ], 0, $idsUtilizadores['administrador']);
    $perfilDados['novo'] = [
        'id_encarregado_demo' => $idsPerfis[2],
        'nome' => 'Demo Autocriar Novo ' . $tag,
        'telefone' => '900810101',
    ];
    $idsPerfis[] = autopreenchimento_guardar($pdo, [
        'tipo' => 'crianca',
        'nome' => 'Demo Criança Nova ' . $tag,
        'data_nascimento' => '2021-06-07',
        'sexo' => 'M',
        'encarregado_perfil_id' => $perfilDados['novo']['id_encarregado_demo'],
        'origem' => 'manual',
    ], 0, $idsUtilizadores['administrador']);
    $perfilDados['novo']['id_crianca_demo'] = $idsPerfis[3];

    $stmt = $pdo->prepare('INSERT INTO encarregados (nome,parentesco,telefone,telefone_alt,morada,ativo,criado_por_id) VALUES (?,?,?,?,?,TRUE,?)');
    $stmt->execute([
        $perfilDados['duplicado']['nome'],
        'Mãe',
        $perfilDados['duplicado']['telefone'],
        null,
        'Rua de teste',
        $idsUtilizadores['administrador'],
    ]);
    $idRealDuplicado = (int) $pdo->lastInsertId();
    $idsEncarregadosReais[] = $idRealDuplicado;

    criar_encarregado_flag_teste($pdo, '1');
    $pedidoSemSessao = criar_encarregado_pedido_teste($base, $pasta . '/sem-sessao.txt', [
        'id' => (string) $perfilDados['duplicado']['id_crianca_demo'],
        'csrf_token' => $csrf,
    ]);
    verificar_criar_encarregado_teste(
        $pedidoSemSessao['status'] === 401 && is_array(json_decode($pedidoSemSessao['corpo'], true)),
        'sem sessão recebe 401 JSON',
        $falhas,
        $total
    );

    foreach (['administrador', 'enfermeiro', 'recepcao', 'responsavel_stock'] as $perfil) {
        $resposta = criar_encarregado_pedido_teste($base, $cookies[$perfil], [
            'id' => (string) $perfilDados['duplicado']['id_crianca_demo'],
            'csrf_token' => $csrf,
        ]);
        $esperado = $perfil === 'recepcao' ? 200 : 403;
        verificar_criar_encarregado_teste(
            $resposta['status'] === $esperado && is_array(json_decode($resposta['corpo'], true)),
            'autorização para perfil existente ' . $perfil . ' (HTTP ' . $esperado . ')',
            $falhas,
            $total
        );
    }

    $sessaoRecepcao = $cookies['recepcao'];
    $respostaDuplicado = criar_encarregado_pedido_teste($base, $sessaoRecepcao, [
        'id' => (string) $perfilDados['duplicado']['id_crianca_demo'],
        'csrf_token' => $csrf,
    ]);
    $jsonDuplicado = json_decode($respostaDuplicado['corpo'], true);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM encarregados WHERE nome=? AND telefone=? AND ativo=1 AND eliminado_em IS NULL');
    $stmt->execute([$perfilDados['duplicado']['nome'], $perfilDados['duplicado']['telefone']]);
    verificar_criar_encarregado_teste(
        $respostaDuplicado['status'] === 200
            && (int) ($jsonDuplicado['encarregado']['id'] ?? 0) === $idRealDuplicado
            && !empty($jsonDuplicado['encarregado']['existente'])
            && (int) $stmt->fetchColumn() === 1,
        'duplicado por nome e telefone devolve o existente sem criar outro',
        $falhas,
        $total
    );
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM auditoria WHERE entidade='encarregados' AND entidade_id=? AND acao='reutilizar' AND campo='perfil_demo_origem' AND valor_novo=? AND utilizador_id=?");
    $stmt->execute([$idRealDuplicado, (string) $perfilDados['duplicado']['id_crianca_demo'], $idsUtilizadores['recepcao']]);
    verificar_criar_encarregado_teste((int) $stmt->fetchColumn() >= 2, 'reutilização fica auditada com utilizador e perfil de origem', $falhas, $total);

    criar_encarregado_flag_teste($pdo, '0');
    $flagDesligada = criar_encarregado_pedido_teste($base, $sessaoRecepcao, [
        'id' => (string) $perfilDados['novo']['id_crianca_demo'],
        'csrf_token' => $csrf,
    ]);
    verificar_criar_encarregado_teste(
        $flagDesligada['status'] === 404 && is_array(json_decode($flagDesligada['corpo'], true)),
        'flag desligada impede criação e responde 404 JSON',
        $falhas,
        $total
    );
    criar_encarregado_flag_teste($pdo, '1');

    $tokenInvalido = criar_encarregado_pedido_teste($base, $sessaoRecepcao, [
        'id' => (string) $perfilDados['novo']['id_crianca_demo'],
        'csrf_token' => 'token-invalido',
    ]);
    verificar_criar_encarregado_teste($tokenInvalido['status'] === 403, 'CSRF inválido é recusado', $falhas, $total);
    $camposExtra = criar_encarregado_pedido_teste($base, $sessaoRecepcao, [
        'id' => (string) $perfilDados['novo']['id_crianca_demo'],
        'csrf_token' => $csrf,
        'nome' => 'Não confiar no cliente',
    ]);
    verificar_criar_encarregado_teste($camposExtra['status'] === 400, 'endpoint rejeita dados de perfil enviados pelo cliente', $falhas, $total);
    $idInvalido = criar_encarregado_pedido_teste($base, $sessaoRecepcao, ['id' => 'x', 'csrf_token' => $csrf]);
    verificar_criar_encarregado_teste($idInvalido['status'] === 400, 'identificador inválido recebe 400 JSON', $falhas, $total);
    $idInexistente = criar_encarregado_pedido_teste($base, $sessaoRecepcao, ['id' => '999999999', 'csrf_token' => $csrf]);
    verificar_criar_encarregado_teste($idInexistente['status'] === 404, 'perfil infantil inexistente recebe 404 JSON', $falhas, $total);
    $idNaoCrianca = criar_encarregado_pedido_teste($base, $sessaoRecepcao, [
        'id' => (string) $perfilDados['novo']['id_encarregado_demo'],
        'csrf_token' => $csrf,
    ]);
    verificar_criar_encarregado_teste($idNaoCrianca['status'] === 404, 'perfil que não é criança não pode seleccionar encarregado', $falhas, $total);

    $criarNovo = criar_encarregado_pedido_teste($base, $sessaoRecepcao, [
        'id' => (string) $perfilDados['novo']['id_crianca_demo'],
        'csrf_token' => $csrf,
    ]);
    $jsonNovo = json_decode($criarNovo['corpo'], true);
    $idRealNovo = (int) ($jsonNovo['encarregado']['id'] ?? 0);
    if ($idRealNovo > 0) $idsEncarregadosReais[] = $idRealNovo;
    $stmt = $pdo->prepare('SELECT nome, parentesco, telefone, telefone_alt, morada, criado_por_id FROM encarregados WHERE id=?');
    $stmt->execute([$idRealNovo]);
    $dadosCriados = $stmt->fetch();
    verificar_criar_encarregado_teste(
        $criarNovo['status'] === 200
            && $idRealNovo > 0
            && ($dadosCriados['nome'] ?? '') === $perfilDados['novo']['nome']
            && ($dadosCriados['parentesco'] ?? '') === 'Avó'
            && ($dadosCriados['telefone'] ?? '') === $perfilDados['novo']['telefone']
            && ($dadosCriados['telefone_alt'] ?? '') === '900810102'
            && ($dadosCriados['morada'] ?? '') === 'Rua demo autocriar, 2'
            && (int) ($dadosCriados['criado_por_id'] ?? 0) === $idsUtilizadores['recepcao']
            && empty($jsonNovo['encarregado']['existente']),
        'encarregado novo criado usando os dados do catálogo',
        $falhas,
        $total
    );
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM auditoria WHERE entidade='encarregados' AND entidade_id=? AND acao='criar' AND campo='perfil_demo_origem' AND valor_novo=? AND utilizador_id=?");
    $stmt->execute([$idRealNovo, (string) $perfilDados['novo']['id_crianca_demo'], $idsUtilizadores['recepcao']]);
    verificar_criar_encarregado_teste((int) $stmt->fetchColumn() === 1, 'criação fica auditada com utilizador e perfil de origem', $falhas, $total);
} catch (Throwable $erro) {
    $falhas++;
    fwrite(STDERR, "ERRO: {$erro->getMessage()}\n");
} finally {
    try {
        if ($idsPerfis) {
            $idsPerfis = array_values(array_unique(array_filter(array_map('intval', $idsPerfis))));
            $placeholders = implode(',', array_fill(0, count($idsPerfis), '?'));
            $stmt = $pdo->prepare("DELETE FROM perfis_demo WHERE id IN ({$placeholders}) AND tipo='crianca'");
            $stmt->execute($idsPerfis);
            $stmt = $pdo->prepare("DELETE FROM auditoria WHERE entidade='perfis_demo' AND entidade_id IN ({$placeholders})");
            $stmt->execute($idsPerfis);
            $stmt = $pdo->prepare("DELETE FROM perfis_demo WHERE id IN ({$placeholders}) AND tipo='encarregado'");
            $stmt->execute($idsPerfis);
        }
        if ($idsEncarregadosReais) {
            $idsEncarregadosReais = array_values(array_unique(array_filter(array_map('intval', $idsEncarregadosReais))));
            $placeholders = implode(',', array_fill(0, count($idsEncarregadosReais), '?'));
            $stmt = $pdo->prepare("DELETE FROM auditoria WHERE entidade='encarregados' AND entidade_id IN ({$placeholders})");
            $stmt->execute($idsEncarregadosReais);
            $stmt = $pdo->prepare("DELETE FROM encarregados WHERE id IN ({$placeholders})");
            $stmt->execute($idsEncarregadosReais);
        }
        if ($configOriginal === null) {
            $stmt = $pdo->prepare("DELETE FROM configuracoes WHERE chave='autopreenchimento_ativo'");
            $stmt->execute();
        } else {
            criar_encarregado_flag_teste($pdo, $configOriginal);
        }
        if ($idsUtilizadores) {
            $ids = array_values($idsUtilizadores);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM auditoria WHERE utilizador_id IN ({$placeholders})");
            $stmt->execute($ids);
            $stmt = $pdo->prepare("DELETE FROM utilizadores WHERE id IN ({$placeholders})");
            $stmt->execute($ids);
        }
        if ($utilizadores) {
            $nomes = array_values($utilizadores);
            $placeholders = implode(',', array_fill(0, count($nomes), '?'));
            $stmt = $pdo->prepare("DELETE FROM login_tentativas WHERE utilizador IN ({$placeholders})");
            $stmt->execute($nomes);
        }
    } catch (Throwable $erroLimpeza) {
        $falhas++;
        fwrite(STDERR, "ERRO na limpeza dos dados demo.*: {$erroLimpeza->getMessage()}\n");
    }
    foreach (glob($pasta . '/*.txt') ?: [] as $ficheiro) unlink($ficheiro);
    if (is_dir($pasta)) rmdir($pasta);
}

fwrite($falhas === 0 ? STDOUT : STDERR, "Criar encarregado demo: {$total} verificações, {$falhas} falhas.\n");
exit($falhas === 0 ? 0 : 1);
