<?php
/**
 * Catálogo isolado de perfis fictícios para preenchimento demonstrativo.
 */

require_once __DIR__ . '/modulos.php';

function autopreenchimento_ativo(PDO $pdo) {
    return obter_configuracao_bd($pdo, 'autopreenchimento_ativo', '0') === '1';
}

function autopreenchimento_escapar_like($valor) {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $valor);
}

function autopreenchimento_pesquisar(PDO $pdo, $tipo, $termo, $limite = 10) {
    $palavras = preg_split('/\s+/u', trim((string) $termo), -1, PREG_SPLIT_NO_EMPTY);
    $condicoes = [];
    $parametros = [$tipo];
    foreach ($palavras as $palavra) {
        $escapado = autopreenchimento_escapar_like($palavra);
        $condicoes[] = "(nome LIKE ? ESCAPE '\\\\' OR nome LIKE ? ESCAPE '\\\\')";
        $parametros[] = $escapado . '%';
        $parametros[] = '% ' . $escapado . '%';
    }
    $where = $condicoes ? ' AND ' . implode(' AND ', $condicoes) : '';
    $stmt = $pdo->prepare(
        "SELECT id, nome, parentesco FROM perfis_demo
         WHERE tipo = ? AND ativo = 1 AND eliminado_em IS NULL {$where}
         ORDER BY nome, id LIMIT ?"
    );
    foreach ($parametros as $indice => $parametro) {
        $stmt->bindValue($indice + 1, $parametro, PDO::PARAM_STR);
    }
    $stmt->bindValue(count($parametros) + 1, max(1, min(10, (int) $limite)), PDO::PARAM_INT);
    $stmt->execute();
    $itens = [];
    foreach ($stmt->fetchAll() as $linha) {
        $itens[] = [
            'id' => (int) $linha['id'],
            'rotulo' => $linha['nome'] . ($tipo === 'encarregado' && $linha['parentesco'] !== null ? ' — ' . $linha['parentesco'] : ''),
        ];
    }
    return $itens;
}

function autopreenchimento_obter(PDO $pdo, $id, $tipo = null) {
    $sql = 'SELECT p.id, p.tipo, p.nome, p.data_nascimento, p.sexo,
                   p.parentesco, p.telefone, p.telefone_alt, p.morada, p.bairro_nome,
                   p.encarregado_perfil_id, e.nome AS encarregado_nome
            FROM perfis_demo p
            LEFT JOIN perfis_demo e ON e.id = p.encarregado_perfil_id
            WHERE p.id = ? AND p.ativo = 1 AND p.eliminado_em IS NULL';
    $parametros = [(int) $id];
    if ($tipo !== null) {
        $sql .= ' AND p.tipo = ?';
        $parametros[] = $tipo;
    }
    $sql .= ' LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return $stmt->fetch();
}

