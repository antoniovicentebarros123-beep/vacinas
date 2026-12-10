<tr>
    <td><?php echo e(data_pt_simples($linha['data_administracao'])); ?></td>
    <td><?php if ($podeAbrirCrianca): ?><a class="ligacao-acao" href="<?php echo e(url_publica() . 'crianca_detalhe.php?id=' . $linha['crianca_id']); ?>"><?php echo e($linha['crianca_nome']); ?></a><?php else: ?><?php echo e($linha['crianca_nome']); ?><?php endif; ?></td>
    <td><?php echo e($linha['numero_processo']); ?></td>
    <td><?php echo e($linha['vacina_nome']); ?></td>
    <td><?php echo e($linha['numero_dose']); ?></td>
    <td><?php echo e($linha['profissional']); ?></td>
    <td><?php echo $linha['origem'] === 'externa' ? 'Externa' : 'Posto'; ?></td>
    <td><span class="etiqueta <?php echo (int) $linha['valida'] === 1 ? 'etiqueta-sucesso' : 'etiqueta-erro'; ?>"><?php echo (int) $linha['valida'] === 1 ? 'Válida' : 'Anulada'; ?></span></td>
</tr>
