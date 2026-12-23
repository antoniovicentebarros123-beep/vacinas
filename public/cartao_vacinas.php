<?php
/**
 * 2.ª via do cartão apenas com vacinações válidas.
 */

require_once __DIR__ . '/../app/core/criancas.php';
require_once __DIR__ . '/../app/core/vacinacao.php';
require_once __DIR__ . '/../app/core/faltosos.php';
ini_set('display_errors', config('display_errors', false) ? '1' : '0');
iniciar_sessao_segura();
exigirPermissao('cartao.segunda_via');

$pedidoImprimir = $_SERVER['REQUEST_METHOD'] === 'POST';
$formatoImpressao = 'A5';
if ($pedidoImprimir) {
    exigirPermissao('cartao.imprimir');
    exigir_post_csrf();
    $formatoImpressao = is_string($_POST['formato'] ?? null) ? $_POST['formato'] : '';
    if (!in_array($formatoImpressao, ['A5', 'A4'], true)) {
        http_response_code(400);
        exit('Formato de impressão inválido.');
    }
}

$pdo = conexao_app();
$id = isset($_GET['id']) && is_scalar($_GET['id']) ? (int) $_GET['id'] : 0;
$crianca = $id > 0 ? obter_crianca($pdo, $id) : false;
if (!$crianca || (int) $crianca['ativo'] !== 1 || $crianca['eliminado_em'] !== null) {
    http_response_code(404);
    exit('Criança não encontrada.');
}

$historicoValido = [];
$dosesAnuladas = [];
foreach (listar_historico_crianca($pdo, $id) as $registo) {
    if ($registo['anulacao_id'] === null) {
        $historicoValido[] = $registo;
    } else {
        $dosesAnuladas[] = (int) $registo['vacina_id'] . ':' . (int) $registo['numero_dose'];
    }
}
$oportunidades = listar_oportunidades_calendario($pdo);
$vacinacoesValidas = listar_vacinacoes_validas_faltosos($pdo, $id);
$estadoCalendario = calcular_estado_calendario(
    $crianca,
    $oportunidades,
    $vacinacoesValidas,
    date('Y-m-d'),
    faltosos_dias_aviso($pdo)
);
$dosesPorFazer = array_values(array_filter($estadoCalendario, function (array $dose) {
    return !$dose['feita'];
}));
$dosesPorFazer = array_values(array_filter($dosesPorFazer, function (array $dose) use ($dosesAnuladas) {
    return !in_array((int) $dose['vacina_id'] . ':' . (int) $dose['numero_dose'], $dosesAnuladas, true);
}));
$dataEmissao = date('d/m/Y H:i');
$emissor = (string) ($_SESSION['utilizador_nome'] ?? '—');
$localidadePosto = obter_configuracao_bd($pdo, 'localidade_posto', '');
$contactosPosto = obter_configuracao_bd($pdo, 'contacto_posto', '');
$logoPosto = __DIR__ . '/assets/img/logo.png';
$imprimirAutomaticamente = false;
if ($pedidoImprimir) {
    registrar_auditoria(
        $pdo,
        'cartoes_vacinacao',
        $id,
        'imprimir_segunda_via',
        'formato',
        null,
        $formatoImpressao
    );
    $imprimirAutomaticamente = true;
}
$podeImprimir = can(perfil_atual(), 'cartao.imprimir');
$scriptPagina = 'cartao.js';
$tituloPagina = '2.ª via do cartão';
$menuAtual = 'criancas.php';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div>
        <h1>2.ª via do cartão</h1>
        <p>Documento de consulta com o histórico de vacinações válidas da criança.</p>
    </div>
    <div class="modulo-acoes">
        <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'crianca_detalhe.php?id=' . $crianca['id']); ?>">Voltar à ficha</a>
        <?php if ($podeImprimir): ?>
            <form method="POST" action="<?php echo e(url_publica() . 'cartao_vacinas.php?id=' . (int) $id); ?>" class="formato-impressao">
                <?php echo csrf_field(); ?>
                <label for="formato-impressao">Formato</label>
                <select id="formato-impressao" name="formato">
                    <option value="A5"<?php echo $formatoImpressao === 'A5' ? ' selected' : ''; ?>>A5</option>
                    <option value="A4"<?php echo $formatoImpressao === 'A4' ? ' selected' : ''; ?>>A4</option>
                </select>
                <button class="botao" type="submit" data-acao="imprimir-cartao">Imprimir</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if (!$podeImprimir): ?>
    <div class="mensagem mensagem-aviso" role="alert">Consulta apenas. A impressão da 2.ª via é feita pela enfermagem ou administração.</div>
<?php endif; ?>

