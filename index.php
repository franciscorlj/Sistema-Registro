<?php
require __DIR__ . '/bootstrap.php';

if (!empty($_SESSION['usuario'])) {
    header('Location: admin.php');
    exit;
}

$erro = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = $_POST['usuario'] ?? '';
    $senha = $_POST['senha'] ?? '';
    if ($usuario === $config['admin_user'] && $senha === $config['admin_pass']) {
        $_SESSION['usuario'] = $usuario;
        header('Location: admin.php');
        exit;
    }
    $erro = 'Credenciais inválidas.';
}
?><!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Sistema de Registro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h1 class="h4 text-center mb-4">Acesso Administrativo</h1>
                    <?php if ($erro): ?>
                        <div class="alert alert-danger" role="alert">
                            <?php echo h($erro); ?>
                        </div>
                    <?php endif; ?>
                    <form method="post" autocomplete="off">
                        <div class="mb-3">
                            <label class="form-label" for="usuario">Usuário</label>
                            <input class="form-control" type="text" id="usuario" name="usuario" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="senha">Senha</label>
                            <input class="form-control" type="password" id="senha" name="senha" required>
                        </div>
                        <div class="d-grid">
                            <button class="btn btn-primary" type="submit">Entrar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
