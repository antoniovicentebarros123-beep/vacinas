<?php
/**
 * Painel de atendimento: pesquisa, fila e estados do dia.
 */

require __DIR__ . '/../app/core/modulos.php';
require_once __DIR__ . '/../app/core/atendimentos.php';
require_once __DIR__ . '/../app/core/pesquisa.php';
ini_set('display_errors', config('display_errors', config('debug', false)) ? '1' : '0');
iniciar_sessao_segura();
exigirPermissao('atendimento.listar');
$pdo = conexao_app();
$termo = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$pagina = isset($_GET['pagina']) && is_scalar($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
$pesquisa = $termo !== '' ? pesquisar_criancas($pdo, $termo, $pagina, 10) : null;
$termoDia = is_string($_GET['q_dia'] ?? null) ? trim($_GET['q_dia']) : '';
$resultadoDia = $termoDia !== ''
    ? pesquisa_resultado_atendimentos_dia($pdo, $termoDia, 50)
    : null;
$atendimentosDia = $resultadoDia !== null ? $resultadoDia['itens'] : listar_atendimentos_dia($pdo);
$totalAtendimentosDia = $resultadoDia !== null ? $resultadoDia['total'] : count($atendimentosDia);
$fila = can(perfil_atual(), 'fila.ver') ? listar_fila_atendimento($pdo) : [];
$tituloPagina = 'Atendimento';
$menuAtual = 'atendimento.php';
$scriptPagina = can(perfil_atual(), 'fila.ver') ? 'fila.js' : '';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>
<section class="modulo-cabecalho">
    <div><h1>Atendimento</h1><p>Abra atendimentos na recepção e acompanhe a fila da enfermagem.</p></div>
    <div class="modulo-acoes"><a class="botao botao-secundario" href="<?php echo e(url_publica() . 'disponibilidade.php'); ?>"><?php echo icone('package'); ?>Ver disponibilidade</a></div>
</section>

<?php if (can(perfil_atual(), 'atendimento.criar')): ?>
<section class="cartao">
    <h2>Pesquisar criança</h2>
    <form class="barra-pesquisa" method="get" action="<?php echo e(url_publica() . 'atendimento.php'); ?>" data-pesquisa="atendimento_criancas" data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>" data-pesquisa-alvo="#atendimento-pesquisa-corpo" data-pesquisa-contador="#atendimento-pesquisa-estado" data-pesquisa-estado="#atendimento-pesquisa-estado" data-pesquisa-envoltorio="#atendimento-pesquisa-envoltorio" data-pesquisa-paginacao="#atendimento-pesquisa-paginacao" data-pesquisa-limpa-pagina="true">
        <div class="campo"><label for="q">Nome, processo, cartão ou telefone</label><input type="search" id="q" name="q" value="<?php echo e($termo); ?>" placeholder="Pesquisar criança"></div>
        <button type="submit" class="botao botao-primario">Pesquisar</button>
    </form>
    <p id="atendimento-pesquisa-estado" class="ajuda" role="status" aria-live="polite"></p>
        <div id="atendimento-pesquisa-envoltorio" class="tabela-container"<?php echo $pesquisa === null ? ' hidden' : ''; ?>>
            <table class="tabela">
                <caption class="so-leitor">Resultados da pesquisa</caption>
                <thead><tr><th scope="col">Criança</th><th scope="col">Processo</th><th scope="col">Encarregado</th><th scope="col" class="acoes">Ação</th></tr></thead>
                <tbody id="atendimento-pesquisa-corpo">
                <?php if ($pesquisa !== null && !$pesquisa['registos']): ?><tr><td colspan="4" class="vazio">Nenhuma criança encontrada.</td></tr><?php endif; ?>
                <?php if ($pesquisa !== null): ?>
                    <?php foreach ($pesquisa['registos'] as $crianca): ?>
                        <?php require __DIR__ . '/../app/views/partials/pesquisa_atendimento_crianca_linha.php'; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div id="atendimento-pesquisa-paginacao" class="paginacao"<?php echo $pesquisa === null ? ' hidden' : ''; ?>><?php if ($pesquisa !== null): ?><span class="paginacao-info">Página <?php echo (int) $pesquisa['pagina']; ?> de <?php echo (int) $pesquisa['paginas']; ?></span><div class="modulo-acoes">
            <?php if ($pesquisa['pagina'] > 1): ?><a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_publica() . 'atendimento.php?q=' . urlencode($termo) . '&pagina=' . ($pesquisa['pagina'] - 1)); ?>">Anterior</a><?php endif; ?>
            <?php if ($pesquisa['pagina'] < $pesquisa['paginas']): ?><a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_publica() . 'atendimento.php?q=' . urlencode($termo) . '&pagina=' . ($pesquisa['pagina'] + 1)); ?>">Seguinte</a><?php endif; ?>
        </div><?php endif; ?></div>
