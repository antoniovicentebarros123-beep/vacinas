<?php
/**
 * Lista agregada de crianças com doses em atraso.
 */

require_once __DIR__ . '/../app/core/pesquisa.php';
require_once __DIR__ . '/../app/core/whatsapp.php';
ini_set('display_errors', config('display_errors', config('debug', false)) ? '1' : '0');
iniciar_sessao_segura();
exigirPermissao('faltoso.listar');

$pdo = conexao_app();
$estadosPermitidos = ['em_atraso', 'a_vencer', 'em_dia', 'todos'];
$faixasPermitidas = ['', '1_30', '31_90', 'mais_90'];
$ordensPermitidas = ['dias_atraso', 'processo', 'encarregado', 'contacto', 'doses'];
$termo = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$estado = is_string($_GET['estado'] ?? null) && in_array($_GET['estado'], $estadosPermitidos, true)
    ? $_GET['estado'] : 'em_atraso';
$faixaAtraso = is_string($_GET['faixa_atraso'] ?? null) && in_array($_GET['faixa_atraso'], $faixasPermitidas, true)
    ? $_GET['faixa_atraso'] : '';
$ordem = is_string($_GET['ordem'] ?? null) && in_array($_GET['ordem'], $ordensPermitidos, true)
    ? $_GET['ordem'] : 'dias_atraso';
$sentido = is_string($_GET['sentido'] ?? null) && $_GET['sentido'] === 'asc' ? 'asc' : 'desc';
$bairroId = is_string($_GET['bairro_id'] ?? null) && preg_match('/^\d+$/', $_GET['bairro_id'])
    ? (int) $_GET['bairro_id'] : 0;
$vacinaId = is_string($_GET['vacina_id'] ?? null) && preg_match('/^\d+$/', $_GET['vacina_id'])
    ? (int) $_GET['vacina_id'] : 0;
$pagina = isset($_GET['pagina']) && is_scalar($_GET['pagina']) ? max(1, (int) $_GET['pagina']) : 1;
$nuncaContactado = isset($_GET['nunca_contactado']) && $_GET['nunca_contactado'] === '1';
$filtros = [
    'q' => $termo,
    'estado' => $estado,
    'faixa_atraso' => $faixaAtraso,
    'ordem' => $ordem,
    'sentido' => $sentido,
    'bairro_id' => $bairroId,
    'vacina_id' => $vacinaId,
    'nunca_contactado' => $nuncaContactado,
    'pagina' => $pagina,
];
$resultado = listar_faltosos_recepcao($pdo, $filtros, 20);
$whatsappAtivo = obter_configuracao_bd($pdo, 'whatsapp_faltosos_ativo', '1') === '1';
$whatsappIndicativo = obter_configuracao_bd($pdo, 'whatsapp_indicativo', '244');

$stmtBairros = $pdo->prepare('SELECT id, nome FROM bairros WHERE ativo = TRUE ORDER BY nome, id');
$stmtBairros->execute();
$bairros = $stmtBairros->fetchAll();
$stmtVacinas = $pdo->prepare(
    'SELECT DISTINCT v.id, v.nome
     FROM vacinas v
     INNER JOIN calendario_vacinal cv ON cv.vacina_id = v.id
     WHERE v.ativo = TRUE AND v.eliminado_em IS NULL
       AND cv.ativo = TRUE AND cv.eliminado_em IS NULL
     ORDER BY v.nome, v.id'
);
$stmtVacinas->execute();
$vacinas = $stmtVacinas->fetchAll();

