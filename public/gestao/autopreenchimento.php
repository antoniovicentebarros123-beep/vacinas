<?php
require __DIR__ . '/inicio.php';
require_once __DIR__ . '/../../app/core/autopreenchimento.php';
if (!sessao_ativa_e_valida()) redirecionar_gestao('index.php');
exigirPermissao('autopreenchimento.gerir');
$pdo = requer_gestao();
$utilizadorId = (int) $_SESSION['utilizador_id'];
$erros = [];
$relatorioImportacao = $_SESSION['autopreenchimento_importacao_erros'] ?? [];
unset($_SESSION['autopreenchimento_importacao_erros']);
$mensagemImportacao = $_SESSION['autopreenchimento_importacao_mensagem'] ?? '';
unset($_SESSION['autopreenchimento_importacao_mensagem']);
$formPerfil = [
    'tipo' => 'encarregado', 'nome' => '', 'data_nascimento' => '', 'sexo' => '',
    'encarregado_perfil_id' => 0, 'parentesco' => '', 'telefone' => '',
    'telefone_alt' => '', 'morada' => '', 'bairro_nome' => '', 'origem' => 'manual',
];
$idEditar = isset($_GET['editar']) && ctype_digit((string) $_GET['editar']) ? (int) $_GET['editar'] : 0;
$idDuplicar = isset($_GET['duplicar']) && ctype_digit((string) $_GET['duplicar']) ? (int) $_GET['duplicar'] : 0;
$emEdicao = $idEditar > 0;
$tituloFormulario = 'Criar perfil';

function autopreenchimento_exigir_csrf() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit;
    }
    if (!validate_csrf($_POST['csrf_token'] ?? null)) {
        mensagem_flash('erro', 'O pedido expirou ou o token de segurança é inválido.');
        redirecionar_gestao('autopreenchimento.php');
    }
}

function autopreenchimento_csv_campo($valor) {
    $valor = (string) $valor;
    if ($valor !== '' && preg_match('/^[=+\-@\t\r]/', $valor)) $valor = "'" . $valor;
    return $valor;
}

function autopreenchimento_ler_csv($ficheiro, PDO $pdo) {
    if (!is_uploaded_file($ficheiro['tmp_name'] ?? '') || (int) ($ficheiro['size'] ?? 0) <= 0) {
        return ['linhas' => [], 'erros' => ['Seleccione um ficheiro CSV válido.']];
    }
    if ((int) $ficheiro['size'] > 2097152) return ['linhas' => [], 'erros' => ['O ficheiro excede o limite de 2 MB.']];
    $conteudo = file_get_contents($ficheiro['tmp_name']);
    if ($conteudo === false) return ['linhas' => [], 'erros' => ['Não foi possível ler o ficheiro CSV.']];
    return autopreenchimento_csv_analisar($conteudo, $pdo);
}

