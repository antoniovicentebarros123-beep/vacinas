<?php
/**
 * Consulta de lotes e saldos calculados a partir dos movimentos.
 */

require_once __DIR__ . '/../app/core/stock.php';
require_once __DIR__ . '/../app/core/pesquisa.php';
ini_set('display_errors', config('display_errors', config('debug', false)) ? '1' : '0');
iniciar_sessao_segura();
exigirPermissao('stock.listar');

$pdo = conexao_app();
$vacinaId = isset($_GET['vacina_id']) && is_scalar($_GET['vacina_id']) ? (int) $_GET['vacina_id'] : 0;
$termo = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$resultadoPesquisa = pesquisa_executar($pdo, 'stock', $termo, 50, ['vacina_id' => $vacinaId]);
$lotes = $resultadoPesquisa['itens'];
$vacinas = listar_vacinas_stock($pdo);
$limiares = $resultadoPesquisa['limiares'];
$podeGerir = can(perfil_atual(), 'stock.movimento');
$totalDoses = $resultadoPesquisa['doses'];
$alertas = $resultadoPesquisa['alertas'];
$totalLotes = $resultadoPesquisa['total'];

$tituloPagina = 'Stock';
$menuAtual = 'stock.php';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div>
        <h1>Stock de vacinas</h1>
        <p>Os saldos são calculados a partir dos movimentos registados. Os lotes vencidos não contam como doses disponíveis.</p>
    </div>
    <?php if ($podeGerir): ?>
        <div class="modulo-acoes">
            <a class="botao" href="<?php echo e(url_publica() . 'stock_lote_form.php'); ?>">Novo lote</a>
            <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'stock_movimento_form.php'); ?>">Registar movimento</a>
        </div>
    <?php endif; ?>
</section>

<section class="cartao" aria-label="Resumo do stock">
    <div class="resumo-inline">
        <div><strong class="stock-total-doses"><?php echo e($totalDoses); ?></strong><span>Doses no inventário</span></div>
        <div><strong id="stock-lotes-total"><?php echo e($totalLotes); ?></strong><span>Lotes no resultado</span></div>
        <div><strong class="stock-total-alertas"><?php echo e($alertas); ?></strong><span>Lotes com alerta</span></div>
        <div><strong><?php echo e($limiares['validade_dias']); ?> dias</strong><span>Aviso de validade</span></div>
        <div><strong><?php echo e($limiares['minimo_doses']); ?> doses</strong><span>Limite de stock baixo</span></div>
    </div>
</section>

<section class="cartao">
    <form method="GET" action="<?php echo e(url_publica() . 'stock.php'); ?>" class="barra-pesquisa" data-pesquisa="stock" data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>" data-pesquisa-alvo="#stock-lotes-corpo" data-pesquisa-contador="#stock-pesquisa-estado" data-pesquisa-estado="#stock-pesquisa-estado" data-pesquisa-total="#stock-lotes-total" data-pesquisa-doses=".stock-total-doses" data-pesquisa-alertas=".stock-total-alertas" data-pesquisa-permite-vazio="true" data-pesquisa-limpa-pagina="true">
        <div class="campo">
            <label for="q">Pesquisar lote ou fabricante</label>
            <input type="search" id="q" name="q" value="<?php echo e($termo); ?>" maxlength="100" data-pesquisa-campo>
        </div>
        <div class="campo">
            <label for="vacina_id">Vacina</label>
            <select id="vacina_id" name="vacina_id">
                <option value="0">Todas as vacinas</option>
                <?php foreach ($vacinas as $vacina): ?>
                    <option value="<?php echo e($vacina['id']); ?>"<?php echo $vacinaId === (int) $vacina['id'] ? ' selected' : ''; ?>><?php echo e($vacina['nome']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="botao botao-secundario" type="submit">Filtrar</button>
        <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'stock.php'); ?>">Limpar</a>
    </form>
</section>

<section class="cartao">
    <h2>Lotes</h2>
    <p id="stock-pesquisa-estado" class="ajuda" role="status" aria-live="polite"><?php if ($totalLotes > count($lotes)): ?>A mostrar <?php echo e(count($lotes)); ?> de <?php echo e($totalLotes); ?>, refine a pesquisa.<?php elseif ($totalLotes > 0): ?><?php echo e($totalLotes); ?> <?php echo $totalLotes === 1 ? 'resultado encontrado.' : 'resultados encontrados.'; ?><?php else: ?>Nenhum lote encontrado.<?php endif; ?></p>
    <div class="tabela-container">
        <table class="tabela">
            <caption class="sr-only">Lotes, validades, saldos e estados de stock</caption>
            <thead><tr><th scope="col">Vacina</th><th scope="col">Lote</th><th scope="col">Fabricante</th><th scope="col">Validade</th><th scope="col" class="numero">Saldo</th><th scope="col">Estado</th><th scope="col" class="acoes">Detalhe</th></tr></thead>
            <tbody id="stock-lotes-corpo">
                <?php if (!$lotes): ?><tr><td colspan="7" class="vazio">Nenhum lote encontrado.</td></tr><?php endif; ?>
                <?php foreach ($lotes as $lote): ?>
                    <?php $estado = estado_stock_lote($lote, $limiares); ?>
                    <?php require __DIR__ . '/../app/views/partials/pesquisa_stock_linha.php'; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if (!$podeGerir): ?>
    <p class="ajuda-destaque">Consulta apenas. Entradas, perdas e ajustes são registados pelo responsável de stock.</p>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
