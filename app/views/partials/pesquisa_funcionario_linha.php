<tr>
    <td><?php echo e($funcionario['nome']); ?></td>
    <td><?php echo e($funcionario['utilizador']); ?></td>
    <td><?php echo e(rotulo_perfil($funcionario['perfil'])); ?></td>
    <td><span class="etiqueta <?php echo (int) $funcionario['ativo'] === 1 ? 'etiqueta-sucesso' : 'etiqueta-neutra'; ?>"><?php echo (int) $funcionario['ativo'] === 1 ? 'Ativo' : 'Inativo'; ?></span></td>
    <td><?php echo e(data_hora_pt_simples($funcionario['ultimo_login'])); ?></td>
    <td class="acoes">
        <a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_publica() . 'gestao/funcionario_form.php?id=' . (int) $funcionario['id']); ?>">Editar</a>
        <form method="post" action="<?php echo e(url_publica() . 'gestao/funcionario_estado.php'); ?>" data-confirm="<?php echo e((int) $funcionario['ativo'] === 1 ? 'A conta deixará de poder iniciar sessão.' : 'A conta voltará a poder iniciar sessão.'); ?>" data-confirm-titulo="<?php echo e((int) $funcionario['ativo'] === 1 ? 'Desactivar funcionário' : 'Reactivar funcionário'); ?>" data-confirm-botao="<?php echo e((int) $funcionario['ativo'] === 1 ? 'Desactivar' : 'Reactivar'); ?>"<?php echo (int) $funcionario['ativo'] === 1 ? ' data-confirm-perigo' : ''; ?> class="formulario-inline">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $funcionario['id']; ?>">
            <input type="hidden" name="ativo" value="<?php echo (int) $funcionario['ativo'] === 1 ? 0 : 1; ?>">
            <button type="submit" class="botao <?php echo (int) $funcionario['ativo'] === 1 ? 'botao-perigo' : 'botao-secundario'; ?> botao-pequeno"><?php echo (int) $funcionario['ativo'] === 1 ? 'Desativar' : 'Reativar'; ?></button>
        </form>
        <?php if ((int) $funcionario['ativo'] === 1): ?>
            <form method="post" action="<?php echo e(url_publica() . 'gestao/funcionario_password.php'); ?>" data-confirm="A palavra-passe actual deixará de funcionar." data-confirm-titulo="Repor palavra-passe" data-confirm-botao="Repor palavra-passe" data-confirm-perigo class="formulario-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int) $funcionario['id']; ?>">
                <button type="submit" class="botao botao-secundario botao-pequeno">Repor palavra-passe</button>
            </form>
        <?php endif; ?>
    </td>
</tr>
