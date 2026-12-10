<tr>
    <td><a href="<?php echo e(url_publica() . 'crianca_detalhe.php?id=' . (int) $crianca['id']); ?>"><?php echo e($crianca['nome']); ?></a></td>
    <td><?php echo e($crianca['numero_processo']); ?></td>
    <td><?php echo e($crianca['numero_cartao'] ?: '—'); ?></td>
    <td><?php echo e(data_pt_simples($crianca['data_nascimento'])); ?><?php if (!empty($crianca['data_nascimento_aproximada'])): ?> <span class="etiqueta etiqueta-aviso">aproximada</span><?php endif; ?></td>
    <td><?php echo e($crianca['encarregado_nome']); ?></td>
    <td><?php echo e($crianca['telefone']); ?></td>
    <td class="acoes">
        <a class="botao botao-secundario botao-icone" href="<?php echo e(url_publica() . 'crianca_detalhe.php?id=' . (int) $crianca['id']); ?>" aria-label="Abrir ficha de <?php echo e($crianca['nome']); ?>"><?php echo icone('eye'); ?></a>
        <?php if (can(perfil_atual(), 'crianca.editar')): ?>
            <a class="botao botao-secundario botao-icone" href="<?php echo e(url_publica() . 'crianca_form.php?id=' . (int) $crianca['id']); ?>" aria-label="Editar <?php echo e($crianca['nome']); ?>"><?php echo icone('settings'); ?></a>
        <?php endif; ?>
    </td>
</tr>
