<?php
/**
 * Testes do gerador de famílias do catálogo fictício.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/autopreenchimento.php';

function verificar_gerador_teste($condicao, $descricao, &$falhas, &$total) {
    $total++;
    if (!$condicao) {
        $falhas++;
        fwrite(STDERR, "FALHA: {$descricao}\n");
    }
}

function login_gestao_gerador_teste($base, $utilizador, $password, $cookie) {
    $pagina = pedido_http_teste($base . '/gestao/index.php', $cookie);
    return pedido_http_teste($base . '/gestao/index.php', $cookie, [
        'utilizador' => $utilizador,
        'password' => $password,
        'csrf_token' => csrf_do_html($pagina['corpo']),
    ]);
}

function criar_sessao_gestao_recepcao_teste($utilizadorId, $nome, $cookie) {
    $sessionId = bin2hex(random_bytes(16));
    session_name('VACINAS_GESTAO');
    session_id($sessionId);
    session_start();
    $_SESSION['utilizador_id'] = (int) $utilizadorId;
    $_SESSION['utilizador_nome'] = $nome;
    $_SESSION['utilizador_perfil'] = 'recepcao';
    $_SESSION['ultimo_acesso'] = time();
    session_write_close();
    file_put_contents(
        $cookie,
        "# Netscape HTTP Cookie File\nlocalhost\tFALSE\t/\tFALSE\t0\tVACINAS_GESTAO\t" . $sessionId . "\n"
    );
    return $sessionId;
}

function destruir_sessao_gestao_recepcao_teste($sessionId) {
    session_name('VACINAS_GESTAO');
    session_id($sessionId);
    session_start();
    session_destroy();
}

function limpar_perfis_gerador_teste(PDO $pdo, $utilizadorId) {
    $stmt = $pdo->prepare(
        "SELECT id FROM perfis_demo WHERE criado_por = ? AND tipo = 'crianca'"
    );
    $stmt->execute([(int) $utilizadorId]);
    $criancas = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    if ($criancas) {
        $marcadores = implode(',', array_fill(0, count($criancas), '?'));
        $stmt = $pdo->prepare("DELETE FROM perfis_demo WHERE id IN ({$marcadores})");
        $stmt->execute($criancas);
    }
    $stmt = $pdo->prepare(
        "SELECT id FROM perfis_demo WHERE criado_por = ? AND tipo = 'encarregado'"
    );
    $stmt->execute([(int) $utilizadorId]);
    $encarregados = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    if ($encarregados) {
        $marcadores = implode(',', array_fill(0, count($encarregados), '?'));
        $stmt = $pdo->prepare("DELETE FROM perfis_demo WHERE id IN ({$marcadores})");
        $stmt->execute($encarregados);
    }
}

$falhas = 0;
$total = 0;
$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtolower(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_gerador_' . $tag;
mkdir($pasta);
$pdo = conexao_teste_root();
$idsUtilizadores = [];
$utilizadores = [];
$passwords = [];
$cookies = [];
$sessionIdRecepcao = '';

try {
    $stmt = $pdo->prepare("SHOW TABLES LIKE 'perfis_demo'");
    $stmt->execute();
    verificar_gerador_teste((bool) $stmt->fetchColumn(), 'migração perfis_demo aplicada', $falhas, $total);

    $listas = autopreenchimento_gerador_listas();
    verificar_gerador_teste(
        count($listas['nomes']['M']) >= 20
            && count($listas['nomes']['F']) >= 20
            && count($listas['apelidos']) >= 30,
        'listas internas têm pelo menos 40 nomes próprios e 30 apelidos',
        $falhas,
        $total
    );

    foreach (['administrador', 'recepcao'] as $perfil) {
        $nome = 'teste.auto.gerador.' . $tag . '.' . $perfil;
        $password = bin2hex(random_bytes(16));
        $utilizadores[$perfil] = $nome;
        $passwords[$perfil] = $password;
        $idsUtilizadores[$perfil] = criar_utilizador_teste($pdo, $nome, $perfil, $password);
    }

    verificar_gerador_teste(
        can('administrador', 'autopreenchimento.gerir')
            && !can('recepcao', 'autopreenchimento.gerir'),
        'permissão de gestão continua exclusiva ao administrador',
        $falhas,
        $total
    );

    $gestaoCookie = $pasta . '/admin.txt';
    $cookies[] = $gestaoCookie;
    $loginGestao = login_gestao_gerador_teste(
        $base,
        $utilizadores['administrador'],
        $passwords['administrador'],
        $gestaoCookie
    );
    verificar_gerador_teste($loginGestao['status'] === 302, 'administrador inicia sessão de gestão', $falhas, $total);
    $paginaGestao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $gestaoCookie);
    verificar_gerador_teste(
        $paginaGestao['status'] === 200
            && strpos($paginaGestao['corpo'], 'name="familias"') !== false
            && strpos($paginaGestao['corpo'], 'name="criancas_por_familia"') !== false
            && strpos($paginaGestao['corpo'], 'name="so_encarregados"') !== false
            && strpos($paginaGestao['corpo'], 'name="encarregado_perfil_id"') !== false,
        'página de gestão mostra campos de famílias e seleccionável de encarregado',
        $falhas,
        $total
    );

    $recepcaoCookie = $pasta . '/recepcao_gestao.txt';
    $cookies[] = $recepcaoCookie;
    $sessionIdRecepcao = criar_sessao_gestao_recepcao_teste(
        $idsUtilizadores['recepcao'],
        $utilizadores['recepcao'],
        $recepcaoCookie
    );
    $semPermissao = pedido_http_teste($base . '/gestao/autopreenchimento.php', $recepcaoCookie);
    verificar_gerador_teste($semPermissao['status'] === 403, 'recepção recebe 403 na gestão do catálogo', $falhas, $total);

    $contagemCriancasAntes = (int) $pdo->query('SELECT COUNT(*) FROM criancas')->fetchColumn();
    $contagemEncarregadosAntes = (int) $pdo->query('SELECT COUNT(*) FROM encarregados')->fetchColumn();
    $contagemPerfisAntes = (int) $pdo->query('SELECT COUNT(*) FROM perfis_demo')->fetchColumn();

    $resultado = autopreenchimento_gerar($pdo, 2, 2, false, $idsUtilizadores['administrador']);
    verificar_gerador_teste(
        $resultado['familias'] === 2
            && $resultado['encarregados'] === 2
            && $resultado['criancas'] === 4
            && $resultado['perfis'] === 6,
        'gerador cria duas famílias com dois encarregados e quatro crianças',
        $falhas,
        $total
    );

    $stmt = $pdo->prepare(
        'SELECT id,tipo,nome,data_nascimento,sexo,encarregado_perfil_id,parentesco,
                telefone,telefone_alt,bairro_nome,origem,criado_por
         FROM perfis_demo WHERE criado_por = ? ORDER BY id'
    );
    $stmt->execute([$idsUtilizadores['administrador']]);
    $perfisCriados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $guardians = [];
    $criancasGeradas = [];
    foreach ($perfisCriados as $perfil) {
        if ($perfil['tipo'] === 'encarregado') $guardians[(int) $perfil['id']] = $perfil;
        else $criancasGeradas[] = $perfil;
    }
    verificar_gerador_teste(
        count($perfisCriados) === 6
            && count($guardians) === 2
            && count($criancasGeradas) === 4,
        'todos os perfis gerados ficam ligados ao administrador',
        $falhas,
        $total
    );

    $referenciasValidas = true;
    $datasValidas = true;
    $nomesCoerentes = true;
    $parentescosCoerentes = true;
    $telefonesCoerentes = true;
    $bairrosValidos = true;
    $stmtBairros = $pdo->query(
        'SELECT nome FROM bairros WHERE ativo = 1 AND eliminado_em IS NULL'
    );
    $bairros = array_map('strtolower', $stmtBairros->fetchAll(PDO::FETCH_COLUMN));
    $hoje = new DateTimeImmutable('today');
    $limite = $hoje->modify('-24 months');
    foreach ($criancasGeradas as $crianca) {
        $idEncarregado = (int) $crianca['encarregado_perfil_id'];
        if (!isset($guardians[$idEncarregado])) $referenciasValidas = false;
        $dataCrianca = new DateTimeImmutable($crianca['data_nascimento']);
        if ($dataCrianca < $limite || $dataCrianca > $hoje) $datasValidas = false;
        $nomeCrianca = explode(' ', $crianca['nome']);
        $nomeEncarregado = explode(' ', $guardians[$idEncarregado]['nome']);
        if (count($nomeCrianca) < 2 || count($nomeEncarregado) < 2 || $nomeCrianca[1] !== $nomeEncarregado[1]) {
            $nomesCoerentes = false;
        }
        if (!in_array($nomeCrianca[0], $listas['nomes'][$crianca['sexo']], true)) {
            $nomesCoerentes = false;
        }
        if (!preg_match('/^9\d{2}0000\d{2}$/', $guardians[$idEncarregado]['telefone'])) {
            $telefonesCoerentes = false;
        }
        if (!empty($guardians[$idEncarregado]['telefone_alt'])
            && !preg_match('/^9\d{2}0001\d{2}$/', $guardians[$idEncarregado]['telefone_alt'])) {
            $telefonesCoerentes = false;
        }
        $bairro = strtolower((string) $guardians[$idEncarregado]['bairro_nome']);
        if ($bairro !== '' && !in_array($bairro, $bairros, true)) $bairrosValidos = false;
    }
    foreach ($guardians as $encarregado) {
        $filhos = array_values(array_filter($criancasGeradas, function ($crianca) use ($encarregado) {
            return (int) $crianca['encarregado_perfil_id'] === (int) $encarregado['id'];
        }));
        $sexos = array_column($filhos, 'sexo');
        $esperado = count(array_unique($sexos)) > 1
            ? 'Responsável'
            : ($sexos[0] === 'M' ? 'Pai' : 'Mãe');
        if ($encarregado['parentesco'] !== $esperado) $parentescosCoerentes = false;
        $nomeEncarregado = explode(' ', $encarregado['nome']);
        $sexoEncarregado = $encarregado['parentesco'] === 'Pai' ? 'M' : ($encarregado['parentesco'] === 'Mãe' ? 'F' : null);
        if ($sexoEncarregado !== null && !in_array($nomeEncarregado[0], $listas['nomes'][$sexoEncarregado], true)) {
            $nomesCoerentes = false;
        }
    }
    verificar_gerador_teste($referenciasValidas, 'todas as crianças têm encarregado válido do catálogo', $falhas, $total);
    verificar_gerador_teste($datasValidas, 'datas geradas ficam entre 0 e 24 meses atrás', $falhas, $total);
    verificar_gerador_teste($nomesCoerentes, 'nomes das crianças e encarregados são coerentes com sexo e apelido', $falhas, $total);
    verificar_gerador_teste($parentescosCoerentes, 'parentesco é coerente com o sexo das crianças', $falhas, $total);
    verificar_gerador_teste($telefonesCoerentes, 'telefones gerados seguem o padrão fictício', $falhas, $total);
    verificar_gerador_teste($bairrosValidos, 'bairro gerado é vazio ou pertence aos bairros existentes', $falhas, $total);

    $nomesGerados = array_map(function ($perfil) { return autopreenchimento_gerador_chave_nome($perfil['nome']); }, $perfisCriados);
    verificar_gerador_teste(
        count($nomesGerados) === count(array_unique($nomesGerados)),
        'não há nomes duplicados dentro do lote',
        $falhas,
        $total
    );
    $nomesExistentes = $pdo->query('SELECT nome FROM perfis_demo')->fetchAll(PDO::FETCH_COLUMN);
    $nomesExistentesChave = array_map('autopreenchimento_gerador_chave_nome', $nomesExistentes);
    verificar_gerador_teste(
        count($nomesExistentesChave) === count(array_unique($nomesExistentesChave)),
        'nomes gerados não duplicam perfis existentes, incluindo eliminados',
        $falhas,
        $total
    );

    $resultadoSoEncarregados = autopreenchimento_gerar(
        $pdo,
        3,
        0,
        true,
        $idsUtilizadores['administrador']
    );
    verificar_gerador_teste(
        $resultadoSoEncarregados['familias'] === 3
            && $resultadoSoEncarregados['encarregados'] === 3
            && $resultadoSoEncarregados['criancas'] === 0,
        'opção só encarregados cria apenas três encarregados',
        $falhas,
        $total
    );

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM auditoria
         WHERE entidade = 'perfis_demo' AND acao = 'gerar_familias'
           AND campo = 'lote' AND utilizador_id = ?"
    );
    $stmt->execute([$idsUtilizadores['administrador']]);
    verificar_gerador_teste((int) $stmt->fetchColumn() === 2, 'cada operação gera uma única entrada de auditoria', $falhas, $total);
    $stmt = $pdo->prepare(
        "SELECT valor_novo FROM auditoria
         WHERE entidade = 'perfis_demo' AND acao = 'gerar_familias'
           AND utilizador_id = ? ORDER BY id"
    );
    $stmt->execute([$idsUtilizadores['administrador']]);
    $auditoria = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $primeiraAuditoria = json_decode((string) $auditoria[0], true);
    verificar_gerador_teste(
        is_array($primeiraAuditoria)
            && $primeiraAuditoria['familias'] === 2
            && $primeiraAuditoria['encarregados'] === 2
            && $primeiraAuditoria['criancas'] === 4
            && $primeiraAuditoria['perfis'] === 6,
        'auditoria contém as contagens da operação',
        $falhas,
        $total
    );

    $contagemAntesLimite = (int) $pdo->query('SELECT COUNT(*) FROM perfis_demo')->fetchColumn();
    $limiteRejeitado = false;
    $familiasRejeitadas = false;
    $criancasRejeitadas = false;
    try {
        autopreenchimento_gerar($pdo, 25, 2, false, $idsUtilizadores['administrador']);
    } catch (InvalidArgumentException $erro) {
        $limiteRejeitado = true;
    }
    try {
        autopreenchimento_gerar($pdo, 26, 1, false, $idsUtilizadores['administrador']);
    } catch (InvalidArgumentException $erro) {
        $familiasRejeitadas = true;
    }
    try {
        autopreenchimento_gerar($pdo, 1, 4, false, $idsUtilizadores['administrador']);
    } catch (InvalidArgumentException $erro) {
        $criancasRejeitadas = true;
    }
    verificar_gerador_teste($limiteRejeitado, 'limite máximo de 50 perfis é aplicado', $falhas, $total);
    verificar_gerador_teste($familiasRejeitadas, 'limite de 25 famílias é aplicado', $falhas, $total);
    verificar_gerador_teste($criancasRejeitadas, 'limite de 3 crianças por família é aplicado', $falhas, $total);
    verificar_gerador_teste(
        (int) $pdo->query('SELECT COUNT(*) FROM perfis_demo')->fetchColumn() === $contagemAntesLimite,
        'rejeição do limite não cria perfis',
        $falhas,
        $total
    );

    $rollbackRejeitado = false;
    $contagemAntesRollback = (int) $pdo->query('SELECT COUNT(*) FROM perfis_demo')->fetchColumn();
    try {
        autopreenchimento_gerar($pdo, 1, 1, false, 999999999);
    } catch (PDOException $erro) {
        $rollbackRejeitado = true;
    }
    verificar_gerador_teste($rollbackRejeitado, 'erro de escrita é propagado', $falhas, $total);
    verificar_gerador_teste(
        (int) $pdo->query('SELECT COUNT(*) FROM perfis_demo')->fetchColumn() === $contagemAntesRollback,
        'erro numa família faz rollback de toda a operação',
        $falhas,
        $total
    );

    $semEncarregado = [
        'tipo' => 'crianca',
        'nome' => 'Criança Sem Encarregado ' . $tag,
        'data_nascimento' => '2024-01-01',
        'sexo' => 'F',
        'origem' => 'manual',
    ];
    $validacaoSemEncarregado = autopreenchimento_validar($semEncarregado);
    verificar_gerador_teste(
        (bool) $validacaoSemEncarregado['erros'],
        'perfil de criança continua a exigir encarregado',
        $falhas,
        $total
    );

    verificar_gerador_teste(
        (int) $pdo->query('SELECT COUNT(*) FROM criancas')->fetchColumn() === $contagemCriancasAntes
            && (int) $pdo->query('SELECT COUNT(*) FROM encarregados')->fetchColumn() === $contagemEncarregadosAntes,
        'gerador não toca em criancas ou encarregados reais',
        $falhas,
        $total
    );
    verificar_gerador_teste(
        (int) $pdo->query('SELECT COUNT(*) FROM perfis_demo')->fetchColumn() === $contagemPerfisAntes + 9,
        'contagem final do catálogo corresponde às nove famílias geradas',
        $falhas,
        $total
    );
} catch (Throwable $erro) {
    $falhas++;
    fwrite(STDERR, "ERRO: {$erro->getMessage()}\n");
} finally {
    if ($sessionIdRecepcao !== '') {
        destruir_sessao_gestao_recepcao_teste($sessionIdRecepcao);
    }
    if (isset($idsUtilizadores['administrador'])) {
        limpar_perfis_gerador_teste($pdo, $idsUtilizadores['administrador']);
    }
    foreach ($idsUtilizadores as $id) {
        $nome = array_search($id, $idsUtilizadores, true);
        if ($nome !== false && isset($utilizadores[$nome])) {
            limpar_utilizador_teste($pdo, $id, $utilizadores[$nome]);
        }
    }
    foreach ($cookies as $cookie) {
        if (is_file($cookie)) unlink($cookie);
    }
    if (is_dir($pasta)) rmdir($pasta);
}

fwrite($falhas === 0 ? STDOUT : STDERR, "Gerador do catálogo: {$total} verificações, {$falhas} falhas.\n");
exit($falhas === 0 ? 0 : 1);
