<?php
require __DIR__ . '/bootstrap.php';
require_login();

$id = $_GET['id'] ?? '';
if ($id === '') {
    header('Location: admin.php?erro=' . urlencode('Identificador inválido.'));
    exit;
}

$registro = $registroService->getById($id);
if (!$registro) {
    header('Location: admin.php?erro=' . urlencode('Registro não encontrado.'));
    exit;
}

function formatarData(?string $data, bool $comHora = false): string
{
    if (!$data) {
        return '';
    }
    $timestamp = strtotime($data);
    if (!$timestamp) {
        return $data;
    }
    return $comHora ? date('d/m/Y H:i', $timestamp) : date('d/m/Y', $timestamp);
}

$nomeCliente = $registro['nome_cliente'] ?: 'cliente';
$linhas = [];
$linhas[] = 'Olá ' . $nomeCliente . ',';
$linhas[] = '';
$nomeSistemaMensagem = $registro['nome_amigavel'] ?? $registro['nome_sistema'];
$linhas[] = 'Seu registro do sistema ' . $nomeSistemaMensagem . ':';
$linhas[] = 'Data de registro: ' . formatarData($registro['data_registro'], true);

if (empty($registro['permanente']) && !empty($registro['data_fim'])) {
    $linhas[] = 'Data de expiração: ' . formatarData($registro['data_fim']);
}

$linhas[] = '';
$linhas[] = 'Chave: ' . $registro['chave_final'];
$linhas[] = '';
$linhas[] = 'Dados da compra:';

$dadosCompra = [
    'Nome' => $registro['nome_cliente'] ?? '',
    'E-mail' => $registro['email'] ?? '',
    'Telefone' => $registro['telefone'] ?? '',
    'Número do pedido' => $registro['numero_pedido'] ?? '',
];
foreach ($dadosCompra as $titulo => $valor) {
    if ($valor !== null && $valor !== '') {
        $linhas[] = $titulo . ': ' . $valor;
    }
}

if (end($linhas) !== '') {
    $linhas[] = '';
}

$linhas[] = 'Informações úteis:';
$linhas[] = '- A licença dá direito a atualizações até data final do registro ou 1 ano após a compra;';
$linhas[] = '- A licença é pessoal e intransferível';
$linhas[] = '- Para suporte, acesse www.bananasoftware.com.br/suporte';
$linhas[] = '- Catálogo de sistemas: www.bananasoftware.com.br';

$mensagem = implode("\n", $linhas);
?><!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mensagem do Registro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0">Mensagem para o Cliente</h1>
        <a class="btn btn-secondary" href="admin.php">Voltar</a>
    </div>
    <div class="mb-3">
        <div class="d-flex justify-content-between align-items-center">
            <label class="form-label mb-0" for="mensagem">Texto sugerido</label>
            <button class="btn btn-sm btn-outline-primary" type="button" id="copiarMensagem">Copiar</button>
        </div>
        <textarea class="form-control mt-2" id="mensagem" rows="15" readonly><?php echo h($mensagem); ?></textarea>
        <div class="form-text" id="statusCopia" aria-live="polite"></div>
    </div>
    <div class="mb-3">
        <p class="text-muted mb-1">Registro: <strong><?php echo h($registro['id']); ?></strong></p>
        <p class="text-muted mb-0">Chave final: <strong><?php echo h($registro['chave_final']); ?></strong></p>
    </div>
</div>
<script>
document.getElementById('copiarMensagem')?.addEventListener('click', function () {
    const textarea = document.getElementById('mensagem');
    const status = document.getElementById('statusCopia');
    if (!textarea) {
        return;
    }
    textarea.select();
    textarea.setSelectionRange(0, textarea.value.length);
    const texto = textarea.value;
    const fallback = function () {
        try {
            const sucesso = document.execCommand('copy');
            if (sucesso && status) {
                status.textContent = 'Copiado para a área de transferência.';
            }
        } catch (_) {
            if (status) {
                status.textContent = 'Não foi possível copiar automaticamente.';
            }
        }
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(texto).then(function () {
            if (status) {
                status.textContent = 'Copiado para a área de transferência.';
            }
        }).catch(function () {
            fallback();
        });
    } else {
        fallback();
    }
});
</script>
</body>
</html>