if (isset($_GET['modelo'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="modelo_perfis_demo.csv"');
    echo "\xEF\xBB\xBFtipo;nome;data_nascimento;sexo;encarregado_nome;parentesco;telefone;telefone_alt;morada;bairro_nome\r\n";
    exit;
}

if (isset($_GET['exportar'])) {
    $stmt = $pdo->prepare(
        'SELECT p.tipo,p.nome,p.data_nascimento,p.sexo,e.nome AS encarregado_nome,
                p.parentesco,p.telefone,p.telefone_alt,p.morada,p.bairro_nome
         FROM perfis_demo p LEFT JOIN perfis_demo e ON e.id=p.encarregado_perfil_id
         WHERE p.eliminado_em IS NULL ORDER BY p.tipo,p.nome'
    );
    $stmt->execute();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="perfis_demo.csv"');
    $saida = fopen('php://output', 'wb');
    fwrite($saida, "\xEF\xBB\xBF");
    fputcsv($saida, ['tipo','nome','data_nascimento','sexo','encarregado_nome','parentesco','telefone','telefone_alt','morada','bairro_nome'], ';', '"', '\\');
    while ($linha = $stmt->fetch(PDO::FETCH_NUM)) {
        fputcsv($saida, array_map('autopreenchimento_csv_campo', $linha), ';', '"', '\\');
    }
    fclose($saida);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    autopreenchimento_exigir_csrf();
    $accao = is_string($_POST['accao'] ?? null) ? $_POST['accao'] : '';
    try {
        if ($accao === 'guardar') {
            $formPerfil = $_POST;
            $validacao = autopreenchimento_validar($_POST);
            $erros = $validacao['erros'];
            if (!$erros) {
                autopreenchimento_guardar($pdo, $_POST, (int) ($_POST['id'] ?? 0), $utilizadorId);
                redirecionar_gestao('autopreenchimento.php', 'sucesso', 'Perfil do catálogo guardado com auditoria.');
            }
            $mensagemImportacao = '';
        } elseif ($accao === 'eliminar' || $accao === 'restaurar') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new InvalidArgumentException('Perfil inválido.');
            autopreenchimento_alterar_estado($pdo, $id, $accao === 'restaurar' ? 1 : 0, $utilizadorId);
            redirecionar_gestao('autopreenchimento.php', 'sucesso', $accao === 'restaurar' ? 'Perfil restaurado com auditoria.' : 'Perfil eliminado logicamente com auditoria.');
        } elseif ($accao === 'alternar_flag') {
            $ativo = ($_POST['ativo'] ?? '') === '1';
            autopreenchimento_alterar_flag($pdo, $ativo, $utilizadorId);
            redirecionar_gestao('autopreenchimento.php', 'sucesso', $ativo ? 'Modo de demonstração activado.' : 'Modo de demonstração desactivado.');
        } elseif ($accao === 'gerar') {
            $familias = filter_var($_POST['familias'] ?? null, FILTER_VALIDATE_INT);
            $criancasPorFamilia = filter_var($_POST['criancas_por_familia'] ?? null, FILTER_VALIDATE_INT);
            $somenteEncarregados = ($_POST['so_encarregados'] ?? '') === '1';
            if ($familias === false || $familias < 1 || $familias > 25) {
                throw new InvalidArgumentException('Indique entre 1 e 25 famílias.');
            }
            if (!$somenteEncarregados && ($criancasPorFamilia === false || $criancasPorFamilia < 1 || $criancasPorFamilia > 3)) {
                throw new InvalidArgumentException('Indique entre 1 e 3 crianças por família.');
            }
            $resultadoGeracao = autopreenchimento_gerar(
                $pdo,
                $familias,
                $somenteEncarregados ? 0 : $criancasPorFamilia,
                $somenteEncarregados,
                $utilizadorId
            );
            redirecionar_gestao(
                'autopreenchimento.php',
                'sucesso',
                'Criadas ' . $resultadoGeracao['familias'] . ' famílias: '
                    . $resultadoGeracao['encarregados'] . ' encarregados e '
                    . $resultadoGeracao['criancas'] . ' crianças.'
            );
        } elseif ($accao === 'eliminar_gerados') {
            $resultadoEliminacao = autopreenchimento_eliminar_gerados($pdo, $utilizadorId);
            redirecionar_gestao(
                'autopreenchimento.php',
                'sucesso',
                'Eliminados ' . $resultadoEliminacao['perfis'] . ' perfis gerados.'
            );
        } elseif ($accao === 'prever_importacao') {
            $resultadoCsv = autopreenchimento_ler_csv($_FILES['csv'] ?? [], $pdo);
            $relatorioImportacao = $resultadoCsv['erros'];
            if (!$relatorioImportacao) {
                $_SESSION['autopreenchimento_importacao_linhas'] = $resultadoCsv['linhas'];
                $_SESSION['autopreenchimento_importacao_erros'] = [];
                $_SESSION['autopreenchimento_importacao_mensagem'] = count($resultadoCsv['linhas']) . ' linha(s) válidas. Confirme a pré-visualização para importar.';
                redirecionar_gestao('autopreenchimento.php#importacao');
            }
            $_SESSION['autopreenchimento_importacao_linhas'] = [];
            $_SESSION['autopreenchimento_importacao_erros'] = $relatorioImportacao;
            redirecionar_gestao('autopreenchimento.php#importacao', 'erro', implode(' ', $relatorioImportacao));
        } elseif ($accao === 'confirmar_importacao') {
            $linhas = $_SESSION['autopreenchimento_importacao_linhas'] ?? [];
            unset($_SESSION['autopreenchimento_importacao_linhas']);
            if (!is_array($linhas) || !$linhas) throw new RuntimeException('A pré-visualização expirou. Carregue novamente o CSV.');
            $importados = autopreenchimento_importar_lote($pdo, $linhas, $utilizadorId);
            redirecionar_gestao('autopreenchimento.php', 'sucesso', $importados . ' perfil(is) importado(s) numa transacção.');
        } else {
            throw new InvalidArgumentException('Operação inválida.');
        }
    } catch (Throwable $erro) {
        error_log('Erro na gestão do catálogo de demonstração: ' . $erro->getMessage());
        $erros[] = $erro instanceof InvalidArgumentException || $erro instanceof RuntimeException
            ? $erro->getMessage()
            : 'Não foi possível concluir a operação no catálogo.';
    }
}

if ($emEdicao || $idDuplicar > 0) {
    $perfilBase = autopreenchimento_obter($pdo, $emEdicao ? $idEditar : $idDuplicar);
    if (!$perfilBase) {
        http_response_code(404);
        exit('Perfil de demonstração não encontrado.');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $emEdicao) {
        $formPerfil = $perfilBase;
        $formPerfil['origem'] = $emEdicao ? $perfilBase['origem'] : 'manual';
    }
    if ($emEdicao) $tituloFormulario = 'Editar perfil';
    if ($idDuplicar > 0) $tituloFormulario = 'Duplicar perfil';
}

$ativo = autopreenchimento_ativo($pdo);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM perfis_demo WHERE ativo=1 AND eliminado_em IS NULL');
$stmt->execute();
$totalActivos = (int) $stmt->fetchColumn();
$termo = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$tipoFiltro = isset($_GET['tipo']) && is_string($_GET['tipo']) ? $_GET['tipo'] : '';
$origemFiltro = isset($_GET['origem']) && is_string($_GET['origem']) ? $_GET['origem'] : '';
$estadoFiltro = isset($_GET['estado']) && is_string($_GET['estado']) ? $_GET['estado'] : 'activos';
$pagina = isset($_GET['pagina']) && ctype_digit((string) $_GET['pagina']) ? (int) $_GET['pagina'] : 1;
$lista = autopreenchimento_listar($pdo, $termo, $tipoFiltro, $origemFiltro, $estadoFiltro, $pagina);
$stmt = $pdo->prepare("SELECT id,nome FROM perfis_demo WHERE tipo='encarregado' AND ativo=1 AND eliminado_em IS NULL ORDER BY nome");
$stmt->execute();
$encarregadosDemo = $stmt->fetchAll();
$tituloGestao = 'Catálogo de demonstração';
$menuGestao = 'autopreenchimento.php';
require __DIR__ . '/../../app/views/partials/gestao_inicio.php';
?>
<section class="modulo-cabecalho">
    <div>
        <h1>Catálogo de demonstração</h1>
        <p>Perfis exclusivamente fictícios. Estado: <strong><?php echo $ativo ? 'activo' : 'desligado'; ?></strong> · <?php echo $totalActivos; ?> perfil(is) activo(s).</p>
    </div>
    <div class="modulo-acoes">
        <a class="botao botao-secundario" href="<?php echo e(url_gestao() . 'autopreenchimento.php?modelo=csv'); ?>">Descarregar modelo CSV</a>
        <a class="botao botao-secundario" href="<?php echo e(url_gestao() . 'autopreenchimento.php?exportar=1'); ?>">Exportar CSV</a>
    </div>
</section>

<?php foreach ($erros as $erro): ?><div data-flash data-flash-tipo="erro"><?php echo e($erro); ?></div><?php endforeach; ?>
<?php if ($mensagemImportacao !== ''): ?><div data-flash data-flash-tipo="info"><?php echo e($mensagemImportacao); ?></div><?php endif; ?>
<?php if ($relatorioImportacao): ?>
<section class="cartao" aria-labelledby="relatorio-importacao">
    <h2 id="relatorio-importacao">Linhas inválidas — importação não efectuada</h2>
    <ul><?php foreach ($relatorioImportacao as $erroCsv): ?><li><?php echo e($erroCsv); ?></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<section class="cartao">
    <h2>Interruptor</h2>
    <?php if (!$ativo): ?><p>O catálogo está desligado; a API responderá como indisponível e os formulários não mostrarão sugestões.</p><?php endif; ?>
    <form method="post" action="<?php echo e(url_gestao() . 'autopreenchimento.php'); ?>" data-confirm="<?php echo $ativo ? 'Os formulários deixarão de sugerir perfis.' : 'Os perfis fictícios ficarão disponíveis nos formulários de criação.'; ?>" data-confirm-titulo="<?php echo $ativo ? 'Desligar modo demonstração' : 'Ligar modo demonstração'; ?>" data-confirm-botao="<?php echo $ativo ? 'Desligar' : 'Ligar'; ?>"<?php echo $ativo ? ' data-confirm-perigo' : ''; ?>>
        <?php echo csrf_field(); ?><input type="hidden" name="accao" value="alternar_flag"><input type="hidden" name="ativo" value="<?php echo $ativo ? '0' : '1'; ?>">
        <button class="botao <?php echo $ativo ? 'botao-perigo' : 'botao-primario'; ?>" type="submit"><?php echo $ativo ? 'Desligar' : 'Ligar'; ?> modo de demonstração</button>
    </form>
</section>

<section class="cartao" id="perfil">
    <h2><?php echo e($tituloFormulario); ?></h2>
    <form method="post" action="<?php echo e(url_gestao() . 'autopreenchimento.php'); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="accao" value="guardar">
        <input type="hidden" name="id" value="<?php echo $emEdicao ? (int) $idEditar : 0; ?>">
        <input type="hidden" name="origem" value="<?php echo e($formPerfil['origem'] ?? 'manual'); ?>">
        <div class="grelha-formulario">
            <div class="campo"><label for="tipo">Tipo *</label><select id="tipo" name="tipo" required<?php echo $emEdicao ? ' disabled' : ''; ?>><option value="encarregado"<?php echo ($formPerfil['tipo'] ?? '') === 'encarregado' ? ' selected' : ''; ?>>Encarregado</option><option value="crianca"<?php echo ($formPerfil['tipo'] ?? '') === 'crianca' ? ' selected' : ''; ?>>Criança</option></select><?php if ($emEdicao): ?><input type="hidden" name="tipo" value="<?php echo e($formPerfil['tipo']); ?>"><?php endif; ?></div>
            <div class="campo campo-amplo"><label for="nome">Nome completo *</label><input id="nome" name="nome" maxlength="100" required value="<?php echo e($formPerfil['nome'] ?? ''); ?>"></div>
            <div class="campo"><label for="data_nascimento">Data de nascimento</label><input type="date" id="data_nascimento" name="data_nascimento" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($formPerfil['data_nascimento'] ?? ''); ?>"></div>
            <div class="campo"><label for="sexo">Sexo</label><select id="sexo" name="sexo"><option value="">Não aplicável</option><option value="M"<?php echo ($formPerfil['sexo'] ?? '') === 'M' ? ' selected' : ''; ?>>Masculino</option><option value="F"<?php echo ($formPerfil['sexo'] ?? '') === 'F' ? ' selected' : ''; ?>>Feminino</option></select></div>
            <div class="campo"><label for="encarregado_perfil_id">Encarregado do catálogo</label><select id="encarregado_perfil_id" name="encarregado_perfil_id"><option value="">Seleccione</option><?php foreach ($encarregadosDemo as $encDemo): ?><option value="<?php echo (int) $encDemo['id']; ?>"<?php echo (int) ($formPerfil['encarregado_perfil_id'] ?? 0) === (int) $encDemo['id'] ? ' selected' : ''; ?>><?php echo e($encDemo['nome']); ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="parentesco">Parentesco</label><input id="parentesco" name="parentesco" maxlength="50" value="<?php echo e($formPerfil['parentesco'] ?? ''); ?>"></div>
            <div class="campo"><label for="telefone">Telefone</label><input id="telefone" name="telefone" maxlength="20" value="<?php echo e($formPerfil['telefone'] ?? ''); ?>"></div>
            <div class="campo"><label for="telefone_alt">Telefone alternativo</label><input id="telefone_alt" name="telefone_alt" maxlength="20" value="<?php echo e($formPerfil['telefone_alt'] ?? ''); ?>"></div>
            <div class="campo campo-amplo"><label for="morada">Morada</label><textarea id="morada" name="morada" maxlength="500"><?php echo e($formPerfil['morada'] ?? ''); ?></textarea></div>
            <div class="campo"><label for="bairro_nome">Bairro (por nome)</label><input id="bairro_nome" name="bairro_nome" maxlength="100" value="<?php echo e($formPerfil['bairro_nome'] ?? ''); ?>"></div>
        </div>
        <div class="formulario-acoes"><button class="botao botao-primario" type="submit"><?php echo $emEdicao ? 'Guardar alterações' : 'Criar perfil'; ?></button><a class="botao botao-secundario" href="<?php echo e(url_gestao() . 'autopreenchimento.php'); ?>">Limpar</a></div>
    </form>
</section>

<section class="cartao" id="importacao">
    <h2>Importar CSV</h2>
    <p>UTF-8, separador ponto e vírgula, até 2 MB e 500 linhas. Qualquer linha inválida bloqueia todo o lote.</p>
    <form method="post" enctype="multipart/form-data" action="<?php echo e(url_gestao() . 'autopreenchimento.php'); ?>">
        <?php echo csrf_field(); ?><input type="hidden" name="accao" value="prever_importacao">
        <div class="campo"><label for="csv">Ficheiro CSV</label><input id="csv" type="file" name="csv" accept=".csv,text/csv" required></div>
        <button class="botao botao-secundario" type="submit">Pré-visualizar importação</button>
    </form>
    <?php if (!empty($_SESSION['autopreenchimento_importacao_linhas'])): ?>
        <p><?php echo count($_SESSION['autopreenchimento_importacao_linhas']); ?> linha(s) válidas prontas para importar.</p>
        <div class="tabela-container">
            <table class="tabela">
                <caption>Pré-visualização (até 20 linhas)</caption>
                <thead><tr><th>Tipo</th><th>Nome</th><th>Data nascimento</th><th>Encarregado associado</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($_SESSION['autopreenchimento_importacao_linhas'], 0, 20) as $linhaPreview): ?>
                    <tr><td><?php echo e($linhaPreview['tipo']); ?></td><td><?php echo e($linhaPreview['nome']); ?></td><td><?php echo e($linhaPreview['data_nascimento'] ?? ''); ?></td><td><?php echo e($linhaPreview['encarregado_nome'] ?? ''); ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <form method="post" action="<?php echo e(url_gestao() . 'autopreenchimento.php'); ?>" data-confirm="Todos os perfis pré-visualizados serão gravados numa única transacção." data-confirm-titulo="Confirmar importação" data-confirm-botao="Importar">
            <?php echo csrf_field(); ?><input type="hidden" name="accao" value="confirmar_importacao">
            <button class="botao botao-primario" type="submit">Confirmar importação</button>
        </form>
    <?php endif; ?>
