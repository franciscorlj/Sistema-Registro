<script>
document.addEventListener('DOMContentLoaded', function () {
    const permanente = document.getElementById('permanente');
    const dataFim = document.getElementById('data_fim');
    if (!permanente || !dataFim) {
        return;
    }
    function atualizarEstadoDataFim() {
        if (permanente.checked) {
            dataFim.value = '';
            dataFim.disabled = true;
        } else {
            if (!dataFim.value) {
                const hoje = new Date();
                hoje.setFullYear(hoje.getFullYear() + 1);
                const ano = hoje.getFullYear();
                const mes = String(hoje.getMonth() + 1).padStart(2, '0');
                const dia = String(hoje.getDate()).padStart(2, '0');
                dataFim.value = `${ano}-${mes}-${dia}`;
            }
            dataFim.disabled = false;
        }
    }
    permanente.addEventListener('change', atualizarEstadoDataFim);
    atualizarEstadoDataFim();
});
</script>
</body>
</html>
<?php
require __DIR__ . '/bootstrap.php';
require_login();

$id = $_GET['id'] ?? null;
$registro = null;
$isEdicao = false;

if ($id) {
    $registro = $registroService->getById($id);
    if (!$registro) {
        header('Location: admin.php?erro=' . urlencode('Registro não encontrado.'));
        exit;
    }
    $isEdicao = true;
}

$momentoAtual = date('Y-m-d H:i:s');
$dataRegistro = $isEdicao ? ($registro['data_registro'] ?? $momentoAtual) : $momentoAtual;
$padraoDataFim = date('Y-m-d', strtotime('+1 year'));
if ($isEdicao) {
    if (!empty($registro['permanente'])) {
        $dataFim = '';
    } else {
        $dataFim = $registro['data_fim'] ?? $padraoDataFim;
    }
} else {
    $dataFim = $padraoDataFim;
}
$permanente = $isEdicao ? !empty($registro['permanente']) : false;
$ativo = $isEdicao ? !empty($registro['ativo']) : true;
$mensagem = $_GET['msg'] ?? null;
$erro = $_GET['erro'] ?? null;

$sistemas = $registroService->getSistemas();
$nomeSistemaAtual = $isEdicao ? ($registro['nome_sistema'] ?? '') : ($sistemas[0]['nome_sistema'] ?? '');

if ($isEdicao && $nomeSistemaAtual !== '') {
    $existe = false;
    foreach ($sistemas as $sistemaOpcao) {
        if ($sistemaOpcao['nome_sistema'] === $nomeSistemaAtual) {
            $existe = true;
            break;
        }
    }
    if (!$existe) {
        $sistemas[] = [
            'nome_sistema' => $nomeSistemaAtual,
            'nome_amigavel' => $registro['nome_amigavel'] ?? $nomeSistemaAtual,
        ];
    }
}

function formatarParaDatetimeLocal(?string $valor): string
{
    if (!$valor) {
        return date('Y-m-d\TH:i');
    }
    $timestamp = strtotime($valor);
    return $timestamp ? date('Y-m-d\TH:i', $timestamp) : '';
}

$dataRegistroInput = formatarParaDatetimeLocal($dataRegistro);
$temSistemasCadastrados = $sistemas !== [];
?><!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $isEdicao ? 'Editar' : 'Novo'; ?> Registro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><?php echo $isEdicao ? 'Editar Registro' : 'Novo Registro'; ?></h1>
        <div>
            <a class="btn btn-secondary" href="admin.php">Voltar</a>
        </div>
    </div>
    <form method="post" action="<?php echo $isEdicao ? 'proc_editar.php' : 'proc_inserir.php'; ?>">
        <?php if ($mensagem): ?>
            <div class="alert alert-success"><?php echo h($mensagem); ?></div>
        <?php endif; ?>
        <?php if ($erro): ?>
            <div class="alert alert-danger"><?php echo h($erro); ?></div>
        <?php endif; ?>
        <?php if ($isEdicao): ?>
            <input type="hidden" name="id" value="<?php echo h($registro['id']); ?>">
        <?php endif; ?>
        <div class="row g-3">
            <?php if ($isEdicao): ?>
            <div class="col-md-4">
                <label class="form-label">ID</label>
                <input class="form-control" type="text" value="<?php echo h($registro['id']); ?>" readonly>
            </div>
            <div class="col-md-8">
                <label class="form-label">Chave Final</label>
                <input class="form-control" type="text" value="<?php echo h($registro['chave_final']); ?>" readonly>
            </div>
            <?php endif; ?>
            <div class="col-md-6">
                <label class="form-label" for="nome_cliente">Nome do Cliente</label>
                <input class="form-control" type="text" id="nome_cliente" name="nome_cliente" value="<?php echo h($registro['nome_cliente'] ?? ''); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="nome_sistema">Nome do Sistema *</label>
                <select class="form-select" id="nome_sistema" name="nome_sistema" <?php echo $temSistemasCadastrados ? '' : 'disabled'; ?> required>
                    <option value="">Selecione...</option>
                    <?php foreach ($sistemas as $sistema): ?>
                        <?php $selecionado = $sistema['nome_sistema'] === $nomeSistemaAtual ? 'selected' : ''; ?>
                        <option value="<?php echo h($sistema['nome_sistema']); ?>" <?php echo $selecionado; ?>><?php echo h(($sistema['nome_amigavel'] ?? $sistema['nome_sistema']) . ' (' . $sistema['nome_sistema'] . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Cadastre novos sistemas em <a href="sistemas.php">Sistemas</a>.</div>
                <?php if (!$temSistemasCadastrados): ?>
                    <div class="form-text text-danger">Cadastre ao menos um sistema antes de criar um registro.</div>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="email">E-mail *</label>
                <input class="form-control" type="email" id="email" name="email" required value="<?php echo h($registro['email'] ?? ''); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="telefone">Telefone</label>
                <input class="form-control" type="text" id="telefone" name="telefone" value="<?php echo h($registro['telefone'] ?? ''); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="numero_pedido">Número do Pedido</label>
                <input class="form-control" type="text" id="numero_pedido" name="numero_pedido" value="<?php echo h($registro['numero_pedido'] ?? ''); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="data_registro">Data e hora do registro</label>
                <input class="form-control" type="datetime-local" id="data_registro" name="data_registro" value="<?php echo h($dataRegistroInput); ?>" readonly>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="data_fim">Data Final</label>
                <input class="form-control" type="date" id="data_fim" name="data_fim" value="<?php echo h($dataFim); ?>" <?php echo $permanente ? 'disabled' : ''; ?>>
            </div>
            <div class="col-md-6">
                <div class="form-check mt-4">
                    <input class="form-check-input" type="checkbox" id="permanente" name="permanente" <?php echo $permanente ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="permanente">Licença Permanente</label>
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" id="ativo" name="ativo" <?php echo $ativo ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="ativo">Ativo</label>
                </div>
            </div>
        </div>
        <div class="mt-4 d-flex gap-2">
            <button class="btn btn-primary" type="submit" <?php echo $temSistemasCadastrados ? '' : 'disabled'; ?>>Salvar</button>
            <a class="btn btn-outline-secondary" href="admin.php">Cancelar</a>
        </div>
    </form>
</div>
</body>
</html>