$filtrosUrl = [
    'q' => $termo,
    'estado' => $estado,
    'faixa_atraso' => $faixaAtraso,
    'bairro_id' => $bairroId ?: '',
    'vacina_id' => $vacinaId ?: '',
    'nunca_contactado' => $nuncaContactado ? '1' : '',
];
$urlOrdenar = function ($campo) use ($filtrosUrl, $ordem, $sentido) {
    $parametros = $filtrosUrl;
    $parametros['ordem'] = $campo;
    $parametros['sentido'] = $ordem === $campo && $sentido === 'desc' ? 'asc' : 'desc';
    return url_publica() . 'faltosos.php?' . http_build_query($parametros);
};
$paginacao = $filtrosUrl;
$paginacao['ordem'] = $ordem;
$paginacao['sentido'] = $sentido;
$tituloPagina = 'Faltosos';
$menuAtual = 'faltosos.php';
$scriptPagina = 'whatsapp-faltosos.js';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div>
        <h1>Faltosos</h1>
        <p>Uma linha por criança. O cálculo é indicativo e as doses anuladas não contam como cumpridas.</p>
    </div>
</section>

<div class="aviso-clinico" role="note">Valores clínicos por validar pela equipa clínica: o cálculo é indicativo. Regras com valor NULL são ignoradas.</div>

