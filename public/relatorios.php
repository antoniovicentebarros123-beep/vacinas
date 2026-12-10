<?php
/**
 * Relatórios operacionais com filtros e permissões por perfil.
 */

require_once __DIR__ . '/../app/core/relatorios.php';
ini_set('display_errors', config('display_errors', false) ? '1' : '0');
iniciar_sessao_segura();
requer_login();

$perfil = perfil_atual();
$podeAbrirCrianca = can(perfil_atual(), 'crianca.ver');
$tiposPermitidos = relatorios_tipos_permitidos($perfil);
$tipoSolicitado = isset($_GET['tipo']) && is_string($_GET['tipo']) ? trim($_GET['tipo']) : '';
$tipo = $tipoSolicitado !== '' ? $tipoSolicitado : relatorios_tipo_padrao($perfil);
if (!relatorios_tipo_autorizado($perfil, $tipo)) {
    negar_sem_permissao('relatorio.' . $tipo);
}
exigirPermissao(relatorios_permissao_tipo($tipo));

$pdo = conexao_app();
$erroFiltro = '';
try {
    $filtros = normalizar_filtros_relatorio($_GET, $tipo);
} catch (RuntimeException $e) {
    $erroFiltro = $e->getMessage();
    $filtros = normalizar_filtros_relatorio([], $tipo);
}
$linhas = obter_linhas_relatorio($pdo, $tipo, $filtros);
$totalLinhas = count($linhas);
$limiteLinhas = relatorios_limite_linhas($tipo);
$linhas = array_slice($linhas, 0, $limiteLinhas);
$vacinas = listar_vacinas_relatorio($pdo);
$enfermeiros = $tipo === 'vacinacoes' ? listar_enfermeiros_relatorio($pdo) : [];
$parametrosCsv = [
    'tipo' => $tipo,
    'data_inicio' => $filtros['data_inicio'],
    'data_fim' => $filtros['data_fim'],
    'vacina_id' => $filtros['vacina_id'],
    'enfermeiro_id' => $filtros['enfermeiro_id'],
];
$urlCsv = url_publica() . 'relatorios.csv.php?' . http_build_query($parametrosCsv);
$periodo = $tipo === 'stock' && $filtros['data_inicio'] === '' && $filtros['data_fim'] === ''
    ? 'Todas as validades'
    : data_pt_simples($filtros['data_inicio']) . ' a ' . data_pt_simples($filtros['data_fim']);
$apresentacao = [
    'sem_vacina' => [
        'caption' => 'Crianças que saíram sem vacina por vacina e período',
        'colunas' => ['Data', 'Atendimento', 'Criança', 'Processo', 'Vacina', 'Motivo'],
    ],
    'vacinacoes' => [
        'caption' => 'Vacinações por período, vacina e enfermeiro',
        'colunas' => ['Data', 'Criança', 'Processo', 'Vacina', 'Dose', 'Profissional', 'Origem', 'Estado'],
    ],
    'stock' => [
        'caption' => 'Stock atual e validades dos lotes',
        'colunas' => ['Vacina', 'Lote', 'Fabricante', 'Validade', 'Saldo', 'Estado', 'Detalhe'],
    ],
    'faltosos' => [
        'caption' => 'Crianças em atraso com contactos registados no período',
        'colunas' => ['Criança', 'Processo', 'Encarregado', 'Telefone', 'Doses em atraso', 'Contactos', 'Último contacto', 'Canais', 'Último resultado', 'Registado por'],
    ],
    'auditoria' => [
        'caption' => 'Registos de auditoria no período',
        'colunas' => ['Data/hora', 'Entidade', 'ID', 'Ação', 'Campo', 'Valor anterior', 'Valor novo', 'Utilizador'],
    ],
][$tipo];

$tituloPagina = 'Relatórios';
$menuAtual = 'relatorios.php';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div>
        <h1>Relatórios</h1>
        <p>Consulte os resultados operacionais por período e exporte os dados em CSV.</p>
    </div>
    <div class="modulo-acoes">
        <?php if (can(perfil_atual(), 'relatorio.gerar')): ?>
            <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'relatorio_geral.php'); ?>">Relatório geral</a>
        <?php endif; ?>
        <a id="relatorio-exportar" class="botao botao-secundario" href="<?php echo e($urlCsv); ?>" data-pesquisa-url-base="<?php echo e(url_publica() . 'relatorios.csv.php'); ?>">Exportar CSV</a>
    </div>
</section>

