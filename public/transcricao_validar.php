<?php
/**
 * Fila de doses transcritas e validação clínica por enfermeiro.
 */

require_once __DIR__ . '/../app/core/transcricao.php';
require_once __DIR__ . '/../app/core/criancas.php';
ini_set('display_errors', config('display_errors', config('debug', false)) ? '1' : '0');
iniciar_sessao_segura();
exigirPermissao('transcricao.validar');

$pdo = conexao_app();
$criancaId = isset($_GET['crianca']) && is_scalar($_GET['crianca']) ? (int) $_GET['crianca'] : 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_post_csrf();
    $criancaId = isset($_POST['crianca_id']) && is_scalar($_POST['crianca_id']) ? (int) $_POST['crianca_id'] : 0;
    $acao = is_string($_POST['acao'] ?? null) ? $_POST['acao'] : '';
    try {
        if ($criancaId <= 0) throw new RuntimeException('Indique uma criança válida.');
        if ($acao === 'validar_todas') {
            $quantidade = validar_todas_transcricoes($pdo, $criancaId, (int) $_SESSION['utilizador_id']);
            mensagem_flash('sucesso', $quantidade . ' dose(s) confirmada(s).');
        } elseif ($acao === 'validar') {
            $idVacinacao = isset($_POST['vacinacao_id']) && is_scalar($_POST['vacinacao_id'])
                ? (int) $_POST['vacinacao_id'] : 0;
            if ($idVacinacao <= 0) throw new RuntimeException('Indique uma dose válida.');
            $resultado = validar_transcricao_dose($pdo, $idVacinacao, $_POST, (int) $_SESSION['utilizador_id']);
            if ($resultado['avisos']) {
                mensagem_flash('aviso', 'Dose validada com aviso: ' . implode(' ', $resultado['avisos']));
            } else {
                mensagem_flash('sucesso', 'Dose validada. A correcção, se indicada, ficou auditada.');
            }
        } elseif ($acao === 'rejeitar') {
            $idVacinacao = isset($_POST['vacinacao_id']) && is_scalar($_POST['vacinacao_id'])
                ? (int) $_POST['vacinacao_id'] : 0;
            $motivo = is_string($_POST['motivo'] ?? null) ? $_POST['motivo'] : '';
            if ($idVacinacao <= 0) throw new RuntimeException('Indique uma dose válida.');
            rejeitar_transcricao($pdo, $idVacinacao, $motivo, (int) $_SESSION['utilizador_id']);
            mensagem_flash('aviso', 'Dose rejeitada e anulada com o motivo indicado.');
        } else {
            throw new RuntimeException('A acção de validação é inválida.');
        }
        header('Location: ' . url_publica() . 'transcricao_validar.php?crianca=' . (int) $criancaId);
        exit;
    } catch (RuntimeException $erro) {
        mensagem_flash('erro', $erro->getMessage());
        header('Location: ' . url_publica() . 'transcricao_validar.php?crianca=' . (int) $criancaId);
        exit;
    } catch (PDOException $erro) {
        error_log('Erro de base de dados na validação de uma transcrição: ' . $erro->getMessage());
        mensagem_flash('erro', 'Não foi possível concluir a operação de validação.');
        header('Location: ' . url_publica() . 'transcricao_validar.php?crianca=' . (int) $criancaId);
        exit;
    } catch (Throwable $erro) {
        error_log('Erro ao validar transcrição: ' . $erro->getMessage());
        mensagem_flash('erro', 'Não foi possível concluir a operação de validação.');
        header('Location: ' . url_publica() . 'transcricao_validar.php?crianca=' . (int) $criancaId);
        exit;
    }
}