function autopreenchimento_listar(PDO $pdo, $termo = '', $tipo = '', $origem = '', $estado = 'activos', $pagina = 1, $porPagina = 20) {
    $condicoes = [];
    $parametros = [];
    if (in_array($tipo, ['crianca', 'encarregado'], true)) {
        $condicoes[] = 'p.tipo = ?';
        $parametros[] = $tipo;
    }
    if (in_array($origem, ['seed', 'manual', 'importacao', 'gerado'], true)) {
        $condicoes[] = 'p.origem = ?';
        $parametros[] = $origem;
    }
    if ($estado === 'eliminados') {
        $condicoes[] = 'p.eliminado_em IS NOT NULL';
    } elseif ($estado === 'todos') {
        $condicoes[] = '1 = 1';
    } else {
        $condicoes[] = 'p.eliminado_em IS NULL';
    }
    $termo = trim((string) $termo);
    if ($termo !== '') {
        $palavras = preg_split('/\s+/u', $termo, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($palavras as $palavra) {
            $escapado = autopreenchimento_escapar_like($palavra);
            $condicoes[] = "(p.nome LIKE ? ESCAPE '\\\\' OR p.nome LIKE ? ESCAPE '\\\\')";
            $parametros[] = $escapado . '%';
            $parametros[] = '% ' . $escapado . '%';
        }
    }
    $where = implode(' AND ', $condicoes);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM perfis_demo p WHERE {$where}");
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();
    $porPagina = max(1, min(50, (int) $porPagina));
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = max(1, min($paginas, (int) $pagina));
    $parametrosLista = $parametros;
    $parametrosLista[] = $porPagina;
    $parametrosLista[] = ($pagina - 1) * $porPagina;
    $stmt = $pdo->prepare(
        "SELECT p.*, e.nome AS encarregado_nome
         FROM perfis_demo p LEFT JOIN perfis_demo e ON e.id = p.encarregado_perfil_id
         WHERE {$where} ORDER BY p.nome, p.id LIMIT ? OFFSET ?"
    );
    foreach ($parametrosLista as $indice => $valor) {
        $stmt->bindValue($indice + 1, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return ['itens' => $stmt->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
}

function autopreenchimento_validar(array $entrada) {
    $tipo = is_string($entrada['tipo'] ?? null) ? $entrada['tipo'] : '';
    $dados = [
        'tipo' => $tipo,
        'nome' => is_string($entrada['nome'] ?? null) ? trim($entrada['nome']) : '',
        'data_nascimento' => is_string($entrada['data_nascimento'] ?? null) ? $entrada['data_nascimento'] : '',
        'sexo' => is_string($entrada['sexo'] ?? null) ? $entrada['sexo'] : '',
        'encarregado_perfil_id' => is_scalar($entrada['encarregado_perfil_id'] ?? null) ? (int) $entrada['encarregado_perfil_id'] : 0,
        'parentesco' => is_string($entrada['parentesco'] ?? null) ? trim($entrada['parentesco']) : '',
        'telefone' => normalizar_telefone(is_string($entrada['telefone'] ?? null) ? $entrada['telefone'] : ''),
        'telefone_alt' => normalizar_telefone(is_string($entrada['telefone_alt'] ?? null) ? $entrada['telefone_alt'] : ''),
        'morada' => is_string($entrada['morada'] ?? null) ? trim($entrada['morada']) : '',
        'bairro_nome' => is_string($entrada['bairro_nome'] ?? null) ? trim($entrada['bairro_nome']) : '',
        'origem' => is_string($entrada['origem'] ?? null) ? $entrada['origem'] : 'manual',
    ];
    $erros = [];
    if (!in_array($tipo, ['crianca', 'encarregado'], true)) $erros[] = 'Selecione um tipo de perfil válido.';
    if ($dados['nome'] === '' || !texto_dentro_limite($dados['nome'], 100)) $erros[] = 'O nome é obrigatório e não pode exceder 100 caracteres.';
    if (!in_array($dados['origem'], ['seed', 'manual', 'importacao', 'gerado'], true)) $erros[] = 'A origem não é válida.';
    if ($tipo === 'crianca') {
        if (!data_iso_valida($dados['data_nascimento']) || $dados['data_nascimento'] > date('Y-m-d')) $erros[] = 'Indique uma data de nascimento válida, não futura.';
        if (!in_array($dados['sexo'], ['M', 'F'], true)) $erros[] = 'Selecione o sexo.';
        if ($dados['encarregado_perfil_id'] <= 0) $erros[] = 'Associe um perfil de encarregado do catálogo.';
    } elseif ($tipo === 'encarregado') {
        if ($dados['parentesco'] === '' || !texto_dentro_limite($dados['parentesco'], 50)) $erros[] = 'O parentesco é obrigatório (até 50 caracteres).';
        if (!preg_match('/^\d{7,20}$/', $dados['telefone'])) $erros[] = 'O telefone deve ter entre 7 e 20 dígitos.';
        if ($dados['telefone_alt'] !== '' && !preg_match('/^\d{7,20}$/', $dados['telefone_alt'])) $erros[] = 'O telefone alternativo deve ter entre 7 e 20 dígitos.';
        if (!texto_dentro_limite($dados['morada'], 500)) $erros[] = 'A morada não pode exceder 500 caracteres.';
        if (!texto_dentro_limite($dados['bairro_nome'], 100)) $erros[] = 'O bairro não pode exceder 100 caracteres.';
    }
    return ['dados' => $dados, 'erros' => $erros];
}

function autopreenchimento_guardar(PDO $pdo, array $entrada, $id, $utilizadorId) {
    $validacao = autopreenchimento_validar($entrada);
    if ($validacao['erros']) throw new InvalidArgumentException(implode(' ', $validacao['erros']));
    $dados = $validacao['dados'];
    if ($dados['tipo'] === 'crianca') {
        $stmt = $pdo->prepare("SELECT id FROM perfis_demo WHERE id = ? AND tipo = 'encarregado' AND ativo = 1 AND eliminado_em IS NULL LIMIT 1");
        $stmt->execute([$dados['encarregado_perfil_id']]);
        if (!$stmt->fetch()) throw new InvalidArgumentException('O encarregado associado não existe ou não está activo no catálogo.');
    }
    $campos = ['tipo', 'nome', 'data_nascimento', 'sexo', 'encarregado_perfil_id', 'parentesco', 'telefone', 'telefone_alt', 'morada', 'bairro_nome', 'origem'];
    $valores = [
        $dados['tipo'], $dados['nome'],
        $dados['tipo'] === 'crianca' ? $dados['data_nascimento'] : null,
        $dados['tipo'] === 'crianca' ? $dados['sexo'] : null,
        $dados['tipo'] === 'crianca' ? $dados['encarregado_perfil_id'] : null,
        $dados['tipo'] === 'encarregado' ? $dados['parentesco'] : null,
        $dados['tipo'] === 'encarregado' ? $dados['telefone'] : null,
        $dados['tipo'] === 'encarregado' && $dados['telefone_alt'] !== '' ? $dados['telefone_alt'] : null,
        $dados['tipo'] === 'encarregado' && $dados['morada'] !== '' ? $dados['morada'] : null,
        $dados['tipo'] === 'encarregado' && $dados['bairro_nome'] !== '' ? $dados['bairro_nome'] : null,
        $dados['origem'],
    ];
    $propriaTransacao = !$pdo->inTransaction();
    if ($propriaTransacao) $pdo->beginTransaction();
    try {
        if ((int) $id > 0) {
            $stmt = $pdo->prepare('SELECT * FROM perfis_demo WHERE id = ? AND eliminado_em IS NULL FOR UPDATE');
            $stmt->execute([(int) $id]);
            $antes = $stmt->fetch();
            if (!$antes) throw new RuntimeException('Perfil não encontrado ou eliminado.');
            if ($antes['tipo'] !== $dados['tipo']) throw new InvalidArgumentException('O tipo de um perfil existente não pode ser alterado.');
            $sqlCampos = implode(' = ?, ', $campos) . ' = ?';
            $stmt = $pdo->prepare("UPDATE perfis_demo SET {$sqlCampos}, ativo = 1 WHERE id = ?");
            $stmt->execute(array_merge($valores, [(int) $id]));
            $depois = array_combine($campos, $valores);
            auditar_alteracoes($pdo, 'perfis_demo', $id, $antes, $depois, $campos, $utilizadorId);
            $resultadoId = (int) $id;
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO perfis_demo
                 (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,parentesco,telefone,telefone_alt,morada,bairro_nome,origem,ativo,criado_por)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?)'
            );
            $stmt->execute(array_merge($valores, [(int) $utilizadorId]));
            $resultadoId = (int) $pdo->lastInsertId();
            registrar_auditoria($pdo, 'perfis_demo', $resultadoId, 'criar', 'registo', null, $dados['nome'], $utilizadorId);
        }
        if ($propriaTransacao) $pdo->commit();
        return $resultadoId;
    } catch (Throwable $erro) {
        if ($propriaTransacao && $pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function autopreenchimento_alterar_estado(PDO $pdo, $id, $ativo, $utilizadorId) {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, ativo, eliminado_em FROM perfis_demo WHERE id = ? FOR UPDATE');
        $stmt->execute([(int) $id]);
        $perfil = $stmt->fetch();
        if (!$perfil) throw new RuntimeException('Perfil não encontrado.');
        if ((int) $ativo === 1 && $perfil['eliminado_em'] === null) throw new RuntimeException('O perfil já está activo.');
        if ((int) $ativo !== 1 && $perfil['eliminado_em'] !== null) throw new RuntimeException('O perfil já está eliminado.');
        if ((int) $ativo === 1) {
            $stmt = $pdo->prepare('UPDATE perfis_demo SET ativo = 1, eliminado_em = NULL WHERE id = ?');
            $acao = 'restaurar';
            $novo = 'activo';
        } else {
            $stmt = $pdo->prepare('UPDATE perfis_demo SET ativo = 0, eliminado_em = NOW() WHERE id = ? AND eliminado_em IS NULL');
            $acao = 'eliminar';
            $novo = date('Y-m-d H:i:s');
        }
        $stmt->execute([(int) $id]);
        registrar_auditoria($pdo, 'perfis_demo', $id, $acao, 'eliminado_em', $perfil['eliminado_em'], $novo, $utilizadorId);
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function autopreenchimento_alterar_flag(PDO $pdo, $ativo, $utilizadorId) {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave = ? FOR UPDATE');
        $stmt->execute(['autopreenchimento_ativo']);
        $valorActual = $stmt->fetchColumn();
        $antes = $valorActual === false ? '0' : (string) $valorActual;
        $novo = $ativo ? '1' : '0';
        if ($antes === $novo) {
            $pdo->commit();
            return;
        }
        $stmt = $pdo->prepare(
            "INSERT INTO configuracoes (chave,valor,descricao) VALUES ('autopreenchimento_ativo',?,'Activa o catálogo fictício de demonstração nos formulários')
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)"
        );
        $stmt->execute([$novo]);
        registrar_auditoria($pdo, 'configuracoes', 0, 'alterar', 'autopreenchimento_ativo', $antes, $novo, $utilizadorId);
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function autopreenchimento_gerador_listas() {
    return [
        'nomes' => [
            'M' => [
                'Afonso','Amândio','António','Bento','Bila','Bruno','Carlos','Celso','Damião','Domingos',
                'Eduardo','Fernando','Gerson','Hélder','Isaac','João','José','Kiala','Lourenço','Manuel',
                'Mário','Miguel','Nuno','Paulo','Pedro','Rafael','Rui','Samuel','Tomás','Vítor',
                'Adriano','Albino','Armando','Bernardo','David','Elias','Filipe','Gaspar','Henrique','Joaquim',
                'Leonel','Martinho','Nélson','Orlando','Ricardo','Salvador','Tiago','Ulisses','Valdemar','Zé',
            ],
            'F' => [
                'Adélia','Alice','Amélia','Ana','Bela','Carla','Celina','Dália','Elisa','Ema',
                'Fátima','Graça','Helena','Inês','Isabel','Joana','Lina','Luísa','Maria','Marta',
                'Nádia','Neuza','Paula','Rosa','Sara','Teresa','Vera','Vitória','Zélia','Zita',
                'Aurora','Beatriz','Brígida','Clara','Cristina','Diana','Edna','Fernanda','Gabriela','Hortência',
                'Júlia','Lídia','Mariana','Natalia','Olga','Patrícia','Renata','Sónia','Tatiana','Yara',
            ],
        ],
        'apelidos' => [
            'Kiala','Muxima','Sango','Nzuzi','Kandimba','Mavinga','Lussati','Kapenda','Tchissola','Malamba',
            'Ngongo','Quissanga','Samba','Tavares','Vieira','Domingos','Chimuco','Cambinda','Catumbela','Cazenga',
            'Dala','Ekuikui','Furtado','Ginga','Henda','Jamba','Luanda','Massango','Nhanga','Zinga',
            'Bungu','Cangolo','Chitunda','Lemba','Nambundi','Kanguza','Pambala','Quibala','Sambo','Tanda',
            'Uamba','Vemba','Xilunda','Yemba','Zau','Chivukuvuku','Kafuxi','Kilamba','Mucumbi',
        ],
        'particulas' => ['da','de','dos'],
    ];
}

function autopreenchimento_gerador_chave_nome($nome) {
    $nome = trim((string) $nome);
    return function_exists('mb_strtolower') ? mb_strtolower($nome, 'UTF-8') : strtolower($nome);
}

function autopreenchimento_gerador_nome_disponivel($sexo, array $listas, array &$usados, $sobrenomePrincipal = null) {
    $nomes = $listas['nomes'][$sexo] ?? [];
    $apelidos = $listas['apelidos'] ?? [];
    $particulas = $listas['particulas'] ?? [];
    if (!$nomes || !$apelidos) return null;
    $sobrenomePrincipal = is_string($sobrenomePrincipal) && $sobrenomePrincipal !== ''
        ? $sobrenomePrincipal
        : null;

    for ($tentativa = 0; $tentativa < 50; $tentativa++) {
        $nomesEscolhidos = $nomes;
        shuffle($nomesEscolhidos);
        $quantidadeNomes = random_int(1, 2);
        $primeiros = array_slice($nomesEscolhidos, 0, $quantidadeNomes);
        $apelidosEscolhidos = $apelidos;
        shuffle($apelidosEscolhidos);
        $quantidadeApelidos = random_int(1, 3);
        $apelidosGerados = array_slice($apelidosEscolhidos, 0, $quantidadeApelidos);
        if ($sobrenomePrincipal !== null) {
            $apelidosGerados = array_values(array_filter($apelidosGerados, function ($apelido) use ($sobrenomePrincipal) {
                return $apelido !== $sobrenomePrincipal;
            }));
            array_pop($apelidosGerados);
            $apelidosGerados[] = $sobrenomePrincipal;
        }
        $particula = $particulas && random_int(0, 1) === 1
            ? $particulas[random_int(0, count($particulas) - 1)]
            : null;
        $palavras = count($primeiros) + count($apelidosGerados) + ($particula !== null ? 1 : 0);
        if ($palavras > 5 && count($apelidosGerados) > 1) {
            $apelidosGerados = array_slice($apelidosGerados, 0, 2);
            $palavras = count($primeiros) + count($apelidosGerados) + ($particula !== null ? 1 : 0);
        }
        if ($palavras < 3) {
            $apelidoExtra = $apelidos[random_int(0, count($apelidos) - 1)];
            if (!in_array($apelidoExtra, $apelidosGerados, true)) {
                $apelidosGerados[] = $apelidoExtra;
            }
            $palavras = count($primeiros) + count($apelidosGerados) + ($particula !== null ? 1 : 0);
        }
        if ($palavras < 3 || $palavras > 5) continue;

        $partes = $primeiros;
        if ($particula !== null) $partes[] = $particula;
        $partes = array_merge($partes, $apelidosGerados);
        $nome = implode(' ', $partes);
        $chave = autopreenchimento_gerador_chave_nome($nome);
        if (!isset($usados[$chave])) {
            $usados[$chave] = true;
            return $nome;
        }
    }
    return null;
}

function autopreenchimento_gerador_telefone($alternativo = false) {
    $numero = '9' . str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT)
        . '000' . ($alternativo ? '1' : '0')
        . str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT);
    return $numero;
}

function autopreenchimento_gerador_data_nascimento() {
    $meses = random_int(0, 24);
    $data = new DateTimeImmutable('today');
    $data = $data->modify('-' . $meses . ' months');
    if ($meses < 24) {
        $data = $data->modify('-' . random_int(0, 27) . ' days');
    }
    return $data->format('Y-m-d');
}

function autopreenchimento_gerador_inserir(PDO $pdo, array $dados, $utilizadorId) {
    $validacao = autopreenchimento_validar($dados);
    if ($validacao['erros']) throw new RuntimeException(implode(' ', $validacao['erros']));
    $dados = $validacao['dados'];
    $stmt = $pdo->prepare(
        'INSERT INTO perfis_demo
         (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,parentesco,telefone,telefone_alt,morada,bairro_nome,origem,ativo,criado_por)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?)'
    );
    $stmt->execute([
        $dados['tipo'],
        $dados['nome'],
        $dados['tipo'] === 'crianca' ? $dados['data_nascimento'] : null,
        $dados['tipo'] === 'crianca' ? $dados['sexo'] : null,
        $dados['tipo'] === 'crianca' ? $dados['encarregado_perfil_id'] : null,
        $dados['tipo'] === 'encarregado' ? $dados['parentesco'] : null,
        $dados['tipo'] === 'encarregado' ? $dados['telefone'] : null,
        $dados['tipo'] === 'encarregado' && $dados['telefone_alt'] !== '' ? $dados['telefone_alt'] : null,
        $dados['tipo'] === 'encarregado' && $dados['morada'] !== '' ? $dados['morada'] : null,
        $dados['tipo'] === 'encarregado' && $dados['bairro_nome'] !== '' ? $dados['bairro_nome'] : null,
        $dados['origem'],
        (int) $utilizadorId,
    ]);
    return (int) $pdo->lastInsertId();
}

function autopreenchimento_gerar(PDO $pdo, $familias, $criancasPorFamilia, $somenteEncarregados, $utilizadorId) {
    $familias = (int) $familias;
    $criancasPorFamilia = (int) $criancasPorFamilia;
    $somenteEncarregados = (bool) $somenteEncarregados;
    if ($familias < 1 || $familias > 25) throw new InvalidArgumentException('Indique entre 1 e 25 famílias.');
    if (!$somenteEncarregados && ($criancasPorFamilia < 1 || $criancasPorFamilia > 3)) {
        throw new InvalidArgumentException('Indique entre 1 e 3 crianças por família.');
    }

    if ($somenteEncarregados) $criancasPorFamilia = 0;
    if ($familias * (1 + $criancasPorFamilia) > 50) {
        throw new InvalidArgumentException('Uma operação pode criar no máximo 50 perfis.');
    }

    $listas = autopreenchimento_gerador_listas();
    $stmt = $pdo->prepare("SELECT nome FROM perfis_demo");
    $stmt->execute();
    $usados = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $nomeExistente) {
        $usados[autopreenchimento_gerador_chave_nome($nomeExistente)] = true;
    }
    $stmt = $pdo->prepare(
        'SELECT nome FROM bairros WHERE ativo = 1 AND eliminado_em IS NULL ORDER BY nome'
    );
    $stmt->execute();
    $bairros = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $propriaTransacao = !$pdo->inTransaction();
    if ($propriaTransacao) $pdo->beginTransaction();
    try {
        $ids = [];
        $quantidadeEncarregados = 0;
        $quantidadeCriancas = 0;
        for ($indiceFamilia = 0; $indiceFamilia < $familias; $indiceFamilia++) {
            $sexosCriancas = [];
            if (!$somenteEncarregados) {
                for ($indiceCrianca = 0; $indiceCrianca < $criancasPorFamilia; $indiceCrianca++) {
                    $sexosCriancas[] = random_int(0, 1) ? 'M' : 'F';
                }
            }
            $todosMasculinos = $sexosCriancas && count(array_filter($sexosCriancas, function ($sexo) { return $sexo === 'M'; })) === count($sexosCriancas);
            $todosFemininos = $sexosCriancas && count(array_filter($sexosCriancas, function ($sexo) { return $sexo === 'F'; })) === count($sexosCriancas);
            $parentesco = $todosMasculinos ? 'Pai' : ($todosFemininos ? 'Mãe' : 'Responsável');
            $sexoEncarregado = $parentesco === 'Pai' ? 'M' : ($parentesco === 'Mãe' ? 'F' : (random_int(0, 1) ? 'M' : 'F'));
            $nomeEncarregado = autopreenchimento_gerador_nome_disponivel(
                $sexoEncarregado,
                $listas,
                $usados
            );
            if ($nomeEncarregado === null) {
                throw new RuntimeException('Não há combinações suficientes de nomes fictícios para concluir o lote.');
            }
            $partesEncarregado = preg_split('/\s+/u', $nomeEncarregado, -1, PREG_SPLIT_NO_EMPTY);
            $sobrenomePrincipal = (string) end($partesEncarregado);
            $nomesCriancas = [];
            foreach ($sexosCriancas as $sexoCrianca) {
                $nomeCrianca = autopreenchimento_gerador_nome_disponivel(
                    $sexoCrianca,
                    $listas,
                    $usados,
                    $sobrenomePrincipal
                );
                if ($nomeCrianca === null) {
                    throw new RuntimeException('Não há combinações suficientes de nomes fictícios para concluir o lote.');
                }
                $nomesCriancas[] = $nomeCrianca;
            }
            $bairro = $bairros ? $bairros[random_int(0, count($bairros) - 1)] : '';
            $dadosEncarregado = [
                'tipo' => 'encarregado',
                'nome' => $nomeEncarregado,
                'parentesco' => $parentesco,
                'telefone' => autopreenchimento_gerador_telefone(false),
                'telefone_alt' => random_int(0, 1) ? autopreenchimento_gerador_telefone(true) : '',
                'morada' => 'Morada fictícia, casa ' . random_int(1, 99),
                'bairro_nome' => $bairro,
                'origem' => 'gerado',
            ];
            $idEncarregado = autopreenchimento_gerador_inserir($pdo, $dadosEncarregado, $utilizadorId);
            $ids[] = $idEncarregado;
            $quantidadeEncarregados++;
            foreach ($nomesCriancas as $indiceCrianca => $nomeCrianca) {
                $dadosCrianca = [
                    'tipo' => 'crianca',
                    'nome' => $nomeCrianca,
                    'data_nascimento' => autopreenchimento_gerador_data_nascimento(),
                    'sexo' => $sexosCriancas[$indiceCrianca],
                    'encarregado_perfil_id' => $idEncarregado,
                    'origem' => 'gerado',
                ];
                $ids[] = autopreenchimento_gerador_inserir($pdo, $dadosCrianca, $utilizadorId);
                $quantidadeCriancas++;
            }
        }
        $contagens = [
            'familias' => $familias,
            'encarregados' => $quantidadeEncarregados,
            'criancas' => $quantidadeCriancas,
            'perfis' => count($ids),
        ];
        registrar_auditoria(
            $pdo,
            'perfis_demo',
            0,
            'gerar_familias',
            'lote',
            null,
            json_encode($contagens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $utilizadorId
        );
        if ($propriaTransacao) $pdo->commit();
        $contagens['ids'] = $ids;
        return $contagens;
    } catch (Throwable $erro) {
        if ($propriaTransacao && $pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function autopreenchimento_eliminar_gerados(PDO $pdo, $utilizadorId) {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT tipo FROM perfis_demo
             WHERE origem = 'gerado' AND eliminado_em IS NULL
             FOR UPDATE"
        );
        $stmt->execute();
        $contagens = ['encarregados' => 0, 'criancas' => 0, 'perfis' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tipo) {
            $contagens[$tipo === 'encarregado' ? 'encarregados' : 'criancas']++;
            $contagens['perfis']++;
        }
        $stmt = $pdo->prepare(
            "UPDATE perfis_demo
             SET ativo = 0, eliminado_em = NOW()
             WHERE origem = 'gerado' AND eliminado_em IS NULL"
        );
        $stmt->execute();
        registrar_auditoria(
            $pdo,
            'perfis_demo',
            0,
            'eliminar_gerados',
            'lote',
            null,
            json_encode($contagens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $utilizadorId
        );
        $pdo->commit();
        return $contagens;
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function autopreenchimento_csv_analisar($conteudo, PDO $pdo) {
    $colunas = ['tipo','nome','data_nascimento','sexo','encarregado_nome','parentesco','telefone','telefone_alt','morada','bairro_nome'];
    if (!is_string($conteudo) || $conteudo === '') return ['linhas' => [], 'erros' => ['O ficheiro CSV está vazio.']];
    if (strlen($conteudo) > 2097152) return ['linhas' => [], 'erros' => ['O ficheiro excede o limite de 2 MB.']];
    if (preg_match('//u', $conteudo) !== 1) return ['linhas' => [], 'erros' => ['O ficheiro CSV não está codificado em UTF-8 válido.']];
    $handle = fopen('php://temp', 'r+');
    if (!$handle) return ['linhas' => [], 'erros' => ['Não foi possível ler o ficheiro CSV.']];
    fwrite($handle, $conteudo);
    rewind($handle);
    $cabecalho = fgetcsv($handle, 8192, ';', '"', '\\');
    if (isset($cabecalho[0])) $cabecalho[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cabecalho[0]);
    if ($cabecalho !== $colunas) {
        fclose($handle);
        return ['linhas' => [], 'erros' => ['Os cabeçalhos não correspondem ao modelo CSV descarregável.']];
    }
    $linhas = [];
    $erros = [];
    $numeroLinha = 1;
    while (($valores = fgetcsv($handle, 8192, ';', '"', '\\')) !== false) {
        $numeroLinha++;
        if ($valores === [null] || $valores === []) continue;
        if ($numeroLinha > 501) {
            $erros[] = 'O ficheiro excede o limite de 500 linhas de dados.';
            break;
        }
        if (count($valores) !== count($colunas)) {
            $erros[] = 'Linha ' . $numeroLinha . ': número de colunas incorrecto.';
            continue;
        }
        $linha = array_combine($colunas, array_map('trim', $valores));
        $linha['origem'] = 'importacao';
        if (!in_array($linha['tipo'], ['crianca', 'encarregado'], true)) {
            $erros[] = 'Linha ' . $numeroLinha . ': tipo inválido.';
            continue;
        }
        if ($linha['tipo'] === 'encarregado') {
            $validacao = autopreenchimento_validar($linha);
            if ($validacao['erros']) {
                $erros[] = 'Linha ' . $numeroLinha . ': ' . implode(' ', $validacao['erros']);
                continue;
            }
        } elseif ($linha['nome'] === '' || !texto_dentro_limite($linha['nome'], 100)
            || !data_iso_valida($linha['data_nascimento']) || $linha['data_nascimento'] > date('Y-m-d')
            || !in_array($linha['sexo'], ['M', 'F'], true)
            || $linha['encarregado_nome'] === '' || !texto_dentro_limite($linha['encarregado_nome'], 100)) {
            $erros[] = 'Linha ' . $numeroLinha . ': dados da criança ou nome do encarregado inválidos.';
            continue;
        }
        $linha['_linha'] = $numeroLinha;
        $linhas[] = $linha;
    }
    fclose($handle);
    if (!$linhas && !$erros) $erros[] = 'O CSV não contém linhas de dados.';

    $chavesNome = static function ($nome) {
        return function_exists('mb_strtolower') ? mb_strtolower($nome, 'UTF-8') : strtolower($nome);
    };
    $nomesEncarregados = [];
    foreach ($linhas as $linha) {
        if ($linha['tipo'] === 'encarregado') $nomesEncarregados[$chavesNome($linha['nome'])] = true;
    }
    $stmt = $pdo->prepare("SELECT nome FROM perfis_demo WHERE tipo='encarregado' AND ativo=1 AND eliminado_em IS NULL");
    $stmt->execute();
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $nome) $nomesEncarregados[$chavesNome($nome)] = true;
    foreach ($linhas as $linha) {
        if ($linha['tipo'] === 'crianca' && !isset($nomesEncarregados[$chavesNome($linha['encarregado_nome'])])) {
            $erros[] = 'Linha ' . $linha['_linha'] . ': o encarregado indicado não existe no catálogo nem no lote.';
        }
    }
    return ['linhas' => $linhas, 'erros' => $erros];
}

function autopreenchimento_importar_lote(PDO $pdo, array $linhas, $utilizadorId) {
    $pdo->beginTransaction();
    try {
        $idsEncarregados = [];
        foreach ($linhas as $linha) {
            if ($linha['tipo'] !== 'encarregado') continue;
            $id = autopreenchimento_guardar($pdo, $linha, 0, $utilizadorId);
            $chave = function_exists('mb_strtolower') ? mb_strtolower($linha['nome'], 'UTF-8') : strtolower($linha['nome']);
            $idsEncarregados[$chave] = $id;
        }
        foreach ($linhas as $linha) {
            if ($linha['tipo'] !== 'crianca') continue;
            $chave = function_exists('mb_strtolower')
                ? mb_strtolower($linha['encarregado_nome'], 'UTF-8')
                : strtolower($linha['encarregado_nome']);
            $idEncarregado = $idsEncarregados[$chave] ?? 0;
            if ($idEncarregado === 0) {
                $stmt = $pdo->prepare("SELECT id FROM perfis_demo WHERE tipo='encarregado' AND nome = ? AND ativo=1 AND eliminado_em IS NULL LIMIT 1");
                $stmt->execute([$linha['encarregado_nome']]);
                $idEncarregado = (int) $stmt->fetchColumn();
            }
            if ($idEncarregado <= 0) throw new RuntimeException('O encarregado associado deixou de estar disponível.');
            $linha['encarregado_perfil_id'] = $idEncarregado;
            autopreenchimento_guardar($pdo, $linha, 0, $utilizadorId);
        }
        registrar_auditoria($pdo, 'perfis_demo', 0, 'importar', 'lote', null, count($linhas) . ' perfil(is)', $utilizadorId);
        $pdo->commit();
        return count($linhas);
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}
