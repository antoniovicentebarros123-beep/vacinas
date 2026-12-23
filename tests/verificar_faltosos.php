<?php
/**
 * Testes da lista agregada e da pesquisa dinâmica de faltosos.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/pesquisa.php';

$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtolower(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_faltosos_' . $tag;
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
$contactos = [];

try {
    foreach (['administrador', 'enfermeiro', 'recepcao', 'responsavel_stock'] as $perfil) {
        $utilizador = 'teste.auto.faltosos.' . $tag . '.' . $perfil;
        $password = bin2hex(random_bytes(16));
        $utilizadores[$perfil] = [
            'id' => criar_utilizador_teste($pdo, $utilizador, $perfil, $password),
            'utilizador' => $utilizador,
        ];
        $passwords[$perfil] = $password;
        $cookies[$perfil] = $pasta . '/' . $perfil . '.txt';
    }

    $stmtCalendario = $pdo->prepare(
        'SELECT cv.vacina_id
         FROM calendario_vacinal cv
         INNER JOIN vacinas v ON v.id = cv.vacina_id
         WHERE cv.ativo = TRUE AND cv.eliminado_em IS NULL
           AND v.ativo = TRUE AND v.eliminado_em IS NULL
         ORDER BY cv.id
         LIMIT 1'
    );
    $stmtCalendario->execute();
    $vacinaId = (int) $stmtCalendario->fetchColumn();
    if ($vacinaId <= 0) {
        throw new RuntimeException('Não existe uma vacina activa no calendário para os testes.');
    }

    $stmt = $pdo->prepare('INSERT INTO bairros (nome, ativo) VALUES (?, TRUE)');
    $stmt->execute(['Demo Faltosos ' . $tag]);
    $bairroId = (int) $pdo->lastInsertId();
    $bairros[] = $bairroId;

    $processos = ['PROC-A-' . strtoupper($tag), 'PROC-B-' . strtoupper($tag)];
    foreach ($processos as $indice => $processo) {
        $stmt = $pdo->prepare(
            'INSERT INTO encarregados (nome, parentesco, telefone, bairro_id, ativo)
             VALUES (?, ?, ?, ?, TRUE)'
        );
        $stmt->execute([
            'Demo Encarregado ' . $indice . ' ' . $tag,
            'Responsável',
            '90000000' . ($indice + 1),
            $bairroId,
        ]);
        $encarregadoId = (int) $pdo->lastInsertId();
        $encarregados[] = $encarregadoId;

        $stmt = $pdo->prepare(
            'INSERT INTO criancas
             (numero_processo, numero_cartao, nome, data_nascimento, sexo, encarregado_id, ativo)
             VALUES (?, ?, ?, ?, ?, ?, TRUE)'
        );
        $stmt->execute([
            $processo,
            'DEMO-FALTOSO-' . strtoupper($tag) . '-' . $indice,
            'Demo Criança ' . $indice . ' ' . $tag,
            '2019-01-01',
            'F',
            $encarregadoId,
        ]);
        $criancas[] = (int) $pdo->lastInsertId();
    }

    $stmt = $pdo->prepare(
        "INSERT INTO contactos_faltosos (crianca_id, data_contacto, canal, resultado, utilizador_id)
         VALUES (?, CURDATE(), 'telefone', ?, ?)"
    );
    $stmt->execute([
        $criancas[1],
        'Contacto de demonstração ' . $tag,
        $utilizadores['enfermeiro']['id'],
    ]);
    $contactos[] = (int) $pdo->lastInsertId();

    foreach ($utilizadores as $perfil => $dados) {
        $login = login_http_teste($base, $dados['utilizador'], $passwords[$perfil], $cookies[$perfil]);
        verificar_teste($login['status'] === 302, "login demo {$perfil}", $falhas, $total);
    }

    $resultadoBase = listar_faltosos_recepcao($pdo, [
        'bairro_id' => $bairroId,
        'vacina_id' => $vacinaId,
        'estado' => 'em_atraso',
        'ordem' => 'processo',
        'sentido' => 'asc',
    ], 50);
    $idsBase = array_map(function (array $registo) {
        return (int) $registo['crianca']['id'];
    }, $resultadoBase['registos']);
    verificar_teste(
        count($idsBase) === 2 && count(array_unique($idsBase)) === 2,
        'a consulta devolve uma linha por criança',
        $falhas,
        $total
    );
    verificar_teste(
        $resultadoBase['registos'][0]['crianca']['numero_processo'] === $processos[0]
            && $resultadoBase['registos'][1]['crianca']['numero_processo'] === $processos[1],
        'a ordenação por processo é aplicada',
        $falhas,
        $total
    );
    verificar_teste(
        $resultadoBase['registos'][1]['ultimo_contacto_canal'] === 'telefone',
        'o último contacto e o canal são agregados por criança',
        $falhas,
        $total
    );

    $filtrosCombinados = [
        'bairro_id' => $bairroId,
        'vacina_id' => $vacinaId,
        'faixa_atraso' => 'mais_90',
        'nunca_contactado' => true,
        'estado' => 'em_atraso',
    ];
    $resultadoCombinado = listar_faltosos_recepcao($pdo, $filtrosCombinados, 50);
    verificar_teste(
        $resultadoCombinado['total'] === 1
            && $resultadoCombinado['registos'][0]['crianca']['id'] === $criancas[0],
        'bairro, vacina, atraso e nunca contactado combinam-se',
        $falhas,
        $total
    );

    $parametrosPagina = http_build_query([
        'bairro_id' => $bairroId,
        'vacina_id' => $vacinaId,
        'faixa_atraso' => 'mais_90',
        'nunca_contactado' => '1',
        'estado' => 'em_atraso',
    ]);
    $pagina = pedido_http_teste($base . '/faltosos.php?' . $parametrosPagina, $cookies['enfermeiro']);
    verificar_teste(
        $pagina['status'] === 200
            && substr_count($pagina['corpo'], $processos[0]) === 1
            && strpos($pagina['corpo'], $processos[1]) === false,
        'a página GET sem JavaScript mostra um processo uma vez após filtros combinados',
        $falhas,
        $total
    );
    $urlApiCombinada = $base . '/api/pesquisa.php?modulo=faltosos&q=&'
        . $parametrosPagina;
    $apiCombinada = pedido_http_teste($urlApiCombinada, $cookies['enfermeiro']);
    verificar_teste(
        $apiCombinada['status'] === 200
            && strpos($apiCombinada['corpo'], $processos[0]) !== false
            && strpos($apiCombinada['corpo'], $processos[1]) === false,
        'a pesquisa dinâmica aplica filtros combinados sem termo',
        $falhas,
        $total
    );

    foreach ($utilizadores as $perfil => $dados) {
        $url = $base . '/api/pesquisa.php?modulo=faltosos&q=' . rawurlencode($processos[0]);
        $resposta = pedido_http_teste($url, $cookies[$perfil]);
        $esperado = can($perfil, 'pesquisa.faltosos') ? 200 : 403;
        verificar_teste(
            $resposta['status'] === $esperado,
            "pesquisa de faltosos devolve {$esperado} para {$perfil}",
            $falhas,
            $total
        );
        if ($esperado === 200) {
            verificar_teste(
                strpos($resposta['corpo'], $processos[0]) !== false
                    && strpos($resposta['corpo'], $utilizadores['responsavel_stock']['utilizador']) === false,
                "pesquisa dinâmica renderiza a linha de faltoso para {$perfil}",
                $falhas,
                $total
            );
        } else {
            $erro = json_decode($resposta['corpo'], true);
            verificar_teste(
                is_array($erro) && isset($erro['erro']),
                'o perfil sem permissão recebe erro JSON',
                $falhas,
                $total
            );
        }
    }

    echo "{$total} verificações, {$falhas} falhas.\n";
} catch (Throwable $erro) {
    fwrite(STDERR, 'ERRO: ' . $erro->getMessage() . "\n");
    $falhas++;
} finally {
    if ($contactos) {
        $stmt = $pdo->prepare(
            'DELETE FROM contactos_faltosos WHERE id IN (' . implode(',', array_fill(0, count($contactos), '?')) . ')'
        );
        $stmt->execute($contactos);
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
    foreach (glob($pasta . '/*') ?: [] as $ficheiro) {
        unlink($ficheiro);
    }
    rmdir($pasta);
}

exit($falhas === 0 ? 0 : 1);
