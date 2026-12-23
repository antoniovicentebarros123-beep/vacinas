<tr>
    <td><?php echo e(!empty($linha['data_desconhecida']) ? 'Data desconhecida' : data_pt_simples($linha['data_administracao'])); ?></td>
    <td><?php if ($podeAbrirCrianca): ?><a class="ligacao-acao" href="<?php echo e(url_publica() . 'crianca_detalhe.php?id=' . $linha['crianca_id']); ?>"><?php echo e($linha['crianca_nome']); ?></a><?php else: ?><?php echo e($linha['crianca_nome']); ?><?php endif; ?></td>
    <td><?php echo e($linha['numero_processo']); ?></td>
    <td><?php echo e($linha['vacina_nome']); ?></td>
    <td><?php echo e($linha['numero_dose']); ?></td>
    <td><?php echo e($linha['profissional']); ?></td>
    <td><?php echo $linha['origem'] === 'externa' ? 'Externa' : 'Posto'; ?><?php if (!empty($linha['transcrita']) && $linha['validada_em'] === null && (int) $linha['valida'] === 1): ?>, por validar<?php endif; ?></td>
    <td><span class="etiqueta <?php echo (int) $linha['valida'] !== 1 ? 'etiqueta-erro' : ((!empty($linha['transcrita']) && $linha['validada_em'] === null) ? 'etiqueta-aviso' : 'etiqueta-sucesso'); ?>"><?php echo (int) $linha['valida'] !== 1 ? 'Anulada' : ((!empty($linha['transcrita']) && $linha['validada_em'] === null) ? 'Por validar' : 'Válida'); ?></span></td>
</tr>