</section>

<section class="cartao">
    <h2>Gerador de perfis fictícios</h2>
    <form method="post" action="<?php echo e(url_gestao() . 'autopreenchimento.php'); ?>" data-confirm="Serão criadas famílias fictícias, com encarregados e crianças associadas." data-confirm-titulo="Gerar famílias" data-confirm-botao="Gerar">
        <?php echo csrf_field(); ?><input type="hidden" name="accao" value="gerar">
        <div class="campo"><label for="familias">Número de famílias (1 a 25)</label><input type="number" id="familias" name="familias" min="1" max="25" value="5" required></div>
        <div class="campo"><label for="criancas_por_familia">Crianças por família (1 a 3)</label><input type="number" id="criancas_por_familia" name="criancas_por_familia" min="1" max="3" value="2" required></div>
        <div class="campo campo-checkbox"><label for="so_encarregados"><input type="checkbox" id="so_encarregados" name="so_encarregados" value="1"> Gerar só encarregados</label></div>
        <button class="botao botao-secundario" type="submit">Gerar famílias</button>
    </form>
    <form method="post" action="<?php echo e(url_gestao() . 'autopreenchimento.php'); ?>" data-confirm="Todos os perfis com origem «gerado» serão eliminados logicamente." data-confirm-titulo="Eliminar perfis gerados" data-confirm-botao="Eliminar gerados" data-confirm-perigo>
        <?php echo csrf_field(); ?><input type="hidden" name="accao" value="eliminar_gerados">
        <button class="botao botao-perigo" type="submit">Eliminar perfis gerados</button>
    </form>
