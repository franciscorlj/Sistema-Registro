<?php
require __DIR__ . '/bootstrap.php';
require_login();

$chaveInformada = '';
$resultado = null;
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $chaveInformada = trim((string) ($_POST['chave_final'] ?? ''));
    if ($chaveInformada === '') {
        $erro = 'Informe a chave-final.';
    } else {
        $detalhes = $registroService->getDetalhesFromChave($chaveInformada);
        if ($detalhes === null) {
            $erro = 'Chave inválida ou não foi possível decodificar.';
        } else {
            $resultado = [
                'idu' => $detalhes['id'] ?? '',
                'data_registro' => $detalhes['data_registro'] ?? null,
                'data_fim' => $detalhes['data_fim'] ?? null,
                'permanente' => isset($detalhes['permanente']) ? (int) $detalhes['permanente'] : null,
                'nome_sistema' => $detalhes['nome_sistema'] ?? '',
            ];
        }
    }
}

function formatarData(?string $data, bool $comHora = false): string
{
    if ($data === null || trim($data) === '') {
        return 'N/A';
    }
    $timestamp = strtotime($data);
    if ($timestamp === false) {
        return $data;
    }
    return $comHora ? date('d/m/Y H:i', $timestamp) : date('d/m/Y', $timestamp);
}

function formatarPermanente(?int $valor): string
{
    if ($valor === null) {
        return 'N/A';
    }
    return $valor === 1 ? 'Sim (1)' : 'Não (0)';
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Decodificar chave</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Decodificar chave</h1>
        <a class="btn btn-secondary" href="admin.php">Voltar</a>
    </div>
    <?php if ($erro !== null): ?>
        <div class="alert alert-danger" role="alert"><?php echo h($erro); ?></div>
    <?php endif; ?>
    <?php if ($resultado !== null): ?>
        <div class="alert alert-success" role="alert">Chave decodificada com sucesso.</div>
    <?php endif; ?>
    <div class="card mb-4">
        <div class="card-body">
            <form method="post" autocomplete="off">
                <div class="mb-3">
                    <label class="form-label" for="chave_final">Chave-final</label>
                    <input class="form-control" type="text" id="chave_final" name="chave_final" required autofocus maxlength="255" value="<?php echo h($chaveInformada); ?>" spellcheck="false">
                    <div class="form-text">Cole a chave completa exatamente como enviada ao cliente.</div>
                </div>
                <button class="btn btn-primary" type="submit">Decodificar</button>
            </form>
        </div>
    </div>
    <?php if ($resultado !== null): ?>
        <div class="card">
            <div class="card-header">Resultado</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-3">IDU</dt>
                    <dd class="col-sm-9"><code><?php echo h($resultado['idu'] !== '' ? $resultado['idu'] : 'N/A'); ?></code></dd>
                    <dt class="col-sm-3">Nome do sistema</dt>
                    <dd class="col-sm-9"><?php echo h($resultado['nome_sistema'] !== '' ? $resultado['nome_sistema'] : 'N/A'); ?></dd>
                    <dt class="col-sm-3">Permanente</dt>
                    <dd class="col-sm-9"><?php echo h(formatarPermanente($resultado['permanente'])); ?></dd>
                    <dt class="col-sm-3">Data final</dt>
                    <dd class="col-sm-9"><?php echo h(formatarData($resultado['data_fim'])); ?></dd>
                    <dt class="col-sm-3">Data de registro</dt>
                    <dd class="col-sm-9"><?php echo h(formatarData($resultado['data_registro'], true)); ?></dd>
                </dl>
            </div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
