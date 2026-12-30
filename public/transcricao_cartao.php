<?php
/**
 * Grelha de transcrição de doses de um cartão externo.
 */

require_once __DIR__ . '/../app/core/transcricao.php';
require_once __DIR__ . '/../app/core/criancas.php';
require_once __DIR__ . '/../app/core/faltosos.php';
ini_set('display_errors', config('display_errors', config('debug', false)) ? '1' : '0');
iniciar_sessao_segura();
exigirPermissao('transcricao.registar');

$pdo = conexao_app();
$criancaId = isset($_GET['crianca']) && is_scalar($_GET['crianca'])
    ? (int) $_GET['crianca']
    : (int) ($_POST['crianca_id'] ?? 0);
$crianca = $criancaId > 0 ? obter_crianca($pdo, $criancaId) : false;
if (!$crianca || (int) $crianca['ativo'] !== 1 || $crianca['eliminado_em'] !== null) {
    http_response_code(404);
    exit('Criança não encontrada ou inativa.');
}

$erros = [];
$avisos = [];
$resultado = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post_csrf();
    try {
        $resultado = registar_transcricao_cartao(
            $pdo,
            $criancaId,
            $_POST,
            (int) $_SESSION['utilizador_id']
        );
        $mensagem = $resultado['quantidade'] . ' dose(s) transcrita(s), por validar pela enfermagem.';
        if ($resultado['avisos']) {
            $mensagem .= ' Avisos: ' . implode(' ', $resultado['avisos']);
            mensagem_flash('aviso', $mensagem);
        } else {
            mensagem_flash('sucesso', $mensagem);
        }
        header('Location: ' . url_publica() . 'crianca_detalhe.php?id=' . (int) $criancaId);
        exit;
    } catch (RuntimeException $erro) {
        $erros[] = $erro->getMessage();
    } catch (PDOException $erro) {
        error_log('Erro de base de dados ao transcrever doses do cartão: ' . $erro->getMessage());
        $erros[] = 'Não foi possível guardar a transcrição. Nenhuma dose foi gravada.';
    } catch (Throwable $erro) {
        error_log('Erro ao transcrever doses do cartão: ' . $erro->getMessage());
        $erros[] = 'Não foi possível guardar a transcrição. Nenhuma dose foi gravada.';
    }
}

$oportunidades = listar_oportunidades_calendario($pdo);
$historico = transcricao_doses_registadas($pdo, $criancaId);
$registadas = [];
foreach ($historico as $doseRegistada) {
    if ($doseRegistada['anulacao_id'] === null) {
        $registadas[(int) $doseRegistada['vacina_id'] . ':' . (int) $doseRegistada['numero_dose']] = $doseRegistada;
    }
}
$tomadasPost = is_array($_POST['tomadas'] ?? null) ? $_POST['tomadas'] : [];
$datasPost = is_array($_POST['datas'] ?? null) ? $_POST['datas'] : [];
$desconhecidasPost = is_array($_POST['datas_desconhecidas'] ?? null) ? $_POST['datas_desconhecidas'] : [];
$centroPost = is_string($_POST['centro_origem'] ?? null) ? $_POST['centro_origem'] : '';
$grupos = [];
foreach ($oportunidades as $oportunidade) {
    $grupos[$oportunidade['rotulo_idade']][] = $oportunidade;
}
$tituloPagina = 'Transcrever cartão';
$menuAtual = 'transcricao_cartao.php';
$scriptPagina = 'transcricao.js';
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div>
        <h1>Registar vacinas já administradas</h1>
        <p><?php echo e($crianca['nome']); ?> · Processo <?php echo e($crianca['numero_processo']); ?></p>
    </div>
    <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'crianca_detalhe.php?id=' . (int) $criancaId); ?>">Voltar à ficha</a>
</section>

