<?php
$baseIcones = isset($baseAssets) ? $baseAssets : url_publica();
?>
<link rel="icon" href="<?php echo e($baseIcones . 'favicon.ico?v=1'); ?>" sizes="16x16 32x32 48x48">
<link rel="icon" type="image/png" sizes="32x32" href="<?php echo e($baseIcones . 'favicon-32.png?v=1'); ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?php echo e($baseIcones . 'icon-192.png?v=1'); ?>">
<link rel="icon" type="image/png" sizes="512x512" href="<?php echo e($baseIcones . 'icon-512.png?v=1'); ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?php echo e($baseIcones . 'apple-touch-icon.png?v=1'); ?>">
