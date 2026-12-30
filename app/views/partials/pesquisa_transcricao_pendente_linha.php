<li>
    <a href="<?php echo e(url_publica() . 'transcricao_validar.php?crianca=' . (int) $transcricaoPendente['id']); ?>">
        <?php echo e($transcricaoPendente['nome']); ?> · Processo <?php echo e($transcricaoPendente['numero_processo']); ?>
    </a>
    — <?php echo e($transcricaoPendente['doses_pendentes']); ?> dose(s) pendente(s)
</li>
