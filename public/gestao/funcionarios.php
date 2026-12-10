<?php
/**
 * Lista de funcionários e operações de conta.
 */

require __DIR__ . '/inicio.php';
$pdo = requer_gestao();
$termo = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$pagina = isset($_GET['pagina']) && is_scalar($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
$lista = listar_funcionarios($pdo, $termo, $pagina);
$temporaria = $_SESSION['senha_temporaria_gestao'] ?? null;
unset($_SESSION['senha_temporaria_gestao']);

$tituloGestao = 'Funcionários';
$menuGestao = 'funcionarios.php';
require __DIR__ . '/../../app/views/partials/gestao_inicio.php';
?>
<section class="modulo-cabecalho">
    <div>
        <h1>Funcionários</h1>
        <p>Crie contas, atribua perfis e controle o acesso. As contas nunca são apagadas.</p>
    </div>
    <div class="modulo-acoes">
        <a class="botao botao-primario" href="<?php echo e(url_gestao() . 'funcionario_form.php'); ?>"><?php echo icone('user'); ?>Novo funcionário</a>
    </div>
</section>

<?php if (is_array($temporaria) && !empty($temporaria['valor'])): ?>
<section class="temporaria" role="status">
    <p><strong>Palavra-passe temporária</strong></p>
    <p>Esta é a única vez que aparece. Entregue-a ao funcionário por um canal seguro.</p>
    <p><code><?php echo e($temporaria['valor']); ?></code></p>
</section>
<?php endif; ?>

<section class="cartao">
    <form class="barra-pesquisa" method="get" action="<?php echo e(url_gestao() . 'funcionarios.php'); ?>" data-pesquisa="utilizadores" data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>" data-pesquisa-alvo="#pesquisa-funcionarios" data-pesquisa-contador="#pesquisa-funcionarios-contador" data-pesquisa-estado="#pesquisa-funcionarios-estado" data-pesquisa-paginacao="#pesquisa-funcionarios-paginacao">
        <div class="campo">
            <label for="q">Pesquisar funcionário</label>
            <input type="search" id="q" name="q" value="<?php echo e($termo); ?>" placeholder="Nome, utilizador ou perfil">
        </div>
        <button type="submit" class="botao botao-secundario">Pesquisar</button>
        <?php if ($termo !== ''): ?><a class="botao botao-texto" href="<?php echo e(url_gestao() . 'funcionarios.php'); ?>">Limpar</a><?php endif; ?>
    </form>
    <p id="pesquisa-funcionarios-estado" role="status" aria-live="polite"></p>
</section>

<section class="cartao">
    <div class="tabela-container">
        <table class="tabela">
            <caption class="so-leitor">Funcionários registados</caption>
            <thead><tr><th scope="col">Nome</th><th scope="col">Utilizador</th><th scope="col">Perfil</th><th scope="col">Estado</th><th scope="col">Último acesso</th><th scope="col" class="acoes">Ações</th></tr></thead>
            <tbody id="pesquisa-funcionarios">
                <?php if (!$lista['itens']): ?>
                    <tr><td class="vazio" colspan="6">Nenhum funcionário encontrado.</td></tr>
                <?php else: ?>
                <?php foreach ($lista['itens'] as $funcionario): ?>
                    <?php require __DIR__ . '/../../app/views/partials/pesquisa_funcionario_linha.php'; ?>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="paginacao">
        <span id="pesquisa-funcionarios-contador" class="paginacao-info" aria-live="polite">Página <?php echo (int) $lista['pagina']; ?> de <?php echo (int) $lista['paginas']; ?> · <?php echo (int) $lista['total']; ?> conta(s)</span>
        <div id="pesquisa-funcionarios-paginacao" class="modulo-acoes" <?php echo $lista['paginas'] > 1 ? '' : 'hidden'; ?>>
            <?php if ($lista['pagina'] > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_gestao() . 'funcionarios.php?q=' . urlencode($termo) . '&pagina=' . ($lista['pagina'] - 1)); ?>">Anterior</a><?php endif; ?>
            <?php if ($lista['pagina'] < $lista['paginas']): ?><a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_gestao() . 'funcionarios.php?q=' . urlencode($termo) . '&pagina=' . ($lista['pagina'] + 1)); ?>">Seguinte</a><?php endif; ?>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../../app/views/partials/gestao_fim.php'; ?>
