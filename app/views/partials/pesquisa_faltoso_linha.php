<tr>
    <td>
        <a href="<?php echo e(url_publica() . 'faltoso_detalhe.php?id=' . (int) $faltoso['crianca']['id']); ?>"><?php echo e($faltoso['crianca']['nome']); ?></a>
    </td>
    <td><?php echo e($faltoso['crianca']['numero_processo']); ?></td>
    <td><?php echo e($faltoso['crianca']['encarregado_nome']); ?></td>
    <td><?php echo e($faltoso['crianca']['telefone']); ?></td>
    <td><?php echo e($faltoso['doses_atraso']); ?></td>
    <td class="numero"><?php echo $faltoso['dias_atraso'] === null ? '—' : e($faltoso['dias_atraso']); ?></td>
    <td>
        <?php if ($faltoso['ultimo_contacto_data'] === null): ?>
            Nunca contactado
        <?php else: ?>
            <?php echo e(data_pt_simples($faltoso['ultimo_contacto_data'])); ?>
            · <?php echo e($faltoso['ultimo_contacto_canal']); ?>
        <?php endif; ?>
    </td>
    <td class="acoes">
        <a class="ligacao-acao" href="<?php echo e(url_publica() . 'faltoso_detalhe.php?id=' . (int) $faltoso['crianca']['id']); ?>">Abrir</a>
        <?php if (!empty($whatsappAtivo) && can(perfil_atual(), 'whatsapp.preparar')): ?>
            <button type="button" class="botao botao-secundario botao-pequeno" disabled>Avisar por WhatsApp</button>
        <?php endif; ?>
    </td>
</tr>