</section>
<?php endif; ?>

<?php if (can(perfil_atual(), 'fila.ver')): ?>
<section class="cartao">
    <div class="modulo-cabecalho"><div><h2>Fila de atendimento</h2><p>Atualização automática a cada 12 segundos.</p></div><span class="etiqueta etiqueta-aviso"><?php echo count($fila); ?> aguardando</span></div>
    <p id="filaEstado" class="fila-estado" role="status" aria-live="polite">A acompanhar a fila.</p>
    <div id="filaDados" class="fila-lista" data-url="<?php echo e(url_publica() . 'fila.php'); ?>" data-detalhe="<?php echo e(url_publica() . 'atendimento_detalhe.php?id='); ?>">
        <?php if (!$fila): ?><p class="vazio">Não há atendimentos aguardando.</p><?php endif; ?>
        <?php foreach ($fila as $item): ?>
            <article class="fila-item"><div><strong><?php echo e($item['crianca_nome']); ?></strong><br><small><?php echo e(idade_por_extenso_curta($item['data_nascimento'])); ?></small></div><div><?php echo e($item['vacinas'] ? implode(', ', $item['vacinas']) : '—'); ?></div><time datetime="<?php echo e($item['criado_em']); ?>"><?php echo e(date('H:i', strtotime($item['criado_em']))); ?></time><a class="botao botao-primario botao-pequeno" href="<?php echo e(url_publica() . 'atendimento_detalhe.php?id=' . (int) $item['id']); ?>">Abrir ficha</a></article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="cartao">
    <h2>Atendimentos de hoje</h2>
    <form class="barra-pesquisa" method="get" action="<?php echo e(url_publica() . 'atendimento.php'); ?>" data-pesquisa="atendimentos_dia" data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>" data-pesquisa-campo="q_dia" data-pesquisa-alvo="#atendimentos-dia-corpo" data-pesquisa-contador="#atendimentos-dia-estado" data-pesquisa-estado="#atendimentos-dia-estado">
        <div class="campo"><label for="q_dia">Pesquisar por nome ou processo</label><input type="search" id="q_dia" name="q_dia" value="<?php echo e($termoDia); ?>" maxlength="100"></div>
        <button type="submit" class="botao botao-secundario">Pesquisar</button>
    </form>
    <p id="atendimentos-dia-estado" class="ajuda" role="status" aria-live="polite"><?php if ($resultadoDia !== null): ?><?php if ($totalAtendimentosDia > count($atendimentosDia)): ?>A mostrar <?php echo e(count($atendimentosDia)); ?> de <?php echo e($totalAtendimentosDia); ?>, refine a pesquisa.<?php elseif (!$atendimentosDia): ?>Ainda não há atendimentos hoje.<?php else: ?><?php echo e($totalAtendimentosDia); ?> <?php echo $totalAtendimentosDia === 1 ? 'resultado encontrado.' : 'resultados encontrados.'; ?><?php endif; ?><?php endif; ?></p>
    <div class="tabela-container">
        <table class="tabela"><caption class="so-leitor">Atendimentos do dia</caption><thead><tr><th scope="col">Chegada</th><th scope="col">Criança</th><th scope="col">Vacinas pretendidas</th><th scope="col">Estado</th><th scope="col" class="acoes">Ficha</th></tr></thead><tbody id="atendimentos-dia-corpo">
        <?php if (!$atendimentosDia): ?><tr><td colspan="5" class="vazio">Ainda não há atendimentos hoje.</td></tr><?php endif; ?>
        <?php foreach ($atendimentosDia as $atendimento): ?>
            <?php require __DIR__ . '/../app/views/partials/pesquisa_atendimento_dia_linha.php'; ?>
        <?php endforeach; ?>
        </tbody></table>
    </div>
</section>
<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