<div class="aviso-clinico" role="note">As doses transcritas contam para o calendário, mas ficam assinaladas «Externa, por validar» até serem conferidas com o cartão físico. Esta operação não altera o stock.</div>
<?php if ($erros): ?>
    <div class="mensagem mensagem-erro" role="alert"><ul><?php foreach ($erros as $erro): ?><li><?php echo e($erro); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" action="<?php echo e(url_publica() . 'transcricao_cartao.php?crianca=' . (int) $criancaId); ?>">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="crianca_id" value="<?php echo (int) $criancaId; ?>">
    <section class="cartao">
        <div class="campo campo-amplo">
            <label for="centro_origem">Centro de origem (opcional)</label>
            <input type="text" id="centro_origem" name="centro_origem" maxlength="120" value="<?php echo e($centroPost); ?>">
        </div>
        <?php if (!$oportunidades): ?>
            <p class="vazio">Não há doses activas configuradas no calendário.</p>
        <?php else: ?>
            <?php foreach ($grupos as $idade => $doses): ?>
                <h2><?php echo e($idade); ?></h2>
                <div class="tabela-container"><table class="tabela">
                    <caption class="sr-only">Doses do calendário para <?php echo e($idade); ?></caption>
                    <thead><tr><th scope="col">Vacina</th><th scope="col">Dose</th><th scope="col">Consta do cartão</th><th scope="col">Data de administração</th></tr></thead>
                    <tbody>
                    <?php foreach ($doses as $dose):
                        $chaveDose = (int) $dose['vacina_id'] . ':' . (int) $dose['numero_dose'];
                        $jaRegistada = isset($registadas[$chaveDose]);
                        $registo = $jaRegistada ? $registadas[$chaveDose] : null;
                        $idData = 'data_dose_' . (int) $dose['id'];
                        $valorTomada = $tomadasPost[$dose['id']] ?? null;
                        $valorData = $desconhecidasPost[$dose['id']] ?? null;
                        $estaTomada = is_scalar($valorTomada) && (string) $valorTomada === '1';
                        $dataDesconhecida = is_scalar($valorData) && (string) $valorData === '1';
                        $dataPost = $datasPost[$dose['id']] ?? '';
                        $dataPost = is_string($dataPost) ? $dataPost : '';
                        ?>
                        <tr>
                            <td><?php echo e($dose['vacina_nome']); ?></td>
                            <td><?php echo e($dose['numero_dose']); ?></td>
                            <td>
                                <?php if ($jaRegistada): ?>
                                    <span class="etiqueta etiqueta-neutra">Já registada</span>
                                    <span class="ajuda"><?php echo e($registo['transcrita'] && $registo['validada_em'] === null ? 'Externa, por validar' : 'Dose existente'); ?></span>
                                <?php else: ?>
                                    <label for="tomada_<?php echo (int) $dose['id']; ?>">
                                        <input type="checkbox" id="tomada_<?php echo (int) $dose['id']; ?>" name="tomadas[<?php echo (int) $dose['id']; ?>]" value="1"<?php echo $estaTomada ? ' checked' : ''; ?>>
                                        Tomada
                                    </label>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($jaRegistada): ?>
                                    <?php echo e(!empty($registo['data_desconhecida']) ? 'Data desconhecida' : data_pt_simples($registo['data_administracao'])); ?>
                                <?php else: ?>
                                    <label class="sr-only" for="<?php echo e($idData); ?>">Data de <?php echo e($dose['vacina_nome'] . ', dose ' . $dose['numero_dose']); ?></label>
                                    <input type="date" id="<?php echo e($idData); ?>" name="datas[<?php echo (int) $dose['id']; ?>]" value="<?php echo e($dataPost); ?>" min="<?php echo e($crianca['data_nascimento']); ?>" max="<?php echo e(date('Y-m-d')); ?>"<?php echo $dataDesconhecida ? ' disabled' : ''; ?>>
                                    <label for="data_desconhecida_<?php echo (int) $dose['id']; ?>">
                                        <input type="checkbox" id="data_desconhecida_<?php echo (int) $dose['id']; ?>" name="datas_desconhecidas[<?php echo (int) $dose['id']; ?>]" value="1" data-data-desconhecida="<?php echo (int) $dose['id']; ?>"<?php echo $dataDesconhecida ? ' checked' : ''; ?>>
                                        Data desconhecida
                                    </label>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endforeach; ?>
        <?php endif; ?>
        <div class="formulario-acoes">
            <button class="botao" type="submit"<?php echo !$oportunidades ? ' disabled' : ''; ?>>Guardar doses seleccionadas</button>
            <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'crianca_detalhe.php?id=' . (int) $criancaId); ?>">Cancelar</a>
        </div>
    </section>
</form>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
