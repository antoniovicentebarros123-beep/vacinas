<tr>
    <td><?php echo e($encarregado['nome']); ?></td>
    <td><?php echo e($encarregado['parentesco']); ?></td>
    <td><?php echo e($encarregado['telefone']); ?></td>
    <td><?php echo e($encarregado['telefone_alt'] ?: '—'); ?></td>
    <td><?php echo e($encarregado['bairro_nome'] ?: '—'); ?></td>
    <td class="acoes">
        <?php if (can(perfil_atual(), 'encarregado.criar_editar')): ?>
            <a class="botao botao-secundario botao-icone" href="<?php echo e(url_publica() . 'encarregado_form.php?id=' . (int) $encarregado['id']); ?>" aria-label="Editar <?php echo e($encarregado['nome']); ?>"><?php echo icone('settings'); ?></a>
        <?php else: ?>
            <span class="etiqueta etiqueta-neutra">só leitura</span>
        <?php endif; ?>
    </td>
</tr>
