<?php
/**
 * Relatório geral, reservado à administração.
 */

require_once __DIR__ . '/../app/core/relatorio_geral.php';
ini_set('display_errors', config('display_errors', false) ? '1' : '0');
iniciar_sessao_segura();
exigirPermissao('relatorio.gerar');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método não permitido.');
}

$seccoesDisponiveis = relatorio_geral_seccoes();
$dataInicioPadrao = date('Y-m-01');
$dataFimPadrao = date('Y-m-d');
$dataInicio = is_string($_GET['data_inicio'] ?? null) ? $_GET['data_inicio'] : $dataInicioPadrao;
$dataFim = is_string($_GET['data_fim'] ?? null) ? $_GET['data_fim'] : $dataFimPadrao;
if (!data_iso_valida($dataInicio)) $dataInicio = $dataInicioPadrao;
if (!data_iso_valida($dataFim)) $dataFim = $dataFimPadrao;
$seccoesSeleccionadas = array_keys($seccoesDisponiveis);
$resultados = null;
$imprimirAutomaticamente = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post_csrf();
    $formato = is_string($_POST['formato'] ?? null) ? $_POST['formato'] : '';
    if (!in_array($formato, ['ecra', 'impressao'], true)) {
        http_response_code(400);
        mensagem_flash('erro', 'O formato do relatório é inválido.');
    } else {
        try {
            $filtros = relatorio_geral_validar($_POST);
            $dataInicio = $filtros['data_inicio'];
            $dataFim = $filtros['data_fim'];
            $seccoesSeleccionadas = $filtros['seccoes'];
            $pdo = conexao_app();
            $resultados = [];
            foreach ($seccoesSeleccionadas as $seccao) {
                $consulta = relatorio_geral_preparar($pdo, $seccao, $dataInicio, $dataFim);
                $resultados[$seccao] = [
                    'colunas' => $consulta['colunas'],
                    'linhas' => $consulta['stmt']->fetchAll(PDO::FETCH_NUM),
                ];
            }
            relatorio_geral_auditar($pdo, $filtros, $formato === 'impressao' ? 'impressao' : 'ecra');
            $imprimirAutomaticamente = $formato === 'impressao';
        } catch (PDOException $erro) {
            error_log('Erro de base de dados ao gerar o relatório geral: ' . $erro->getMessage());
            http_response_code(500);
            mensagem_flash('erro', 'Não foi possível gerar o relatório geral.');
        } catch (RuntimeException $erro) {
            http_response_code(400);
            mensagem_flash('erro', $erro->getMessage());
            $seccoesRecebidas = $_POST['seccoes'] ?? [];
            if (is_array($seccoesRecebidas)) {
                $seccoesSeleccionadas = array_values(array_filter($seccoesRecebidas, function ($seccao) use ($seccoesDisponiveis) {
                    return is_string($seccao) && isset($seccoesDisponiveis[$seccao]);
                }));
            }
        }
    }
}

$mesPassadoInicio = date('Y-m-01', strtotime('first day of last month'));
$mesPassadoFim = date('Y-m-t', strtotime('first day of last month'));
$mesAtualInicio = date('Y-m-01');
$mesAtualFim = date('Y-m-d');
$trimestreMes = (int) date('n') - (((int) date('n') - 1) % 3);
$trimestreInicio = date('Y-') . str_pad((string) $trimestreMes, 2, '0', STR_PAD_LEFT) . '-01';
$atalhos = [
    'Este mês' => [$mesAtualInicio, $mesAtualFim],
    'Mês passado' => [$mesPassadoInicio, $mesPassadoFim],
    'Trimestre' => [$trimestreInicio, $mesAtualFim],
    'Ano' => [date('Y-01-01'), $mesAtualFim],
];
$scriptPagina = 'relatorio-geral.js';
$tituloPagina = 'Relatório geral';
$menuAtual = 'relatorios.php';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div>
        <h1>Relatório geral</h1>
        <p>Resumo operacional por período, disponível apenas para administração.</p>
    </div>
</section>

<div class="aviso-clinico relatorio-geral-aviso" role="note">
    Este relatório pode conter dados pessoais de crianças. Utilize-o apenas para fins autorizados e proteja as cópias exportadas.
</div>

<section class="cartao relatorio-geral-filtros">
    <h2>Período e secções</h2>
    <nav class="relatorio-geral-atalhos" aria-label="Períodos rápidos">
        <?php foreach ($atalhos as $rotulo => $periodo): ?>
            <a class="botao botao-secundario botao-pequeno" href="<?php echo e(url_publica() . 'relatorio_geral.php?' . http_build_query(['data_inicio' => $periodo[0], 'data_fim' => $periodo[1]])); ?>"><?php echo e($rotulo); ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="POST" action="<?php echo e(url_publica() . 'relatorio_geral.php'); ?>" class="barra-pesquisa">
        <?php echo csrf_field(); ?>
        <div class="campo">
            <label for="data_inicio">Data inicial</label>
            <input type="date" id="data_inicio" name="data_inicio" value="<?php echo e($dataInicio); ?>" required>
        </div>
        <div class="campo">
            <label for="data_fim">Data final</label>
            <input type="date" id="data_fim" name="data_fim" value="<?php echo e($dataFim); ?>" required>
        </div>
        <fieldset class="relatorio-geral-seccoes">
            <legend>Secções incluídas</legend>
            <?php foreach ($seccoesDisponiveis as $chave => $rotulo): ?>
                <label>
                    <input type="checkbox" name="seccoes[]" value="<?php echo e($chave); ?>"<?php echo in_array($chave, $seccoesSeleccionadas, true) ? ' checked' : ''; ?>>
                    <?php echo e($rotulo); ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <div class="formulario-acoes">
            <button class="botao" type="submit" name="formato" value="ecra">Gerar relatório</button>
            <button class="botao botao-secundario" type="submit" name="formato" value="impressao">Imprimir</button>
            <button class="botao botao-secundario" type="submit" formaction="<?php echo e(url_publica() . 'relatorio_geral.csv.php'); ?>" name="formato" value="CSV">Exportar CSV</button>
        </div>
    </form>
</section>

<?php if (is_array($resultados)): ?>
    <div class="relatorio-geral-resultados" data-imprimir-relatorio="<?php echo $imprimirAutomaticamente ? 'true' : 'false'; ?>">
        <header class="relatorio-geral-periodo">
            <h2>Período: <?php echo e(data_pt_simples($dataInicio)); ?> a <?php echo e(data_pt_simples($dataFim)); ?></h2>
        </header>
        <?php foreach ($resultados as $seccao => $dados): ?>
            <section class="cartao relatorio-geral-seccao">
                <h3><?php echo e($seccoesDisponiveis[$seccao]); ?> <span>(<?php echo count($dados['linhas']); ?>)</span></h3>
                <?php if (!$dados['linhas']): ?>
                    <p class="vazio">Nenhum registo encontrado neste período.</p>
                <?php else: ?>
                    <div class="tabela-container">
                        <table class="tabela">
                            <caption class="sr-only"><?php echo e($seccoesDisponiveis[$seccao]); ?> no período seleccionado</caption>
                            <thead><tr><?php foreach ($dados['colunas'] as $coluna): ?><th scope="col"><?php echo e($coluna); ?></th><?php endforeach; ?></tr></thead>
                            <tbody>
                                <?php foreach ($dados['linhas'] as $linha): ?>
                                    <tr><?php foreach ($linha as $valor): ?><td><?php echo e(relatorio_geral_formatar_valor($valor)); ?></td><?php endforeach; ?></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
