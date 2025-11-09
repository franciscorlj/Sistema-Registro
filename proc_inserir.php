<?php
require __DIR__ . '/bootstrap.php';
require_login();

$dados = [
    'nome_cliente' => trim($_POST['nome_cliente'] ?? ''),
    'nome_sistema' => trim($_POST['nome_sistema'] ?? ''),
    'email' => trim($_POST['email'] ?? ''),
    'telefone' => trim($_POST['telefone'] ?? ''),
    'numero_pedido' => trim($_POST['numero_pedido'] ?? ''),
    'permanente' => isset($_POST['permanente']),
    'ativo' => isset($_POST['ativo']),
    'data_registro' => trim($_POST['data_registro'] ?? ''),
    'data_fim' => !empty($_POST['data_fim']) ? $_POST['data_fim'] : null,
];

foreach (['nome_cliente', 'telefone', 'numero_pedido'] as $campoOpcional) {
    if ($dados[$campoOpcional] === '') {
        $dados[$campoOpcional] = null;
    }
}

if ($dados['data_registro'] === '') {
    $dados['data_registro'] = null;
}

if ($dados['nome_sistema'] === '' || $dados['email'] === '') {
    header('Location: registro_form.php?erro=' . urlencode('Preencha os campos obrigatórios.'));
    exit;
}

try {
    $registro = $registroService->create($dados);
} catch (\Throwable $exception) {
    header('Location: registro_form.php?erro=' . urlencode($exception->getMessage()));
    exit;
}
if ($registro === []) {
    header('Location: admin.php?erro=' . urlencode('Não foi possível salvar o registro.'));
    exit;
}

header('Location: registro_form.php?id=' . urlencode($registro['id']) . '&msg=' . urlencode('Registro criado com sucesso.'));
exit;