<section class="cartao">
    <form method="GET" action="<?php echo e(url_publica() . 'faltosos.php'); ?>"
          class="barra-pesquisa"
          data-pesquisa="faltosos"
          data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>"
          data-pesquisa-alvo="#faltosos-resultados"
          data-pesquisa-contador="#faltosos-contador"
          data-pesquisa-estado="#faltosos-estado"
          data-pesquisa-paginacao="#faltosos-paginacao"
          data-pesquisa-limpa-pagina="true"
          data-pesquisa-permite-vazio="true">
        <div class="campo">
            <label for="q">Pesquisar processo, criança ou encarregado</label>
            <input type="search" id="q" name="q" value="<?php echo e($termo); ?>" maxlength="100" data-pesquisa-campo>
        </div>
        <div class="campo">
            <label for="bairro_id">Bairro</label>
            <select id="bairro_id" name="bairro_id">
                <option value="0">Todos</option>
                <?php foreach ($bairros as $bairro): ?>
                    <option value="<?php echo (int) $bairro['id']; ?>"<?php echo $bairroId === (int) $bairro['id'] ? ' selected' : ''; ?>><?php echo e($bairro['nome']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="vacina_id">Vacina</label>
            <select id="vacina_id" name="vacina_id">
                <option value="0">Todas</option>
                <?php foreach ($vacinas as $vacina): ?>
                    <option value="<?php echo (int) $vacina['id']; ?>"<?php echo $vacinaId === (int) $vacina['id'] ? ' selected' : ''; ?>><?php echo e($vacina['nome']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="faixa_atraso">Faixa de atraso</label>
            <select id="faixa_atraso" name="faixa_atraso">
                <option value="">Todas</option>
                <option value="1_30"<?php echo $faixaAtraso === '1_30' ? ' selected' : ''; ?>>1–30 dias</option>
                <option value="31_90"<?php echo $faixaAtraso === '31_90' ? ' selected' : ''; ?>>31–90 dias</option>
                <option value="mais_90"<?php echo $faixaAtraso === 'mais_90' ? ' selected' : ''; ?>>Mais de 90 dias</option>
            </select>
        </div>
        <div class="campo">
            <label for="estado">Estado actual</label>
            <select id="estado" name="estado">
                <option value="em_atraso"<?php echo $estado === 'em_atraso' ? ' selected' : ''; ?>>Em atraso</option>
                <option value="a_vencer"<?php echo $estado === 'a_vencer' ? ' selected' : ''; ?>>A vencer</option>
                <option value="em_dia"<?php echo $estado === 'em_dia' ? ' selected' : ''; ?>>Em dia</option>
                <option value="todos"<?php echo $estado === 'todos' ? ' selected' : ''; ?>>Todas as pendentes</option>
            </select>
        </div>
        <div class="campo campo-checkbox">
            <label for="nunca_contactado">
                <input type="checkbox" id="nunca_contactado" name="nunca_contactado" value="1"<?php echo $nuncaContactado ? ' checked' : ''; ?>>
                Nunca contactado
            </label>
        </div>
        <input type="hidden" name="ordem" value="<?php echo e($ordem); ?>">
        <input type="hidden" name="sentido" value="<?php echo e($sentido); ?>">
        <button class="botao botao-secundario" type="submit">Filtrar</button>
        <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'faltosos.php'); ?>">Limpar</a>
    </form>
</section>

<p id="faltosos-contador" aria-live="polite">
    A mostrar <?php echo count($resultado['registos']); ?> de <?php echo (int) $resultado['total']; ?> crianças.
</p>
<p id="faltosos-estado" role="status" aria-live="polite"></p>

<section class="cartao">
    <h2>Crianças com doses em atraso</h2>
    <div class="tabela-container">
        <table class="tabela">
            <caption class="sr-only">Crianças com doses em atraso, contacto e acção</caption>
            <thead>
                <tr>
                    <th scope="col">Criança</th>
                    <th scope="col" aria-sort="<?php echo $ordem === 'processo' ? ($sentido === 'asc' ? 'ascending' : 'descending') : 'none'; ?>"><a href="<?php echo e($urlOrdenar('processo')); ?>">Processo</a></th>
                    <th scope="col" aria-sort="<?php echo $ordem === 'encarregado' ? ($sentido === 'asc' ? 'ascending' : 'descending') : 'none'; ?>"><a href="<?php echo e($urlOrdenar('encarregado')); ?>">Encarregado</a></th>
                    <th scope="col">Telefone</th>
                    <th scope="col" aria-sort="<?php echo $ordem === 'doses' ? ($sentido === 'asc' ? 'ascending' : 'descending') : 'none'; ?>"><a href="<?php echo e($urlOrdenar('doses')); ?>">Doses em atraso</a></th>
                    <th scope="col" class="numero" aria-sort="<?php echo $ordem === 'dias_atraso' ? ($sentido === 'asc' ? 'ascending' : 'descending') : 'none'; ?>"><a href="<?php echo e($urlOrdenar('dias_atraso')); ?>">Dias de atraso</a></th>
                    <th scope="col" aria-sort="<?php echo $ordem === 'contacto' ? ($sentido === 'asc' ? 'ascending' : 'descending') : 'none'; ?>"><a href="<?php echo e($urlOrdenar('contacto')); ?>">Último contacto</a></th>
                    <th scope="col" class="acoes">Acção</th>
                </tr>
            </thead>
            <tbody id="faltosos-resultados">
                <?php if (!$resultado['registos']): ?>
                    <?php pesquisa_renderizar_vazio('faltosos', 'Nenhuma criança encontrada para estes filtros.'); ?>
                <?php else: ?>
                    <?php foreach ($resultado['registos'] as $faltoso): ?>
                        <?php require __DIR__ . '/../app/views/partials/pesquisa_faltoso_linha.php'; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($resultado['paginas'] > 1): ?>
    <nav id="faltosos-paginacao" class="paginacao" aria-label="Paginação dos faltosos">
        <?php if ($resultado['pagina'] > 1): ?>
            <?php $anterior = $paginacao; $anterior['pagina'] = $resultado['pagina'] - 1; ?>
            <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'faltosos.php?' . http_build_query($anterior)); ?>">Anterior</a>
        <?php endif; ?>
        <span class="paginacao-info">Página <?php echo (int) $resultado['pagina']; ?> de <?php echo (int) $resultado['paginas']; ?></span>
        <?php if ($resultado['pagina'] < $resultado['paginas']): ?>
            <?php $seguinte = $paginacao; $seguinte['pagina'] = $resultado['pagina'] + 1; ?>
            <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'faltosos.php?' . http_build_query($seguinte)); ?>">Seguinte</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>

<p class="ajuda-destaque">O aviso de “a vencer” usa um limite operacional configurável e não substitui uma janela clínica. Não são enviados SMS automáticos.</p>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
