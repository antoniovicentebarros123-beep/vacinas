<tr>
    <td><?php echo e(data_hora_pt_simples($linha['criado_em'])); ?></td>
    <td><?php echo e($linha['entidade']); ?></td>
    <td><?php echo e($linha['entidade_id']); ?></td>
    <td><?php echo e($linha['acao']); ?></td>
    <td><?php echo e($linha['campo'] ?: '—'); ?></td>
    <td><?php echo e($linha['valor_anterior'] ?: '—'); ?></td>
    <td><?php echo e($linha['valor_novo'] ?: '—'); ?></td>
    <td><?php echo e($linha['utilizador_nome'] ?: 'Sistema'); ?></td>
</tr>
