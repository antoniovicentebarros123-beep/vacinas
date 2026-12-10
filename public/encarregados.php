<?php
require_once __DIR__ . '/../app/core/criancas.php';
ini_set('display_errors', config('display_errors', false) ? '1' : '0');
iniciar_sessao_segura();
requer_login();
exigirPermissao('encarregado.listar');

$pdo = conexao_app();
$termo = (string) ($_GET['q'] ?? '');
$encarregados = listar_encarregados($pdo, $termo);
$tituloPagina = 'Encarregados';
$menuAtual = 'criancas.php';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div>
        <h1>Encarregados de educação</h1>
        <p>Contactos e moradas associados às crianças. Os telefones são guardados apenas com dígitos.</p>
    </div>
    <div class="modulo-acoes">
        <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'criancas.php'); ?>">Crianças</a>
        <?php if (can(perfil_atual(), 'encarregado.criar_editar')): ?>
            <a class="botao" href="<?php echo e(url_publica() . 'encarregado_form.php'); ?>">Cadastrar encarregado</a>
        <?php endif; ?>
    </div>
</section>

<section class="cartao">
    <form method="GET" class="barra-pesquisa" data-pesquisa="encarregados" data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>" data-pesquisa-alvo="#pesquisa-encarregados" data-pesquisa-contador="#pesquisa-encarregados-contador" data-pesquisa-estado="#pesquisa-encarregados-estado">
        <div class="campo">
            <label for="q">Pesquisar por nome ou telefone</label>
            <input type="search" id="q" name="q" value="<?php echo e($termo); ?>" maxlength="100">
        </div>
        <button class="botao" type="submit">Pesquisar</button>
        <?php if ($termo !== ''): ?><a class="botao botao-secundario" href="<?php echo e(url_publica() . 'encarregados.php'); ?>">Limpar</a><?php endif; ?>
    </form>
    <p id="pesquisa-encarregados-estado" role="status" aria-live="polite"></p>
</section>

<section class="cartao">
    <p id="pesquisa-encarregados-contador" aria-live="polite"><?php echo count($encarregados); ?> encarregado(s) apresentado(s).</p>
    <div class="tabela-container">
        <table class="tabela">
            <thead><tr><th>Nome</th><th>Parentesco</th><th>Telefone</th><th>Alternativo</th><th>Bairro</th><th class="acoes">Ações</th></tr></thead>
            <tbody id="pesquisa-encarregados">
                <?php if (!$encarregados): ?>
                    <tr><td class="vazio" colspan="6">Nenhum encarregado encontrado.</td></tr>
                <?php else: ?>
                <?php foreach ($encarregados as $encarregado): ?>
                    <?php require __DIR__ . '/../app/views/partials/pesquisa_encarregado_linha.php'; ?>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
