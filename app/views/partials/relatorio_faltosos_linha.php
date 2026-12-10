<tr>
    <td><a class="ligacao-acao" href="<?php echo e(url_publica() . 'faltoso_detalhe.php?id=' . $linha['crianca_id']); ?>"><?php echo e($linha['crianca_nome']); ?></a></td>
    <td><?php echo e($linha['numero_processo']); ?></td>
    <td><?php echo e($linha['encarregado_nome']); ?></td>
    <td><?php echo e($linha['telefone']); ?></td>
    <td class="numero"><?php echo e($linha['dias_em_atraso']); ?></td>
    <td class="numero"><?php echo e($linha['total_contactos']); ?></td>
    <td><?php echo e(data_pt_simples($linha['ultimo_contacto'])); ?></td>
    <td><?php echo e($linha['canais']); ?></td>
    <td><?php echo e($linha['ultimo_resultado']); ?></td>
    <td><?php echo e($linha['ultimo_registado_por']); ?></td>
</tr>