$tituloPagina = 'Validar transcrições';
$menuAtual = 'transcricao_validar.php';
$scriptPagina = 'transcricao.js';
if ($criancaId <= 0) {
    $pendentes = transcricao_listar_pendentes($pdo);
    $porCrianca = [];
    foreach ($pendentes as $dose) {
        $id = (int) $dose['crianca_id'];
        if (!isset($porCrianca[$id])) {
            $porCrianca[$id] = [
                'id' => $id,
                'nome' => $dose['crianca_nome'],
                'processo' => $dose['numero_processo'],
                'quantidade' => 0,
            ];
        }
        $porCrianca[$id]['quantidade']++;
    }
    $termo = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $total = count($porCrianca);
    $tituloPagina = 'Transcrições por validar';
    require __DIR__ . '/../app/views/partials/modulo_inicio.php';
    ?>
    <section class="modulo-cabecalho">
        <div><h1>Transcrições por validar</h1><p>Confira cada dose com o cartão físico antes de confirmar.</p></div>
    </section>
    <section class="cartao">
        <form method="get" action="<?php echo e(url_publica() . 'transcricao_validar.php'); ?>"
              class="barra-pesquisa"
              data-pesquisa="transcricoes_pendentes"
              data-pesquisa-tipo="lista"
              data-pesquisa-api="<?php echo e(url_publica() . 'api/pesquisa.php'); ?>"
              data-pesquisa-alvo="#transcricoes-resultados"
              data-pesquisa-contador="#transcricoes-contador"
              data-pesquisa-estado="#transcricoes-estado"
              data-pesquisa-permite-vazio="true">
            <div class="campo">
                <label for="q">Pesquisar criança ou processo</label>
                <input type="search" id="q" name="q" value="<?php echo e($termo); ?>" maxlength="100" data-pesquisa-campo>
            </div>
            <button class="botao botao-secundario" type="submit">Pesquisar</button>
        </form>
        <p id="transcricoes-contador" aria-live="polite"><?php echo e($total . ' criança(s) com doses por validar.'); ?></p>
        <p id="transcricoes-estado" class="ajuda" aria-live="polite"></p>
        <ul id="transcricoes-resultados" class="lista-registos" data-pesquisa-tipo="lista">
            <?php foreach ($porCrianca as $item): ?>
                <li><a href="<?php echo e(url_publica() . 'transcricao_validar.php?crianca=' . (int) $item['id']); ?>"><?php echo e($item['nome']); ?> · Processo <?php echo e($item['processo']); ?></a> — <?php echo e($item['quantidade']); ?> dose(s) pendente(s)</li>
            <?php endforeach; ?>
            <?php if (!$porCrianca): ?><li class="vazio">Não há doses por validar.</li><?php endif; ?>
        </ul>
    </section>
    <?php
    require __DIR__ . '/../app/views/partials/modulo_fim.php';
    exit;
}

$crianca = obter_crianca($pdo, $criancaId);
if (!$crianca || (int) $crianca['ativo'] !== 1 || $crianca['eliminado_em'] !== null) {
    http_response_code(404);
    exit('Criança não encontrada ou inativa.');
}
$pendentesCrianca = transcricao_listar_pendentes($pdo, $criancaId);
$calendariosPorVacina = [];
foreach ($pendentesCrianca as $dose) {
    $vacinaId = (int) $dose['vacina_id'];
    if (!isset($calendariosPorVacina[$vacinaId])) {
        $calendariosPorVacina[$vacinaId] = listar_doses_calendario($pdo, $vacinaId);
    }
}
require __DIR__ . '/../app/views/partials/modulo_inicio.php';
?>

<section class="modulo-cabecalho">
    <div><h1>Validar transcrição</h1><p><?php echo e($crianca['nome']); ?> · Processo <?php echo e($crianca['numero_processo']); ?></p></div>
    <a class="botao botao-secundario" href="<?php echo e(url_publica() . 'transcricao_validar.php'); ?>">Voltar à lista</a>
</section>
<div class="aviso-clinico" role="note">Compare o cartão físico. Pode corrigir a data ou a dose antes de confirmar. Rejeitar anula o registo e exige motivo.</div>

<?php if (!$pendentesCrianca): ?>
    <section class="cartao"><p class="vazio">Esta criança não tem doses pendentes de validação.</p></section>
