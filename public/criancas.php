<?php
require_once __DIR__ . '/../app/core/criancas.php';
ini_set('display_errors', config('display_errors', false) ? '1' : '0');
iniciar_sessao_segura();
requer_login();
exigirPermissao('crianca.listar');

$pdo = conexao_app();
$termo = (string) ($_GET['q'] ?? '');
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
$resultado = pesquisar_criancas($pdo, $termo, $pagina);
$tituloPagina = 'Crianças';
$menuAtual = 'criancas.php';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div>
        <h1>Crianças e encarregados</h1>
        <p>Pesquise pelo nome, número de processo, número do cartão ou telefone do encarregado.</p>
    </div>
    <div class="modulo-acoes">
        <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'encarregados.php'); ?>">Encarregados</a>
        <?php if (can(perfil_atual(), 'crianca.criar')): ?>
            <a class="botao" href="<?php echo e(url_publica() . 'crianca_form.php'); ?>"><?php echo icone('baby'); ?>Cadastrar criança</a>
        <?php endif; ?>
    </div>
</section>

<section class="cartao" aria-label="Pesquisa de crianças">
    <form method="GET" class="barra-pesquisa" data-pesquisa="criancas" data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>" data-pesquisa-alvo="#pesquisa-criancas" data-pesquisa-contador="#pesquisa-criancas-contador" data-pesquisa-estado="#pesquisa-criancas-estado" data-pesquisa-paginacao="#pesquisa-criancas-paginacao">
        <div class="campo">
            <label for="q">Pesquisar</label>
            <input type="search" id="q" name="q" value="<?php echo e($termo); ?>" maxlength="100" placeholder="Nome, processo, cartão ou telefone">
        </div>
        <button class="botao" type="submit">Pesquisar</button>
        <?php if ($termo !== ''): ?>
            <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'criancas.php'); ?>">Limpar</a>
        <?php endif; ?>
    </form>
    <p id="pesquisa-criancas-estado" role="status" aria-live="polite"></p>
</section>

<section class="cartao">
    <div class="paginacao">
        <div id="pesquisa-criancas-contador" aria-live="polite"><strong><?php echo e($resultado['total']); ?></strong> criança(s) encontrada(s)</div>
        <?php if (can(perfil_atual(), 'encarregado.criar_editar')): ?>
            <a class="ligacao-acao" href="<?php echo e(url_publica() . 'encarregado_form.php'); ?>">Cadastrar encarregado</a>
        <?php endif; ?>
    </div>
    <hr class="separador">
    <div class="tabela-container">
        <table class="tabela">
            <thead><tr><th>Nome</th><th>Processo</th><th>Cartão</th><th>Nascimento</th><th>Encarregado</th><th>Telefone</th><th class="acoes">Ações</th></tr></thead>
            <tbody id="pesquisa-criancas">
            <?php if (!$resultado['registos']): ?>
                <tr><td class="vazio" colspan="7">Nenhuma criança encontrada com os critérios indicados.</td></tr>
            <?php else: ?>
                <?php foreach ($resultado['registos'] as $crianca): ?>
                    <?php require __DIR__ . '/../app/views/partials/pesquisa_crianca_linha.php'; ?>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <nav id="pesquisa-criancas-paginacao" class="paginacao" aria-label="Paginação" <?php echo $resultado['paginas'] > 1 ? '' : 'hidden'; ?>>
            <span class="paginacao-info">Página <?php echo e($resultado['pagina']); ?> de <?php echo e($resultado['paginas']); ?></span>
            <div class="modulo-acoes">
                <?php if ($resultado['pagina'] > 1): ?>
                    <a class="botao botao-secundario" href="?<?php echo e(http_build_query(['q' => $termo, 'pagina' => $resultado['pagina'] - 1])); ?>">Anterior</a>
                <?php endif; ?>
                <?php if ($resultado['pagina'] < $resultado['paginas']): ?>
                    <a class="botao botao-secundario" href="?<?php echo e(http_build_query(['q' => $termo, 'pagina' => $resultado['pagina'] + 1])); ?>">Seguinte</a>
                <?php endif; ?>
            </div>
    </nav>
</section>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
