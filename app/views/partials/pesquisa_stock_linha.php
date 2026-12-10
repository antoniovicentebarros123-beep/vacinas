<tr>
    <td><?php echo e($lote['vacina_nome']); ?></td>
    <td><?php echo e($lote['numero_lote']); ?></td>
    <td><?php echo e($lote['fabricante']); ?></td>
    <td><?php echo e(data_pt_simples($lote['validade'])); ?></td>
    <td class="numero"><?php echo e(max(0, (int) $lote['saldo_atual'])); ?> doses</td>
    <td><span class="etiqueta <?php echo e($estado['classe']); ?>"><?php echo e($estado['rotulo']); ?></span></td>
    <td class="acoes"><a class="ligacao-acao" href="<?php echo e(url_publica() . 'stock_lote_detalhe.php?id=' . $lote['id']); ?>" aria-label="Abrir lote <?php echo e($lote['numero_lote']); ?>">Abrir</a></td>
</tr>
