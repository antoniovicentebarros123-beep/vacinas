<?php
/**
 * Verifica permissões e contrato HTTP dos filtros dinâmicos de relatórios.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Este teste só pode ser executado em linha de comandos.\n");
}

require __DIR__ . '/suporte_http.php';
require dirname(__DIR__) . '/app/core/relatorios.php';

function verificar_relatorios_dinamicos($condicao, $nome, &$falhas, &$total) {
    $total++;
    if (!$condicao) {
        $falhas++;
        fwrite(STDERR, "FALHA: {$nome}\n");
    }
}

function cookie_sessao_relatorios($ficheiro) {
    foreach (file($ficheiro, FILE_IGNORE_NEW_LINES) ?: [] as $linha) {
        if (strpos($linha, '#HttpOnly_') === 0) {
            $linha = substr($linha, 9);
        } elseif ($linha === '' || $linha[0] === '#') {
            continue;
        }
        $partes = preg_split('/\s+/', $linha);
        if (count($partes) >= 7 && $partes[5] === 'PHPSESSID') {
            return $partes[6];
        }
    }
    return '';
}

$falhas = 0;
$total = 0;
$raiz = dirname(__DIR__);
$base = 'http://localhost/vacinacao-infantil-fase1a/vacinas/public';
$tag = strtoupper(bin2hex(random_bytes(4)));
$pasta = sys_get_temp_dir() . '/vacinas_relatorios_' . strtolower($tag);
mkdir($pasta);
$pdo = conexao_teste_root();
$perfis = [
    'administrador' => 'administrador',
    'enfermeiro' => 'enfermeiro',
    'recepcao' => 'recepcao',
    'responsavel_stock' => 'responsavel_stock',
];
$relatorios = [
    'sem_vacina' => ['permissao' => 'relatorio.sem_vacina', 'perfis' => ['administrador', 'enfermeiro', 'responsavel_stock']],
    'vacinacoes' => ['permissao' => 'relatorio.vacinacoes', 'perfis' => ['administrador', 'enfermeiro']],
    'stock' => ['permissao' => 'relatorio.stock', 'perfis' => ['administrador', 'responsavel_stock']],
    'faltosos' => ['permissao' => 'relatorio.faltosos', 'perfis' => ['administrador', 'enfermeiro']],
    'auditoria' => ['permissao' => 'relatorio.auditoria', 'perfis' => ['administrador']],
];
$passwords = [];
$utilizadores = [];
$ids = [];

try {
    foreach ($perfis as $perfil => $sufixo) {
        $utilizador = 'teste.auto.rel.' . strtolower($tag) . '.' . $sufixo;
        $password = bin2hex(random_bytes(16));
        $ids[] = criar_utilizador_teste(
            $pdo,
            $utilizador,
            $perfil,
            $password
        );
        $passwords[$perfil] = $password;
        $utilizadores[$perfil] = $utilizador;
    }

    $cookies = [];
    foreach ($perfis as $perfil => $_sufixo) {
        $cookies[$perfil] = $pasta . '/' . $perfil . '.txt';
        $login = login_http_teste($base, $utilizadores[$perfil], $passwords[$perfil], $cookies[$perfil]);
        verificar_relatorios_dinamicos(
            $login['status'] === 302,
            "sessão de teste iniciada para {$perfil}",
            $falhas,
            $total
        );
    }

    foreach ($perfis as $perfil => $_sufixo) {
        foreach ($relatorios as $tipo => $configuracao) {
            $resposta = pedido_http_teste(
                $base . '/api/relatorio.php?tipo=' . rawurlencode($tipo)
                    . '&data_inicio=2026-01-01&data_fim=2026-12-31',
                $cookies[$perfil]
            );
            $esperado = in_array($perfil, $configuracao['perfis'], true) ? 200 : 403;
            verificar_relatorios_dinamicos(
                $resposta['status'] === $esperado,
                "relatório {$tipo} responde {$esperado} para {$perfil}",
                $falhas,
                $total
            );
            if ($esperado === 200) {
                preg_match('/X-Resultado-Total:\s*(\d+)/i', $resposta['cabecalhos'], $totalHeader);
                preg_match('/X-Resultado-Mostrado:\s*(\d+)/i', $resposta['cabecalhos'], $mostradosHeader);
                verificar_relatorios_dinamicos(
                    strpos($resposta['cabecalhos'], 'Content-Type: text/html; charset=utf-8') !== false
                        && isset($totalHeader[1], $mostradosHeader[1])
                        && (int) $mostradosHeader[1] <= relatorios_limite_linhas($tipo)
                        && (int) $mostradosHeader[1] <= (int) $totalHeader[1],
                    "relatório {$tipo} devolve fragmento HTML limitado para {$perfil}",
                    $falhas,
                    $total
                );
            } else {
                $erro = json_decode($resposta['corpo'], true);
                verificar_relatorios_dinamicos(
                    is_array($erro) && isset($erro['erro']),
                    "relatório {$tipo} devolve 403 JSON para {$perfil}",
                    $falhas,
                    $total
                );
            }
        }
    }

    $respostaAnonima = pedido_http_teste(
        $base . '/api/relatorio.php?tipo=auditoria&data_inicio=2026-01-01&data_fim=2026-12-31',
        $pasta . '/anonimo.txt'
    );
    $erroAnonimo = json_decode($respostaAnonima['corpo'], true);
    verificar_relatorios_dinamicos(
        $respostaAnonima['status'] === 401 && is_array($erroAnonimo) && isset($erroAnonimo['erro']),
        'pedido sem sessão devolve 401 JSON',
        $falhas,
        $total
    );

    $respostaTipo = pedido_http_teste(
        $base . '/api/relatorio.php?tipo=fora&data_inicio=2026-01-01&data_fim=2026-12-31',
        $cookies['administrador']
    );
    $erroTipo = json_decode($respostaTipo['corpo'], true);
    verificar_relatorios_dinamicos(
        $respostaTipo['status'] === 400 && is_array($erroTipo) && isset($erroTipo['erro']),
        'tipo fora da lista devolve 400 JSON',
        $falhas,
        $total
    );

    $respostaDatas = pedido_http_teste(
        $base . '/api/relatorio.php?tipo=auditoria&data_inicio=invalida&data_fim=2026-12-31',
        $cookies['administrador']
    );
    $erroDatas = json_decode($respostaDatas['corpo'], true);
    verificar_relatorios_dinamicos(
        $respostaDatas['status'] === 400 && is_array($erroDatas) && isset($erroDatas['erro']),
        'filtros inválidos devolvem 400 JSON',
        $falhas,
        $total
    );
} catch (Throwable $erro) {
    $falhas++;
    fwrite(STDERR, "ERRO: {$erro->getMessage()}\n");
} finally {
    if ($ids) {
        try {
            $marcadores = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM login_tentativas WHERE utilizador IN (" . implode(',', array_fill(0, count($utilizadores), '?')) . ')');
            $stmt->execute(array_values($utilizadores));
            $stmt = $pdo->prepare("DELETE FROM auditoria WHERE utilizador_id IN ({$marcadores})");
            $stmt->execute($ids);
            $stmt = $pdo->prepare("DELETE FROM utilizadores WHERE id IN ({$marcadores})");
            $stmt->execute($ids);
        } catch (Throwable $erroLimpeza) {
            $falhas++;
            fwrite(STDERR, "ERRO na limpeza dos dados demo: {$erroLimpeza->getMessage()}\n");
        }
    }
    foreach (glob($pasta . '/*.txt') ?: [] as $ficheiro) {
        unlink($ficheiro);
    }
    if (is_dir($pasta)) {
        rmdir($pasta);
    }
}

fwrite($falhas === 0 ? STDOUT : STDERR, "Relatórios dinâmicos: {$total} verificações, {$falhas} falhas.\n");
exit($falhas === 0 ? 0 : 1);
