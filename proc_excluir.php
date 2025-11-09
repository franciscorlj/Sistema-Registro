<?php
require __DIR__ . '/bootstrap.php';
require_login();

$ids = $_POST['ids'] ?? [];
$quantidade = $registroService->delete(is_array($ids) ? $ids : []);
if ($quantidade > 0) {
    header('Location: admin.php?msg=' . urlencode('Exclusão concluída.'));
    exit;
}
header('Location: admin.php?erro=' . urlencode('Nenhum registro foi excluído.'));
exit;
