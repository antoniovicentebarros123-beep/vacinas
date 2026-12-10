<tr>
    <td>
        <a href="<?php echo e(url_publica() . 'faltoso_detalhe.php?id=' . (int) $faltoso['crianca']['id']); ?>"><?php echo e($faltoso['crianca']['nome']); ?></a>
    </td>
    <td><?php echo e($faltoso['crianca']['numero_processo']); ?></td>
    <td><?php echo e($faltoso['crianca']['encarregado_nome']); ?></td>
    <td><?php echo e($faltoso['crianca']['telefone']); ?></td>
    <td><?php echo e($faltoso['doses_atraso']); ?></td>
    <td class="numero"><?php echo $faltoso['dias_atraso'] === null ? '—' : e($faltoso['dias_atraso']); ?></td>
    <td class="js-ultimo-contacto">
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
            <?php $numeroWhatsapp = whatsapp_normalizar_numero($faltoso['crianca']['telefone'], $whatsappIndicativo ?? '244'); ?>
            <form method="post" action="<?php echo e(url_publica() . 'api/whatsapp_faltoso.php'); ?>" target="_blank" rel="noopener noreferrer" class="whatsapp-preparar-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="crianca_id" value="<?php echo (int) $faltoso['crianca']['id']; ?>">
                <button type="submit" class="botao botao-secundario botao-pequeno"<?php echo $numeroWhatsapp === null ? ' disabled aria-label="Avisar por WhatsApp — indisponível: sem telefone válido."' : ''; ?>>Avisar por WhatsApp</button>
                <?php if ($numeroWhatsapp === null): ?>
                    <span class="ajuda">Indisponível: sem telefone válido associado.</span>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </td>
</tr>
