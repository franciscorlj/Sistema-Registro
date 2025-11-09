<?php
require __DIR__ . '/bootstrap.php';
require_login();

$backupDir = __DIR__ . '/backup';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0777, true);
}

$msg = null;
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';
    if ($acao === 'criar') {
        $destino = $backupDir . '/backup-' . date('Ymd-His') . '.sqlite';
        unset($registroService);
        if (!is_file($config['db_path'])) {
            $erro = 'Banco de dados não encontrado para backup.';
        } elseif (!@copy($config['db_path'], $destino)) {
            $erro = 'Falha ao criar backup.';
        } else {
            $msg = 'Backup criado com sucesso.';
        }
    } elseif ($acao === 'excluir') {
        $arquivos = $_POST['arquivos'] ?? [];
        if (!is_array($arquivos) || $arquivos === []) {
            $erro = 'Nenhum backup selecionado.';
        } else {
            $contagem = 0;
            foreach ($arquivos as $arquivo) {
                $nome = basename($arquivo);
                $caminho = $backupDir . '/' . $nome;
                if (is_file($caminho) && @unlink($caminho)) {
                    $contagem++;
                }
            }
            $msg = $contagem > 0 ? 'Backup(s) excluído(s) com sucesso.' : 'Nenhum arquivo foi excluído.';
        }
    } elseif ($acao === 'restaurar') {
        $arquivo = basename($_POST['arquivo'] ?? '');
        $origem = $backupDir . '/' . $arquivo;
        if (!is_file($origem)) {
            $erro = 'Backup informado não existe.';
        } else {
            unset($registroService);
            if (!@copy($origem, $config['db_path'])) {
                $erro = 'Falha ao restaurar o banco de dados.';
            } else {
                $msg = 'Banco restaurado com sucesso.';
            }
        }
    }
    $parametros = [];
    if ($msg) {
        $parametros['msg'] = $msg;
    }
    if ($erro) {
        $parametros['erro'] = $erro;
    }
    header('Location: backup.php' . ($parametros ? '?' . http_build_query($parametros) : ''));
    exit;
}

$msg = $_GET['msg'] ?? null;
$erro = $_GET['erro'] ?? null;

$lista = glob($backupDir . '/*.sqlite') ?: [];
usort($lista, static fn($a, $b) => filemtime($b) <=> filemtime($a));
?><!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Backups</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Gestão de Backups</h1>
        <a class="btn btn-secondary" href="admin.php">Voltar</a>
    </div>
    <?php if ($msg): ?>
        <div class="alert alert-success"><?php echo h($msg); ?></div>
    <?php endif; ?>
    <?php if ($erro): ?>
        <div class="alert alert-danger"><?php echo h($erro); ?></div>
    <?php endif; ?>
    <form method="post" class="mb-4">
        <input type="hidden" name="acao" value="criar">
        <button class="btn btn-primary" type="submit">Criar Backup Agora</button>
    </form>
    <form method="post" onsubmit="return confirmarExclusao();">
        <input type="hidden" name="acao" value="excluir">
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="selecionar"></th>
                        <th>Arquivo</th>
                        <th>Data</th>
                        <th>Tamanho</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($lista === []): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted">Nenhum backup disponível.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($lista as $arquivo): $nome = basename($arquivo); ?>
                        <tr>
                            <td><input type="checkbox" class="checkbox-backup" name="arquivos[]" value="<?php echo h($nome); ?>"></td>
                            <td><?php echo h($nome); ?></td>
                            <td><?php echo date('d/m/Y H:i:s', filemtime($arquivo)); ?></td>
                            <td><?php echo number_format(filesize($arquivo) / 1024, 2, ',', '.') . ' KB'; ?></td>
                            <td>
                                <button
                                    class="btn btn-sm btn-outline-primary"
                                    type="button"
                                    data-arquivo="<?php echo h($nome); ?>"
                                    onclick="restaurarSelecionado(this);"
                                >Restaurar</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <button class="btn btn-danger" type="submit">Excluir Selecionados</button>
    </form>
</div>
<form method="post" id="formRestaurar" class="d-none">
    <input type="hidden" name="acao" value="restaurar">
    <input type="hidden" name="arquivo" id="arquivoRestaurar">
</form>
<script>
const selecionar = document.getElementById('selecionar');
if (selecionar) {
    selecionar.addEventListener('change', function () {
        document.querySelectorAll('.checkbox-backup').forEach(function (cb) {
            cb.checked = selecionar.checked;
        });
    });
}
function confirmarExclusao() {
    const marcado = Array.from(document.querySelectorAll('.checkbox-backup')).some(cb => cb.checked);
    if (!marcado) {
        alert('Selecione ao menos um backup para excluir.');
        return false;
    }
    return confirm('Deseja excluir os backups selecionados?');
}
function restaurarSelecionado(botao) {
    const arquivo = botao.getAttribute('data-arquivo');
    if (!arquivo) {
        return;
    }
    if (!confirm('Restaurar este backup irá substituir o banco de dados atual. Deseja continuar?')) {
        return;
    }
    const campoArquivo = document.getElementById('arquivoRestaurar');
    const formRestaurar = document.getElementById('formRestaurar');
    if (!campoArquivo || !formRestaurar) {
        return;
    }
    campoArquivo.value = arquivo;
    formRestaurar.submit();
}
</script>
</body>
</html>
