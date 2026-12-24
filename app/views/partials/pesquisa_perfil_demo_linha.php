<tr>
    <td><?php echo e($perfilDemo['nome']); ?></td>
    <td><?php echo e($perfilDemo['tipo']); ?></td>
    <td><?php echo e($perfilDemo['origem']); ?></td>
    <td><?php echo (int) $perfilDemo['ativo'] === 1 && $perfilDemo['eliminado_em'] === null ? 'Activo' : 'Eliminado'; ?></td>
    <td><?php if ($perfilDemo['tipo'] === 'crianca' && empty($perfilDemo['encarregado_nome'])): ?>Sem encarregado<?php else: ?><?php echo e($perfilDemo['encarregado_nome'] ?? '—'); ?><?php endif; ?></td>
    <td><?php echo e($perfilDemo['atualizado_em']); ?></td>
    <td class="acoes">
        <a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_publica() . 'gestao/autopreenchimento.php?editar=' . (int) $perfilDemo['id']); ?>">Editar</a>
        <a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_publica() . 'gestao/autopreenchimento.php?duplicar=' . (int) $perfilDemo['id']); ?>">Duplicar</a>
        <?php if ($perfilDemo['eliminado_em'] === null): ?>
        <form method="post" action="<?php echo e(url_publica() . 'gestao/autopreenchimento.php'); ?>" class="formulario-inline" data-confirm="O perfil será eliminado logicamente e ficará preservado." data-confirm-titulo="Eliminar perfil" data-confirm-botao="Eliminar" data-confirm-perigo>
            <?php echo csrf_field(); ?><input type="hidden" name="accao" value="eliminar"><input type="hidden" name="id" value="<?php echo (int) $perfilDemo['id']; ?>">
            <button type="submit" class="botao botao-perigo botao-pequeno">Eliminar</button>
        </form>
        <?php else: ?>
        <form method="post" action="<?php echo e(url_publica() . 'gestao/autopreenchimento.php'); ?>" class="formulario-inline" data-confirm="Confirma a restauração do perfil?" data-confirm-titulo="Restaurar perfil" data-confirm-botao="Restaurar">
            <?php echo csrf_field(); ?><input type="hidden" name="accao" value="restaurar"><input type="hidden" name="id" value="<?php echo (int) $perfilDemo['id']; ?>">
            <button type="submit" class="botao botao-secundario botao-pequeno">Restaurar</button>
        </form>
        <?php endif; ?>
    </td>
</tr>
