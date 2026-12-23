<?php
/**
 * Testes isolados da pesquisa dinâmica. Usa apenas registos demo.* próprios.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/pesquisa.php';

function verificar_pesquisa($condicao, $nome, &$falhas, &$total, $categoria = 'base') {
    global $categorias;
    $total++;
    if (!isset($categorias[$categoria])) {
        $categorias[$categoria] = ['total' => 0, 'falhas' => 0];
    }
    $categorias[$categoria]['total']++;
    if (!$condicao) {
        $falhas++;
        $categorias[$categoria]['falhas']++;
        fwrite(STDERR, "FALHA: {$nome}\n");
    }
}

function pedido_pesquisa_http($url, $cookie = '') {
    $cabecalhos = [];
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADERFUNCTION => function ($ch, $linha) use (&$cabecalhos) {
            $cabecalhos[] = trim($linha);
            return strlen($linha);
        },
        CURLOPT_COOKIE => $cookie,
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

function valor_cookie_teste($ficheiro, $nome) {
    foreach (file($ficheiro, FILE_IGNORE_NEW_LINES) ?: [] as $linha) {
        if (strpos($linha, '#HttpOnly_') === 0) {
            $linha = substr($linha, 9);
        } elseif ($linha === '' || $linha[0] === '#') {
            continue;
        }
        $partes = preg_split('/\s+/', $linha);
        if (count($partes) >= 7 && $partes[5] === $nome) {
            return $partes[6];
        }
    }
    return '';
}

function criar_funcionario_pesquisa(PDO $pdo, $nome, $utilizador, $perfil, $password) {
    $stmt = $pdo->prepare(
        'INSERT INTO utilizadores (nome, utilizador, password_hash, perfil, ativo, deve_mudar_password)
         VALUES (?, ?, ?, ?, TRUE, FALSE)'
    );
    $stmt->execute([$nome, $utilizador, password_hash($password, PASSWORD_ARGON2ID), $perfil]);
    return (int) $pdo->lastInsertId();
}

function criar_encarregado_pesquisa(PDO $pdo, $nome, $telefone) {
    $stmt = $pdo->prepare(
        'INSERT INTO encarregados (nome, parentesco, telefone, ativo)
         VALUES (?, ?, ?, TRUE)'
    );
    $stmt->execute([$nome, 'Responsável', $telefone]);
    return (int) $pdo->lastInsertId();
}

$falhas = 0;
$total = 0;
$categorias = [];
$raiz = dirname(__DIR__);
$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtoupper(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_pesquisa_' . strtolower($tag);
mkdir($pasta);
$pdo = conexao_teste_root();
$perfis = [
    'administrador' => 'administrador',
    'enfermeiro' => 'enfermeiro',
    'recepcao' => 'recepcao',
    'responsavel_stock' => 'responsavel_stock',
];
$permissoesOrigem = [
    'criancas' => 'crianca.listar',
    'encarregados' => 'encarregado.listar',
    'utilizadores' => 'funcionario.listar',
];
$passwords = [];
$utilizadores = [];
$cookies = [];
$idsUtilizadores = [];
$idsEncarregados = [];
$idsCriancas = [];
$idsAtendimentos = [];
$idsLotes = [];
$ids = [];

try {
    foreach ($perfis as $perfil => $sufixo) {
        $nome = 'Demo Pesquisa ' . $tag . ' ' . $perfil;
        $utilizador = 'teste.auto.pesq.' . strtolower($tag) . '.' . $sufixo;
        $password = bin2hex(random_bytes(16));
        $idsUtilizadores[] = criar_funcionario_pesquisa($pdo, $nome, $utilizador, $perfil, $password);
        $passwords[$perfil] = $password;
        $utilizadores[$perfil] = $utilizador;
    }

    $encarregadoId = criar_encarregado_pesquisa($pdo, 'Maria da Silva Pesquisa' . $tag, '900000001');
    $idsEncarregados[] = $encarregadoId;
    $especialId = criar_encarregado_pesquisa($pdo, 'Demo Pesquisa 100%_\\literal ' . $tag, '900000002');
    $idsEncarregados[] = $especialId;
    for ($i = 1; $i <= 52; $i++) {
        $nome = 'PesquisaLimite' . $tag . ' ' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        $idsEncarregados[] = criar_encarregado_pesquisa($pdo, $nome, '9000001' . str_pad((string) $i, 3, '0', STR_PAD_LEFT));
    }

    $numeroProcesso = 'PSQ' . $tag;
    $stmt = $pdo->prepare(
        'INSERT INTO criancas
         (numero_processo, numero_cartao, nome, data_nascimento, sexo, encarregado_id, ativo)
         VALUES (?, ?, ?, ?, ?, ?, TRUE)'
    );
    $stmt->execute([
        $numeroProcesso,
        'DEMO-PESQ-' . $tag,
        'João Maria da Silva Pesquisa' . $tag,
        '2020-01-15',
        'M',
        $encarregadoId,
    ]);
    $idsCriancas[] = (int) $pdo->lastInsertId();

    $stmt->execute([
        'PSX' . $tag,
        'DEMO-PESQ-ESC-' . $tag,
        'Demo Pesquisa 100%_\\literal ' . $tag,
        '2021-02-16',
        'F',
        $especialId,
    ]);
    $idsCriancas[] = (int) $pdo->lastInsertId();

    $vacinaId = (int) $pdo->query(
        'SELECT id FROM vacinas WHERE ativo = TRUE AND eliminado_em IS NULL ORDER BY id LIMIT 1'
    )->fetchColumn();
    if ($vacinaId <= 0) {
        throw new RuntimeException('Não existe uma vacina activa para os testes de stock.');
    }
    $stmtOutraVacina = $pdo->prepare(
        'SELECT id FROM vacinas
         WHERE ativo = TRUE AND eliminado_em IS NULL AND id <> ?
         ORDER BY id LIMIT 1'
    );
    $stmtOutraVacina->execute([$vacinaId]);
    $outraVacinaId = (int) $stmtOutraVacina->fetchColumn();
    if ($outraVacinaId <= 0) {
        throw new RuntimeException('É necessária uma segunda vacina activa para testar o filtro de stock.');
    }
    $stmtLote = $pdo->prepare(
        'INSERT INTO stock_lotes (vacina_id, numero_lote, validade, fabricante, quantidade_inicial)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmtLote->execute([
        $vacinaId,
        'PesquisaStock' . $tag,
        date('Y-m-d', strtotime('+1 year')),
        'Fabricante Pesquisa ' . $tag,
        5,
    ]);
    $idsLotes[] = (int) $pdo->lastInsertId();
    $stmtMovimento = $pdo->prepare(
        "INSERT INTO stock_movimentos (lote_id, tipo, quantidade, motivo)
         VALUES (?, 'entrada', 5, 'Entrada de teste')"
    );
    $stmtMovimento->execute([$idsLotes[0]]);

    $stmtAtendimento = $pdo->prepare(
        "INSERT INTO atendimentos (crianca_id, estado) VALUES (?, 'aguardando')"
    );
    $stmtAtendimento->execute([$idsCriancas[0]]);
    $idsAtendimentos[] = (int) $pdo->lastInsertId();

    $resultadoAcentos = pesquisa_executar($pdo, 'criancas', 'joao', 50);
    verificar_pesquisa(
        in_array($idsCriancas[0], array_map('intval', array_column($resultadoAcentos['itens'], 'id')), true),
        'pesquisa sem acento encontra João',
        $falhas,
        $total
    );
    $resultadoPalavra = pesquisa_executar($pdo, 'criancas', 'silva', 50);
    verificar_pesquisa(
        in_array($idsCriancas[0], array_map('intval', array_column($resultadoPalavra['itens'], 'id')), true),
        'palavra no meio do nome encontra a criança',
        $falhas,
        $total
    );
    $resultadoEncarregado = pesquisa_executar($pdo, 'encarregados', 'silva', 50);
    verificar_pesquisa(
        in_array($encarregadoId, array_map('intval', array_column($resultadoEncarregado['itens'], 'id')), true),
        'palavra no meio do nome encontra o encarregado',
        $falhas,
        $total
    );
    $resultadoProcesso = pesquisa_executar($pdo, 'criancas', $numeroProcesso, 50);
    verificar_pesquisa(
        $resultadoProcesso['itens'] && (int) $resultadoProcesso['itens'][0]['id'] === $idsCriancas[0],
        'processo exacto encontra a criança em primeiro lugar',
        $falhas,
        $total
    );
    $resultadoEscape = pesquisa_executar($pdo, 'criancas', '100%_\\', 50);
    verificar_pesquisa(
        in_array($idsCriancas[1], array_map('intval', array_column($resultadoEscape['itens'], 'id')), true),
        'percentagem, underscore e barra invertida são literais',
        $falhas,
        $total
    );
    $resultadoLimite = pesquisa_executar($pdo, 'encarregados', 'PesquisaLimite' . $tag, 20);
    verificar_pesquisa(
        $resultadoLimite['total'] === 52 && count($resultadoLimite['itens']) === 20,
        'helper limita linhas e preserva o total encontrado',
        $falhas,
        $total
    );

    $permissoesOrigem += [
        'stock' => 'stock.listar',
        'atendimento_criancas' => 'atendimento.criar',
        'atendimentos_dia' => 'atendimento.listar',
        'vacinacao_externa' => 'vacinacao.externa',
    ];
    foreach ($permissoesOrigem as $modulo => $permissaoOrigem) {
        $permissaoPesquisa = pesquisa_modulos()[$modulo]['permissao'];
        foreach (array_keys($perfis) as $perfil) {
            verificar_pesquisa(
                can($perfil, $permissaoPesquisa) === can($perfil, $permissaoOrigem),
                "permissão {$permissaoPesquisa} herda {$permissaoOrigem} para {$perfil}",
                $falhas,
                $total,
                in_array($modulo, ['stock', 'atendimento_criancas', 'atendimentos_dia', 'vacinacao_externa'], true)
                    ? 'bloco 2: matriz'
                    : 'bloco 1: matriz'
            );
        }
    }

    foreach ($perfis as $perfil => $sufixo) {
        $cookies[$perfil] = $pasta . '/' . $perfil . '.txt';
        $login = login_http_teste($base, $utilizadores[$perfil], $passwords[$perfil], $cookies[$perfil]);
        verificar_pesquisa($login['status'] === 302, "login demo para {$perfil}", $falhas, $total);
    }

    foreach ($perfis as $perfil => $sufixo) {
        foreach ($permissoesOrigem as $modulo => $permissaoOrigem) {
            $valorSessao = valor_cookie_teste($cookies[$perfil], 'PHPSESSID');
            $cookie = $modulo === 'utilizadores'
                ? 'VACINAS_GESTAO=' . $valorSessao
                : 'PHPSESSID=' . $valorSessao;
            $termo = $modulo === 'utilizadores'
                ? 'teste.auto.pesq.' . strtolower($tag)
                : 'Pesquisa' . $tag;
            $resposta = pedido_pesquisa_http(
                $base . '/api/pesquisa.php?modulo=' . rawurlencode($modulo) . '&q=' . rawurlencode($termo),
                $cookie
            );
            $esperado = can($perfil, pesquisa_modulos()[$modulo]['permissao']) ? 200 : 403;
            verificar_pesquisa(
                $resposta['status'] === $esperado,
                "endpoint {$modulo} devolve {$esperado} para {$perfil}",
                $falhas,
                $total,
                in_array($modulo, ['stock', 'atendimento_criancas', 'atendimentos_dia', 'vacinacao_externa'], true)
                    ? 'bloco 2: permissões'
                    : 'bloco 1: permissões'
            );
            if ($esperado === 403) {
                $erro = json_decode($resposta['corpo'], true);
                verificar_pesquisa(
                    is_array($erro) && isset($erro['erro']),
                    "endpoint {$modulo} devolve erro JSON para {$perfil}",
                    $falhas,
                    $total,
                    in_array($modulo, ['stock', 'atendimento_criancas', 'atendimentos_dia', 'vacinacao_externa'], true)
                        ? 'bloco 2: erros JSON'
                        : 'bloco 1: erros JSON'
                );
            }
        }
    }

    $sessaoAdmin = valor_cookie_teste($cookies['administrador'], 'PHPSESSID');
    $sessaoRecepcao = valor_cookie_teste($cookies['recepcao'], 'PHPSESSID');
    $sessaoEnfermeiro = valor_cookie_teste($cookies['enfermeiro'], 'PHPSESSID');
    $respostaStock = pedido_pesquisa_http(
        $base . '/api/pesquisa.php?modulo=stock&q=' . rawurlencode('PesquisaStock' . $tag),
        'PHPSESSID=' . $sessaoAdmin
    );
    $respostaStockFiltrado = pedido_pesquisa_http(
        $base . '/api/pesquisa.php?modulo=stock&q=' . rawurlencode('PesquisaStock' . $tag)
            . '&vacina_id=' . $vacinaId,
        'PHPSESSID=' . $sessaoAdmin
    );
    $respostaStockOutraVacina = pedido_pesquisa_http(
        $base . '/api/pesquisa.php?modulo=stock&q=' . rawurlencode('PesquisaStock' . $tag)
            . '&vacina_id=' . $outraVacinaId,
        'PHPSESSID=' . $sessaoAdmin
    );
    verificar_pesquisa(
        $respostaStock['status'] === 200
            && strpos($respostaStock['corpo'], 'PesquisaStock' . $tag) !== false,
        'stock pesquisa sem filtro de vacina',
        $falhas,
        $total,
        'bloco 2: stock'
    );
    verificar_pesquisa(
        $respostaStockFiltrado['status'] === 200
            && strpos($respostaStockFiltrado['corpo'], 'PesquisaStock' . $tag) !== false,
        'stock combina pesquisa com filtro vacina_id',
        $falhas,
        $total,
        'bloco 2: stock'
    );
    verificar_pesquisa(
        $respostaStockOutraVacina['status'] === 200
            && strpos($respostaStockOutraVacina['corpo'], 'PesquisaStock' . $tag) === false,
        'stock exclui lote quando vacina_id não corresponde',
        $falhas,
        $total,
        'bloco 2: stock'
    );

    $respostaAtendimentoAcentos = pedido_pesquisa_http(
        $base . '/api/pesquisa.php?modulo=atendimento_criancas&q=joao',
        'PHPSESSID=' . $sessaoRecepcao
    );
    $respostaAtendimentoPalavra = pedido_pesquisa_http(
        $base . '/api/pesquisa.php?modulo=atendimento_criancas&q=silva',
        'PHPSESSID=' . $sessaoRecepcao
    );
    verificar_pesquisa(
        $respostaAtendimentoAcentos['status'] === 200
            && strpos($respostaAtendimentoAcentos['corpo'], 'PSQ' . $tag) !== false,
        'atendimento encontra João com termo sem acento',
        $falhas,
        $total,
        'bloco 2: atendimento'
    );
    verificar_pesquisa(
        $respostaAtendimentoPalavra['status'] === 200
            && strpos($respostaAtendimentoPalavra['corpo'], 'PSQ' . $tag) !== false,
        'atendimento encontra palavra no meio do nome',
        $falhas,
        $total,
        'bloco 2: atendimento'
    );

    $respostaDia = pedido_pesquisa_http(
        $base . '/api/pesquisa.php?modulo=atendimentos_dia&q=silva',
        'PHPSESSID=' . $sessaoEnfermeiro
    );
    verificar_pesquisa(
        $respostaDia['status'] === 200
            && strpos($respostaDia['corpo'], 'PSQ' . $tag) !== false,
        'lista diária pesquisa por palavra do nome',
        $falhas,
        $total,
        'bloco 2: atendimento'
    );

    $respostaExterna = pedido_pesquisa_http(
        $base . '/api/pesquisa.php?modulo=vacinacao_externa&q=joao',
        'PHPSESSID=' . $sessaoEnfermeiro
    );
    verificar_pesquisa(
        $respostaExterna['status'] === 200
            && strpos($respostaExterna['corpo'], 'PSQ' . $tag) !== false
            && strpos($respostaExterna['corpo'], 'João Maria') === false
            && strpos($respostaExterna['corpo'], '900000001') === false,
        'dose externa devolve apenas o processo visível no ecrã',
        $falhas,
        $total,
        'bloco 2: vacinação'
    );

    foreach (['stock', 'atendimento_criancas', 'atendimentos_dia', 'vacinacao_externa'] as $moduloSemSessao) {
        $semSessao = pedido_pesquisa_http(
            $base . '/api/pesquisa.php?modulo=' . rawurlencode($moduloSemSessao) . '&q=teste'
        );
        verificar_pesquisa(
            $semSessao['status'] === 401
                && is_array(json_decode($semSessao['corpo'], true)),
            "endpoint {$moduloSemSessao} sem sessão devolve 401 JSON",
            $falhas,
            $total,
            'bloco 2: sessão'
        );
    }

    $respostaLimite = pedido_pesquisa_http(
        $base . '/api/pesquisa.php?modulo=encarregados&q=' . rawurlencode('PesquisaLimite' . $tag),
        'PHPSESSID=' . $sessaoAdmin
    );
    preg_match('/X-Resultado-Total:\s*(\d+)/i', $respostaLimite['cabecalhos'], $totalHeader);
    preg_match('/X-Resultado-Mostrado:\s*(\d+)/i', $respostaLimite['cabecalhos'], $mostradosHeader);
    preg_match('/X-Resultado-Tem-Mais:\s*([01])/i', $respostaLimite['cabecalhos'], $maisHeader);
    verificar_pesquisa(
        $respostaLimite['status'] === 200
            && (int) ($totalHeader[1] ?? 0) === 52
            && (int) ($mostradosHeader[1] ?? 0) === 50
            && ($maisHeader[1] ?? '') === '1',
        'endpoint indica total, limite de 50 e mais resultados',
        $falhas,
        $total
    );
    verificar_pesquisa(
        stripos($respostaLimite['cabecalhos'], 'Referrer-Policy: same-origin') !== false,
        'endpoint define Referrer-Policy same-origin',
        $falhas,
        $total
    );

    $respostaModulo = pedido_pesquisa_http($base . '/api/pesquisa.php?modulo=fora&q=teste');
    $erroModulo = json_decode($respostaModulo['corpo'], true);
    verificar_pesquisa(
        $respostaModulo['status'] === 400 && is_array($erroModulo) && isset($erroModulo['erro']),
        'módulo fora da lista branca devolve 400 JSON',
        $falhas,
        $total
    );
    $respostaAnonima = pedido_pesquisa_http($base . '/api/pesquisa.php?modulo=criancas&q=teste');
    $erroAnonimo = json_decode($respostaAnonima['corpo'], true);
    verificar_pesquisa(
        $respostaAnonima['status'] === 401 && is_array($erroAnonimo) && isset($erroAnonimo['erro']),
        'pedido sem sessão devolve 401 JSON',
        $falhas,
        $total
    );
} catch (Throwable $erro) {
    $falhas++;
    fwrite(STDERR, "ERRO: {$erro->getMessage()}\n");
} finally {
    try {
        if ($idsAtendimentos) {
            $placeholders = implode(',', array_fill(0, count($idsAtendimentos), '?'));
            $stmt = $pdo->prepare("DELETE FROM atendimento_vacinas WHERE atendimento_id IN ({$placeholders})");
            $stmt->execute($idsAtendimentos);
            $stmt = $pdo->prepare("DELETE FROM atendimentos WHERE id IN ({$placeholders})");
            $stmt->execute($idsAtendimentos);
        }
        if ($idsLotes) {
            $placeholders = implode(',', array_fill(0, count($idsLotes), '?'));
            $stmt = $pdo->prepare("DELETE FROM stock_movimentos WHERE lote_id IN ({$placeholders})");
            $stmt->execute($idsLotes);
            $stmt = $pdo->prepare("DELETE FROM stock_lotes WHERE id IN ({$placeholders})");
            $stmt->execute($idsLotes);
        }
        if ($idsCriancas) {
            $placeholders = implode(',', array_fill(0, count($idsCriancas), '?'));
            $stmt = $pdo->prepare("DELETE FROM criancas WHERE id IN ({$placeholders})");
            $stmt->execute($idsCriancas);
        }
        if ($idsEncarregados) {
            $placeholders = implode(',', array_fill(0, count($idsEncarregados), '?'));
            $stmt = $pdo->prepare("DELETE FROM encarregados WHERE id IN ({$placeholders})");
            $stmt->execute($idsEncarregados);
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
    } catch (Throwable $limpezaErro) {
        $falhas++;
        fwrite(STDERR, "ERRO na limpeza dos dados demo: {$limpezaErro->getMessage()}\n");
    }
    foreach (glob($pasta . '/*.txt') ?: [] as $ficheiro) {
        unlink($ficheiro);
    }
    if (is_dir($pasta)) {
        rmdir($pasta);
    }
}

$resumoCategorias = [];
foreach ($categorias as $nome => $dados) {
    $resumoCategorias[] = $nome . '=' . $dados['total'] . ' (' . $dados['falhas'] . ' falhas)';
}
fwrite(
    $falhas === 0 ? STDOUT : STDERR,
    "Pesquisa dinâmica: {$total} verificações, {$falhas} falhas. Categorias: "
        . implode('; ', $resumoCategorias) . ".\n"
);
exit($falhas === 0 ? 0 : 1);