<?php else: ?>
    <section class="cartao">
        <form method="post" action="<?php echo e(url_publica() . 'transcricao_validar.php?crianca=' . (int) $criancaId); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="crianca_id" value="<?php echo (int) $criancaId; ?>">
            <input type="hidden" name="acao" value="validar_todas">
            <p><?php echo e(count($pendentesCrianca)); ?> dose(s) por validar.</p>
            <button class="botao" type="submit">Confirmar tudo</button>
        </form>
    </section>
    <?php foreach ($pendentesCrianca as $dose): ?>
        <?php $idVacinacao = (int) $dose['id']; ?>
        <section class="cartao">
            <h2><?php echo e($dose['vacina_nome']); ?> · Dose <?php echo e($dose['numero_dose']); ?> · <?php echo e($dose['rotulo_idade'] ?: 'Calendário'); ?></h2>
            <dl class="dados-lista">
                <dt>Data registada</dt><dd><?php echo e(!empty($dose['data_desconhecida']) ? 'Data desconhecida' : data_pt_simples($dose['data_administracao'])); ?></dd>
                <dt>Centro de origem</dt><dd><?php echo e($dose['centro_origem'] ?: '—'); ?></dd>
                <dt>Transcrita em</dt><dd><?php echo e(data_hora_pt_simples($dose['transcrita_em'])); ?></dd>
                <dt>Transcrita por</dt><dd><?php echo e($dose['transcrita_por'] ?: '—'); ?></dd>
            </dl>
            <form method="post" action="<?php echo e(url_publica() . 'transcricao_validar.php?crianca=' . (int) $criancaId); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="crianca_id" value="<?php echo (int) $criancaId; ?>">
                <input type="hidden" name="vacinacao_id" value="<?php echo $idVacinacao; ?>">
                <input type="hidden" name="acao" value="validar">
                <div class="grelha-formulario">
                    <div class="campo">
                        <label for="calendario_<?php echo $idVacinacao; ?>">Dose do calendário</label>
                        <select id="calendario_<?php echo $idVacinacao; ?>" name="calendario_id">
                            <?php foreach ($calendariosPorVacina[(int) $dose['vacina_id']] as $linhaCalendario): ?>
                                <option value="<?php echo (int) $linhaCalendario['id']; ?>"<?php echo (int) $linhaCalendario['id'] === (int) $dose['calendario_id'] ? ' selected' : ''; ?>><?php echo e($linhaCalendario['rotulo_idade'] . ' — dose ' . $linhaCalendario['numero_dose']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label for="data_<?php echo $idVacinacao; ?>">Data de administração</label>
                        <input type="date" id="data_<?php echo $idVacinacao; ?>" name="data_administracao" value="<?php echo e($dose['data_administracao'] ?? ''); ?>" min="<?php echo e($crianca['data_nascimento']); ?>" max="<?php echo e(date('Y-m-d')); ?>" data-data-desconhecida-alvo="<?php echo $idVacinacao; ?>"<?php echo !empty($dose['data_desconhecida']) ? ' disabled' : ''; ?>>
                    </div>
                    <div class="campo campo-checkbox">
                        <label for="desconhecida_<?php echo $idVacinacao; ?>">
                            <input type="checkbox" id="desconhecida_<?php echo $idVacinacao; ?>" name="data_desconhecida" value="1" data-data-desconhecida="<?php echo $idVacinacao; ?>"<?php echo !empty($dose['data_desconhecida']) ? ' checked' : ''; ?>>
                            Data desconhecida
                        </label>
                    </div>
                </div>
                <button class="botao" type="submit">Guardar correcção e confirmar</button>
            </form>
            <form method="post" action="<?php echo e(url_publica() . 'transcricao_validar.php?crianca=' . (int) $criancaId); ?>"
                  class="formulario-inline"
                  data-confirm="Rejeitar esta dose e anulá-la? Deixará de contar para o calendário."
                  data-confirm-titulo="Rejeitar dose transcrita"
                  data-confirm-botao="Rejeitar e anular"
                  data-confirm-perigo
                  data-confirm-motivo-obrigatorio>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="crianca_id" value="<?php echo (int) $criancaId; ?>">
                <input type="hidden" name="vacinacao_id" value="<?php echo $idVacinacao; ?>">
                <input type="hidden" name="acao" value="rejeitar">
                <div class="campo"><label for="motivo_<?php echo $idVacinacao; ?>">Motivo obrigatório</label><textarea id="motivo_<?php echo $idVacinacao; ?>" name="motivo" required maxlength="2000"></textarea></div>
                <button class="botao botao-perigo" type="submit">Rejeitar</button>
            </form>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../app/views/partials/modulo_fim.php'; ?>
