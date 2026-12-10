<tr>
    <td><?php echo e($linha['vacina_nome']); ?></td>
    <td><?php echo e($linha['numero_lote']); ?></td>
    <td><?php echo e($linha['fabricante']); ?></td>
    <td><?php echo e(data_pt_simples($linha['validade'])); ?></td>
    <td class="numero"><?php echo e($linha['saldo_atual']); ?> doses</td>
    <td><span class="etiqueta <?php echo e($linha['estado_classe']); ?>"><?php echo e($linha['estado_rotulo']); ?></span></td>
    <td class="acoes"><a class="ligacao-acao" href="<?php echo e(url_publica() . 'stock_lote_detalhe.php?id=' . $linha['id']); ?>">Abrir</a></td>
</tr>
