<?php
/**
 * Preparação manual de contactos pelo WhatsApp.
 */

require_once __DIR__ . '/pesquisa.php';

function whatsapp_normalizar_numero($telefone, $indicativo = '244') {
    if (!is_string($telefone) || trim($telefone) === '') {
        return null;
    }

    $numero = preg_replace('/\D+/', '', $telefone);
    $indicativo = preg_replace('/\D+/', '', (string) $indicativo);
    $indicativo = ltrim($indicativo, '0');
    if ($numero === '' || $indicativo === '') {
        return null;
    }
    if (substr($numero, 0, 2) === '00') {
        $numero = substr($numero, 2);
    }
    $numero = ltrim($numero, '0');
    if ($numero === '') {
        return null;
    }

    $internacional = substr($numero, 0, strlen($indicativo)) === $indicativo
        ? $numero
        : $indicativo . $numero;
    $nacional = substr($internacional, strlen($indicativo));
    if (strlen($internacional) < 8 || strlen($internacional) > 15 || strlen($nacional) < 7) {
        return null;
    }

    return $internacional;
}

function whatsapp_gerar_mensagem($modelo, $centro, $nomeCrianca) {
    $partesNome = preg_split('/\s+/u', trim((string) $nomeCrianca), -1, PREG_SPLIT_NO_EMPTY);
    if (!$partesNome) {
        throw new InvalidArgumentException('Não foi possível preparar a mensagem.');
    }

    $modelo = trim((string) $modelo);
    if ($modelo === '' || strlen($modelo) > 1000) {
        throw new InvalidArgumentException('O modelo da mensagem WhatsApp não está configurado correctamente.');
    }

    return strtr($modelo, [
        '{centro}' => trim((string) $centro),
        '{primeiro_nome}' => $partesNome[0],
    ]);
}

function whatsapp_preparar_contacto(PDO $pdo, $criancaId, $utilizadorId) {
    if (obter_configuracao_bd($pdo, 'whatsapp_faltosos_ativo', '1') !== '1') {
        throw new DomainException('A preparação de contactos WhatsApp está desactivada.');
    }

    $indicativo = obter_configuracao_bd($pdo, 'whatsapp_indicativo', '244');
    $modelo = obter_configuracao_bd(
        $pdo,
        'whatsapp_mensagem_modelo',
        'Olá! Aqui é o Centro de Saúde {centro}. Gostaríamos de convidar a criança {primeiro_nome} a passar pelo centro. Qualquer dúvida, estamos ao dispor. Obrigado!'
    );
    $stmt = $pdo->prepare(
        'SELECT c.id, c.nome, c.numero_processo, e.telefone
         FROM criancas c
         INNER JOIN encarregados e ON e.id = c.encarregado_id
         WHERE c.id = ? AND c.ativo = TRUE AND c.eliminado_em IS NULL
           AND e.ativo = TRUE AND e.eliminado_em IS NULL
         LIMIT 1'
    );
    $stmt->execute([(int) $criancaId]);
    $crianca = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$crianca) {
        throw new InvalidArgumentException('Criança não encontrada ou inactiva.');
    }
    $faltosos = listar_faltosos_recepcao($pdo, [
        'q' => $crianca['numero_processo'],
        'estado' => 'todos',
    ], 50);
    $estaNaLista = false;
    foreach ($faltosos['registos'] as $faltoso) {
        if ((int) $faltoso['crianca']['id'] === (int) $crianca['id']) {
            $estaNaLista = true;
            break;
        }
    }
    if (!$estaNaLista) {
        throw new InvalidArgumentException('A criança já não tem doses pendentes para justificar este contacto.');
    }

    $numero = whatsapp_normalizar_numero($crianca['telefone'], $indicativo);
    if ($numero === null) {
        throw new InvalidArgumentException('Não existe um número de telefone válido para esta criança.');
    }

    $mensagem = whatsapp_gerar_mensagem($modelo, nome_posto(), $crianca['nome']);
    registar_contacto_faltoso($pdo, $crianca['id'], [
        'data_contacto' => date('Y-m-d'),
        'canal' => 'whatsapp',
        'resultado' => 'Mensagem preparada',
        'notas' => '',
    ], $utilizadorId);

    return [
        'url' => 'https://wa.me/' . $numero . '?text=' . rawurlencode($mensagem),
        'data_contacto' => date('d/m/Y'),
    ];
}
