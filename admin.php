<?php
require __DIR__ . '/bootstrap.php';
require_login();

$termo = trim($_GET['q'] ?? '');
$registros = $registroService->getAll($termo !== '' ? $termo : null);
$mensagem = $_GET['msg'] ?? null;
$erro = $_GET['erro'] ?? null;

function formatarDataHora(?string $valor): string
{
    if (!$valor) {
        return '';
    }
    $timestamp = strtotime($valor);
    return $timestamp ? date('d/m/Y H:i', $timestamp) : $valor;
}

function formatarDataSimples(?string $valor): string
{
    if (!$valor) {
        return '';
    }
    $timestamp = strtotime($valor);
    return $timestamp ? date('d/m/Y', $timestamp) : $valor;
}
?><!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Painel - Sistema de Registro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Sistema de Registro</span>
        <div class="d-flex gap-2">
            <a class="btn btn-success btn-sm" href="registro_form.php">Novo Registro</a>
            <a class="btn btn-primary btn-sm" href="sistemas.php">Sistemas</a>
            <a class="btn btn-secondary btn-sm" href="backup.php">Backup</a>
            <a class="btn btn-warning btn-sm" href="decodificar.php">Decodificar</a>
            <a class="btn btn-info btn-sm" href="api.php">API</a>
            <a class="btn btn-outline-light btn-sm" href="proc_logout.php">Sair</a>
        </div>
    </div>
</nav>
<div class="container-fluid py-4">
    <h1 class="h3 mb-4">Registros</h1>
    <?php if ($mensagem): ?>
        <div class="alert alert-success"><?php echo h($mensagem); ?></div>
    <?php endif; ?>
    <?php if ($erro): ?>
        <div class="alert alert-danger"><?php echo h($erro); ?></div>
    <?php endif; ?>
    <form class="row g-2 mb-4" method="get">
        <div class="col-sm-4 col-lg-3">
            <input class="form-control" type="search" name="q" value="<?php echo h($termo); ?>" placeholder="Buscar por nome, e-mail, telefone, ID...">
        </div>
        <div class="col-auto">
            <button class="btn btn-primary" type="submit">Buscar</button>
        </div>
        <?php if ($termo !== ''): ?>
        <div class="col-auto">
            <a class="btn btn-outline-secondary" href="admin.php">Limpar</a>
        </div>
        <?php endif; ?>
    </form>
    <form method="post" action="proc_excluir.php" onsubmit="return confirmarExclusao();">
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th scope="col"><input type="checkbox" id="selecionarTodos"></th>
                        <th scope="col">ID</th>
                        <th scope="col">Nome do Cliente</th>
                        <th scope="col">Sistema</th>
                        <th scope="col">E-mail</th>
                        <th scope="col">Telefone</th>
                        <th scope="col">Permanente</th>
                        <th scope="col">Ativo</th>
                        <th scope="col">Data Início</th>
                        <th scope="col">Data Fim</th>
                        <th scope="col">Chave</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($registros === []): ?>
                    <tr>
                        <td colspan="12" class="text-center text-muted">Nenhum registro encontrado.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($registros as $registro): ?>
                        <tr>
                            <td><input type="checkbox" class="marcador" name="ids[]" value="<?php echo h($registro['id']); ?>"></td>
                            <td><span class="fw-semibold"><?php echo h($registro['id']); ?></span></td>
                            <td><?php echo h($registro['nome_cliente'] ?? ''); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo h($registro['nome_amigavel'] ?? $registro['nome_sistema']); ?></div>
                                <div class="text-muted small"><?php echo h($registro['nome_sistema']); ?></div>
                            </td>
                            <td><?php echo h($registro['email']); ?></td>
                            <td><?php echo h($registro['telefone'] ?? ''); ?></td>
                            <td><?php echo !empty($registro['permanente']) ? 'Sim' : 'Não'; ?></td>
                            <td><?php echo !empty($registro['ativo']) ? 'Sim' : 'Não'; ?></td>
                            <td><?php echo h(formatarDataHora($registro['data_registro'] ?? null)); ?></td>
                            <td><?php echo h(formatarDataSimples($registro['data_fim'] ?? null)); ?></td>
                            <td style="max-width: 200px;" class="text-truncate" title="<?php echo h($registro['chave_final']); ?>"><?php echo h($registro['chave_final']); ?></td>
                            <td class="text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="registro_form.php?id=<?php echo h($registro['id']); ?>">Editar</a>
                                <a class="btn btn-sm btn-outline-secondary" href="registro_ver.php?id=<?php echo h($registro['id']); ?>">Ver</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-3">
            <button class="btn btn-danger" type="submit">Excluir Selecionados</button>
        </div>
    </form>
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
    const algumMarcado = Array.from(document.querySelectorAll('.marcador')).some(cb => cb.checked);
    if (!algumMarcado) {
        alert('Selecione ao menos um registro para excluir.');
        return false;
    }
    return confirm('Deseja realmente excluir os registros selecionados?');
}
</script>
</body>
</html>
