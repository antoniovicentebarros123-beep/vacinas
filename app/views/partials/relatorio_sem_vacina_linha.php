<tr>
    <td><?php echo e(data_hora_pt_simples($linha['criado_em'])); ?></td>
    <td><?php echo e($linha['id']); ?></td>
    <td><?php if ($podeAbrirCrianca): ?><a class="ligacao-acao" href="<?php echo e(url_publica() . 'crianca_detalhe.php?id=' . $linha['crianca_id']); ?>"><?php echo e($linha['crianca_nome']); ?></a><?php else: ?><?php echo e($linha['crianca_nome']); ?><?php endif; ?></td>
    <td><?php echo e($linha['numero_processo']); ?></td>
    <td><?php echo e($linha['vacina_nome']); ?></td>
    <td><?php echo e($linha['motivo']); ?></td>
</tr>
