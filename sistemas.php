<?php
require __DIR__ . '/bootstrap.php';
require_login();

$mensagem = $_GET['msg'] ?? null;
$erro = $_GET['erro'] ?? null;
$nomeSistemaInformado = '';
$nomeAmigavelInformado = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'add') {
        $nomeSistemaInformado = trim((string) ($_POST['nome_sistema'] ?? ''));
        $nomeAmigavelInformado = trim((string) ($_POST['nome_amigavel'] ?? ''));
        try {
            $registroService->addSistema($nomeSistemaInformado, $nomeAmigavelInformado);
            header('Location: sistemas.php?msg=' . urlencode('Sistema cadastrado com sucesso.'));
            exit;
        } catch (\Throwable $exception) {
            $erro = $exception->getMessage();
        }
    } elseif ($acao === 'delete') {
        $selecionados = $_POST['nomes'] ?? [];
        if (!is_array($selecionados)) {
            $selecionados = [$selecionados];
        }
        $selecionados = array_values(array_filter(array_map('trim', $selecionados), static fn ($nome): bool => $nome !== '' && $nome !== 'default'));
        try {
            if ($selecionados === []) {
                throw new \InvalidArgumentException('Selecione ao menos um sistema (exceto o padrão) para excluir.');
            }
            $excluidos = $registroService->deleteSistemas($selecionados);
            $mensagemExclusao = $excluidos > 0 ? sprintf('%d sistema(s) excluído(s).', $excluidos) : 'Nenhum sistema foi removido.';
            header('Location: sistemas.php?msg=' . urlencode($mensagemExclusao));
            exit;
        } catch (\Throwable $exception) {
            $erro = $exception->getMessage();
        }
    }
}

$sistemas = $registroService->getSistemas();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sistemas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Sistemas</h1>
        <a class="btn btn-secondary" href="admin.php">Voltar</a>
    </div>
    <?php if ($mensagem): ?>
        <div class="alert alert-success" role="alert"><?php echo h($mensagem); ?></div>
    <?php endif; ?>
    <?php if ($erro): ?>
        <div class="alert alert-danger" role="alert"><?php echo h($erro); ?></div>
    <?php endif; ?>
    <div class="card mb-4">
        <div class="card-header">Cadastrar novo sistema</div>
        <div class="card-body">
            <form method="post" class="row g-3" autocomplete="off">
                <input type="hidden" name="acao" value="add">
                <div class="col-md-4">
                    <label class="form-label" for="nome_sistema">Nome técnico *</label>
                    <input class="form-control" type="text" id="nome_sistema" name="nome_sistema" pattern="[A-Za-z0-9_-]+" maxlength="50" required value="<?php echo h($nomeSistemaInformado); ?>">
                    <div class="form-text">Minúsculas, números, hífen e underline. Será usado pela API.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="nome_amigavel">Nome amigável *</label>
                    <input class="form-control" type="text" id="nome_amigavel" name="nome_amigavel" maxlength="100" required value="<?php echo h($nomeAmigavelInformado); ?>">
                    <div class="form-text">Exibido nas telas internas.</div>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button class="btn btn-primary w-100" type="submit">Salvar</button>
                </div>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Sistemas cadastrados</div>
        <div class="card-body p-0">
            <?php if ($sistemas === []): ?>
                <p class="p-4 text-muted mb-0">Nenhum sistema cadastrado até o momento.</p>
            <?php else: ?>
                <form method="post" onsubmit="return confirmarExclusao();">
                    <input type="hidden" name="acao" value="delete">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col"><input type="checkbox" id="selecionarTodos"></th>
                                    <th scope="col">Nome amigável</th>
                                    <th scope="col">Nome técnico</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($sistemas as $sistema): ?>
                                <?php $nomeTecnico = $sistema['nome_sistema']; ?>
                                <tr>
                                    <td>
                                        <?php if ($nomeTecnico === 'default'): ?>
                                            <input type="checkbox" disabled>
                                        <?php else: ?>
                                            <input type="checkbox" class="marcador" name="nomes[]" value="<?php echo h($nomeTecnico); ?>">
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="fw-semibold"><?php echo h($sistema['nome_amigavel'] ?? $nomeTecnico); ?></span>
                                        <?php if ($nomeTecnico === 'default'): ?>
                                            <span class="badge bg-secondary ms-2">Padrão</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?php echo h($nomeTecnico); ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3 border-top bg-light">
                        <button class="btn btn-danger" type="submit">Excluir selecionados</button>
                        <span class="text-muted ms-3">O sistema padrão permanece sempre disponível.</span>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
const selecionarTodos = document.getElementById('selecionarTodos');
if (selecionarTodos) {
    selecionarTodos.addEventListener('change', function () {
        document.querySelectorAll('.marcador').forEach(function (cb) {
            cb.checked = selecionarTodos.checked;
        });
    });
}
function confirmarExclusao() {
    const checkboxes = Array.from(document.querySelectorAll('.marcador'));
    if (!checkboxes.some(cb => cb.checked)) {
        alert('Selecione ao menos um sistema (exceto o padrão) para excluir.');
        return false;
    }
    return confirm('Excluir os sistemas selecionados?');
}
</script>
</body>
</html>