<article class="cartao cartao-documento" aria-labelledby="titulo-cartao" data-formato-impressao="<?php echo e($formatoImpressao); ?>" data-imprimir-automatico="<?php echo $imprimirAutomaticamente ? 'true' : 'false'; ?>">
    <header class="cartao-documento-cabecalho">
        <div>
            <p class="cartao-documento-posto"><?php echo e(nome_posto()); ?></p>
            <?php if ($localidadePosto !== ''): ?><p><?php echo e($localidadePosto); ?></p><?php endif; ?>
            <?php if ($contactosPosto !== ''): ?><p>Contactos: <?php echo e($contactosPosto); ?></p><?php endif; ?>
            <h2 id="titulo-cartao">Cartão de Vacinação Infantil</h2>
            <p class="cartao-segunda-via">2.ª VIA</p>
            <p>Emitido em <?php echo e($dataEmissao); ?> por <?php echo e($emissor); ?></p>
        </div>
        <?php if (is_file($logoPosto)): ?>
            <div class="cartao-documento-selo"><img src="<?php echo e(url_base()); ?>assets/img/logo.png" alt="Centro Médico Hospitalar Maria de Fátima" width="70" height="70"></div>
        <?php endif; ?>
    </header>

    <section class="cartao-documento-dados" aria-label="Dados da criança e do encarregado">
        <div>
            <h3>Criança</h3>
            <dl class="dados-lista">
                <dt>Nome</dt><dd><?php echo e($crianca['nome']); ?></dd>
                <dt>Processo</dt><dd><?php echo e($crianca['numero_processo']); ?></dd>
                <dt>Cartão</dt><dd><?php echo e($crianca['numero_cartao'] ?: '—'); ?></dd>
                <dt>Nascimento</dt><dd><?php echo e(data_pt_simples($crianca['data_nascimento'])); ?><?php if ($crianca['data_nascimento_aproximada']): ?> (aproximada)<?php endif; ?></dd>
                <dt>Sexo</dt><dd><?php echo $crianca['sexo'] === 'F' ? 'Feminino' : 'Masculino'; ?></dd>
            </dl>
        </div>
        <div>
            <h3>Encarregado</h3>
            <dl class="dados-lista">
                <dt>Nome</dt><dd><?php echo e($crianca['encarregado_nome']); ?></dd>
                <dt>Parentesco</dt><dd><?php echo e($crianca['parentesco']); ?></dd>
                <dt>Telefone</dt><dd><?php echo e($crianca['telefone']); ?></dd>
                <dt>Telefone alternativo</dt><dd><?php echo e($crianca['telefone_alt'] ?: '—'); ?></dd>
                <dt>Bairro</dt><dd><?php echo e($crianca['bairro_nome'] ?: '—'); ?></dd>
            </dl>
        </div>
    </section>

    <section class="cartao-documento-historico" aria-label="Vacinações e doses por fazer">
        <h3>Vacinações registadas e doses por fazer</h3>
        <?php if (!$historicoValido && !$dosesPorFazer): ?>
            <p class="vazio">Não há vacinações nem doses por fazer no calendário actual.</p>
        <?php else: ?>
            <div class="tabela-container"><table class="tabela">
                <caption class="sr-only">Vacinações válidas e doses por fazer</caption>
                <thead><tr><th scope="col">Data prevista / administração</th><th scope="col">Vacina</th><th scope="col">Dose</th><th scope="col">Estado</th><th scope="col">Origem</th><th scope="col">Lote</th><th scope="col">Profissional</th></tr></thead>
                <tbody>
                    <?php foreach ($historicoValido as $registo): ?>
                        <tr>
                            <td><?php echo e(!empty($registo['data_desconhecida']) ? 'Data desconhecida' : data_pt_simples($registo['data_administracao'])); ?></td>
                            <td><?php echo e($registo['vacina_nome']); ?></td>
                            <td><?php echo e($registo['numero_dose']); ?></td>
                            <td>Registada</td>
                            <td><?php echo $registo['origem'] === 'externa' ? 'Externa' : 'Posto'; ?><?php if (!empty($registo['transcrita']) && $registo['validada_em'] === null): ?> · Por validar<?php endif; ?></td>
                            <td><?php echo e($registo['origem'] === 'externa' ? 'Não aplicável' : ($registo['numero_lote'] ?: '—')); ?></td>
                            <td><?php echo e($registo['origem'] === 'externa' ? ($registo['administrado_por_nome'] ?: 'Não identificado') : ($registo['administrado_por'] ?: 'Não identificado')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($dosesPorFazer as $dose): ?>
                        <tr>
                            <td><?php echo e(data_pt_simples($dose['data_prevista'])); ?></td>
                            <td><?php echo e($dose['vacina_nome']); ?></td>
                            <td><?php echo e($dose['numero_dose']); ?></td>
                            <td>Por fazer<?php echo $dose['validar_clinica'] ? ' · validar clinicamente' : ''; ?></td>
                            <td>—</td>
                            <td>—</td>
                            <td>—</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <footer class="cartao-documento-rodape">
        <p>Este documento inclui apenas vacinações válidas. Vacinações anuladas não constam do histórico. Datas previstas são indicativas.</p>
        <p>2.ª via emitida em <?php echo e($dataEmissao); ?> por <?php echo e($emissor); ?>.</p>
    </footer>
</article>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