<nav class="relatorios-grade" aria-label="Tipos de relatório">
    <?php foreach ($tiposPermitidos as $tipoDisponivel): ?>
        <a class="cartao relatorio-opcao" href="<?php echo e(url_publica() . 'relatorios.php?tipo=' . rawurlencode($tipoDisponivel)); ?>"<?php echo $tipo === $tipoDisponivel ? ' aria-current="page"' : ''; ?>>
            <h2><?php echo e(relatorios_rotulo_tipo($tipoDisponivel)); ?></h2>
            <p><?php echo $tipoDisponivel === 'sem_vacina' ? 'Saídas registadas por falta de vacina.' : ($tipoDisponivel === 'vacinacoes' ? 'Doses registadas, incluindo anulações identificadas.' : ($tipoDisponivel === 'stock' ? 'Saldos, lotes e alertas de validade.' : ($tipoDisponivel === 'faltosos' ? 'Crianças em atraso com contactos no período.' : 'Histórico de alterações e operações auditadas.'))); ?></p>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($tipo === 'faltosos'): ?>
    <div class="aviso-clinico" role="note">Valores clínicos por validar pela equipa clínica: o cálculo é indicativo.</div>
<?php endif; ?>

<section class="cartao">
    <h2>Filtros</h2>
    <?php if ($erroFiltro !== ''): ?>
        <div class="mensagem mensagem-erro" role="alert"><?php echo e($erroFiltro); ?> Foram repostos os filtros predefinidos.</div>
    <?php endif; ?>
    <form method="GET" action="<?php echo e(url_publica() . 'relatorios.php'); ?>" class="barra-pesquisa relatorio-filtros" data-pesquisa="relatorio" data-pesquisa-modo="filtros" data-pesquisa-api="<?php echo e(url_publica() . 'api/relatorio.php'); ?>" data-pesquisa-alvo="#relatorio-linhas" data-pesquisa-contador="#relatorio-contador" data-pesquisa-total="#relatorio-total" data-pesquisa-exportar="#relatorio-exportar" data-pesquisa-limpa-pagina="true">
        <input type="hidden" name="tipo" value="<?php echo e($tipo); ?>">
        <div class="campo">
            <label for="data_inicio"><?php echo $tipo === 'stock' ? 'Validade desde' : 'Data inicial'; ?></label>
            <input type="date" id="data_inicio" name="data_inicio" value="<?php echo e($filtros['data_inicio']); ?>">
        </div>
        <div class="campo">
            <label for="data_fim"><?php echo $tipo === 'stock' ? 'Validade até' : 'Data final'; ?></label>
            <input type="date" id="data_fim" name="data_fim" value="<?php echo e($filtros['data_fim']); ?>">
        </div>
        <?php if (in_array($tipo, ['sem_vacina', 'vacinacoes', 'stock'], true)): ?>
            <div class="campo">
                <label for="vacina_id">Vacina</label>
                <select id="vacina_id" name="vacina_id">
                    <option value="0">Todas as vacinas</option>
                    <?php foreach ($vacinas as $vacina): ?>
                        <option value="<?php echo e($vacina['id']); ?>"<?php echo $filtros['vacina_id'] === (int) $vacina['id'] ? ' selected' : ''; ?>><?php echo e($vacina['nome']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <?php if ($tipo === 'vacinacoes'): ?>
            <div class="campo">
                <label for="enfermeiro_id">Enfermeiro</label>
                <select id="enfermeiro_id" name="enfermeiro_id">
                    <option value="0">Todos os profissionais</option>
                    <?php foreach ($enfermeiros as $enfermeiro): ?>
                        <option value="<?php echo e($enfermeiro['id']); ?>"<?php echo $filtros['enfermeiro_id'] === (int) $enfermeiro['id'] ? ' selected' : ''; ?>><?php echo e($enfermeiro['nome']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <button class="botao botao-secundario" type="submit">Filtrar</button>
        <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'relatorios.php?tipo=' . rawurlencode($tipo)); ?>">Limpar</a>
    </form>
</section>

<section class="cartao relatorio-resultado">
    <div class="modulo-cabecalho">
        <div>
            <h2><?php echo e(relatorios_rotulo_tipo($tipo)); ?></h2>
            <p><?php echo e($periodo); ?></p>
        </div>
        <div class="resumo-inline">
            <div><strong id="relatorio-total"><?php echo e($totalLinhas); ?></strong><span>Registos no resultado</span></div>
        </div>
    </div>
    <p id="relatorio-contador" class="ajuda" role="status" aria-live="polite">
        <?php if ($totalLinhas > count($linhas)): ?>A mostrar <?php echo e(count($linhas)); ?> de <?php echo e($totalLinhas); ?>, refine os filtros.
        <?php elseif ($totalLinhas === 0): ?>Nenhum registo encontrado com os filtros selecionados.
        <?php else: ?>A mostrar <?php echo e(count($linhas)); ?> de <?php echo e($totalLinhas); ?> registos.
        <?php endif; ?>
    </p>
    <div class="tabela-container">
        <table class="tabela">
            <caption class="sr-only"><?php echo e($apresentacao['caption']); ?></caption>
            <thead><tr><?php foreach ($apresentacao['colunas'] as $coluna): ?><th scope="col"><?php echo e($coluna); ?></th><?php endforeach; ?></tr></thead>
            <tbody id="relatorio-linhas"><?php relatorios_renderizar_linhas($tipo, $linhas, $podeAbrirCrianca); ?></tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
