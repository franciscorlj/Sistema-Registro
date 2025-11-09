<?php
require __DIR__ . '/bootstrap.php';
require_login();

$id = $_POST['id'] ?? '';
if ($id === '') {
    header('Location: admin.php?erro=' . urlencode('Identificador inválido.'));
    exit;
}

$registroExistente = $registroService->getById($id);
if (!$registroExistente) {
    header('Location: admin.php?erro=' . urlencode('Registro não encontrado.'));
    exit;
}

$dados = [
    'nome_cliente' => trim($_POST['nome_cliente'] ?? ''),
    'nome_sistema' => trim($_POST['nome_sistema'] ?? ''),
    'email' => trim($_POST['email'] ?? ''),
    'telefone' => trim($_POST['telefone'] ?? ''),
    'numero_pedido' => trim($_POST['numero_pedido'] ?? ''),
    'permanente' => isset($_POST['permanente']),
    'ativo' => isset($_POST['ativo']),
    'data_registro' => trim($_POST['data_registro'] ?? ''),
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
    header('Location: registro_form.php?id=' . urlencode($id) . '&erro=' . urlencode('Preencha os campos obrigatórios.'));
    exit;
}

$dataFim = $_POST['data_fim'] ?? '';
$dados['data_fim'] = $dataFim !== '' ? $dataFim : date('Y-m-d', strtotime('+1 year'));

try {
    $atualizado = $registroService->update($id, $dados);
} catch (\Throwable $exception) {
    header('Location: registro_form.php?id=' . urlencode($id) . '&erro=' . urlencode($exception->getMessage()));
    exit;
}

if (!$atualizado) {
    header('Location: registro_form.php?id=' . urlencode($id) . '&erro=' . urlencode('Não foi possível atualizar.'));
    exit;
}

header('Location: registro_form.php?id=' . urlencode($id) . '&msg=' . urlencode('Registro atualizado com sucesso.'));
exit;
