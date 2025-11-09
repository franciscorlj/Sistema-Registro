<?php
require __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$metodo = $_SERVER['REQUEST_METHOD'];
$acao = $_GET['action'] ?? ($_POST['action'] ?? '');
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

$payload = null;
$entradaBruta = file_get_contents('php://input');
if ($entradaBruta !== false && $entradaBruta !== '') {
    $decodificado = json_decode($entradaBruta, true);
    if (is_array($decodificado)) {
        $payload = $decodificado;
    }
}

if ($acao === '') {
    echo json_encode(['erro' => 'Ação não informada.'], $jsonFlags);
    exit;
}

$token = $_GET['token'] ?? $_POST['token'] ?? ($payload['token'] ?? null);
if ($token === null) {
    echo json_encode(['erro' => 'Token obrigatório.'], $jsonFlags);
    exit;
}

switch ($acao) {
    case 'consultar':
        $idu = $_GET['idu'] ?? $_POST['idu'] ?? ($payload['idu'] ?? null);
        $chave = $_GET['chave'] ?? $_POST['chave'] ?? ($payload['chave'] ?? null);
        if (!$idu && $chave) {
            $idu = $chave;
        }
        if (!$idu) {
            echo json_encode(['erro' => 'Informe o identificador (idu ou chave).'], $jsonFlags);
            exit;
        }
        echo json_encode($registroService->consultar($token, $idu), $jsonFlags);
        break;

    case 'registrar':
        if ($metodo !== 'POST' && $metodo !== 'GET') {
            echo json_encode(['erro' => 'Use GET ou POST para registrar.'], $jsonFlags);
            exit;
        }
        if ($payload !== null) {
            $dados = $payload;
        } elseif ($metodo === 'POST') {
            $dados = $_POST;
        } else {
            $dados = $_GET;
        }
        if (is_array($dados)) {
            unset($dados['action'], $dados['token']);
        }
        echo json_encode($registroService->registrar($token, $dados), $jsonFlags);
        break;

    case 'chave_para_idu':
        $chaveConsulta = $_GET['chave'] ?? $_POST['chave'] ?? ($payload['chave'] ?? null);
        if ($chaveConsulta === null || trim((string) $chaveConsulta) === '') {
            echo json_encode(['erro' => 'Informe a chave completa.'], $jsonFlags);
            exit;
        }
        $idu = $registroService->getIdFromChave(trim((string) $chaveConsulta));
        if ($idu === null) {
            echo json_encode(['erro' => 'Chave inválida.'], $jsonFlags);
            exit;
        }
        echo json_encode(['id' => $idu], $jsonFlags);
        break;

    case 'chave_para_data':
        $chaveConsulta = $_GET['chave'] ?? $_POST['chave'] ?? ($payload['chave'] ?? null);
        if ($chaveConsulta === null || trim((string) $chaveConsulta) === '') {
            echo json_encode(['erro' => 'Informe a chave completa.'], $jsonFlags);
            exit;
        }
        $data = $registroService->getDataRegistroFromChave(trim((string) $chaveConsulta));
        if ($data === null) {
            echo json_encode(['erro' => 'Chave inválida.'], $jsonFlags);
            exit;
        }
        echo json_encode(['data_registro' => $data], $jsonFlags);
        break;

    default:
        echo json_encode(['erro' => 'Ação desconhecida.'], $jsonFlags);
}