</section>

<section class="cartao">
    <h2>Perfis do catálogo</h2>
    <form class="barra-pesquisa" method="get" action="<?php echo e(url_gestao() . 'autopreenchimento.php'); ?>" data-pesquisa="perfis_demo" data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>" data-pesquisa-alvo="#pesquisa-perfis-demo" data-pesquisa-contador="#pesquisa-perfis-demo-contador" data-pesquisa-estado="#pesquisa-perfis-demo-estado" data-pesquisa-paginacao="#pesquisa-perfis-demo-paginacao" data-pesquisa-permite-vazio="true">
        <div class="campo"><label for="q">Pesquisar nome</label><input type="search" id="q" name="q" value="<?php echo e($termo); ?>" placeholder="Nome completo ou parte"></div>
        <div class="campo"><label for="filtro_tipo">Tipo</label><select id="filtro_tipo" name="tipo"><option value="">Todos</option><option value="crianca"<?php echo $tipoFiltro === 'crianca' ? ' selected' : ''; ?>>Criança</option><option value="encarregado"<?php echo $tipoFiltro === 'encarregado' ? ' selected' : ''; ?>>Encarregado</option></select></div>
        <div class="campo"><label for="filtro_origem">Origem</label><select id="filtro_origem" name="origem"><option value="">Todas</option><?php foreach (['seed','manual','importacao','gerado'] as $origem): ?><option value="<?php echo e($origem); ?>"<?php echo $origemFiltro === $origem ? ' selected' : ''; ?>><?php echo e(ucfirst($origem)); ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="filtro_estado">Estado</label><select id="filtro_estado" name="estado"><option value="activos"<?php echo $estadoFiltro === 'activos' ? ' selected' : ''; ?>>Activos</option><option value="eliminados"<?php echo $estadoFiltro === 'eliminados' ? ' selected' : ''; ?>>Eliminados</option><option value="todos"<?php echo $estadoFiltro === 'todos' ? ' selected' : ''; ?>>Todos</option></select></div>
        <button type="submit" class="botao botao-secundario">Pesquisar</button>
    </form>
    <p id="pesquisa-perfis-demo-estado" role="status" aria-live="polite"></p>
    <div class="tabela-container">
        <table class="tabela"><caption class="so-leitor">Perfis de demonstração</caption><thead><tr><th>Nome</th><th>Tipo</th><th>Origem</th><th>Estado</th><th>Encarregado associado</th><th>Actualizado</th><th class="acoes">Ações</th></tr></thead>
            <tbody id="pesquisa-perfis-demo">
                <?php if (!$lista['itens']): ?><tr><td class="vazio" colspan="7">Nenhum perfil encontrado.</td></tr>
                <?php else: foreach ($lista['itens'] as $perfilDemo): require __DIR__ . '/../../app/views/partials/pesquisa_perfil_demo_linha.php'; endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <div class="paginacao">
        <span id="pesquisa-perfis-demo-contador" class="paginacao-info" aria-live="polite">A mostrar <?php echo count($lista['itens']); ?> de <?php echo $lista['total']; ?> perfil(is)</span>
        <div id="pesquisa-perfis-demo-paginacao" class="modulo-acoes" <?php echo $lista['paginas'] > 1 ? '' : 'hidden'; ?>>
            <?php if ($lista['pagina'] > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_gestao() . 'autopreenchimento.php?pagina=' . ($lista['pagina'] - 1)); ?>">Anterior</a><?php endif; ?>
            <?php if ($lista['pagina'] < $lista['paginas']): ?><a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_gestao() . 'autopreenchimento.php?pagina=' . ($lista['pagina'] + 1)); ?>">Seguinte</a><?php endif; ?>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../../app/views/partials/gestao_fim.php'; ?>
