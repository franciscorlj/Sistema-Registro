<?php
require __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

$rawAction = $_GET['action'] ?? $_POST['action'] ?? '';
$acao = is_string($rawAction) ? strtolower(trim($rawAction)) : '';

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

$obterParametro = static function (string $nome) use ($payload) {
    if (is_array($payload) && array_key_exists($nome, $payload)) {
        return $payload[$nome];
    }
    if (array_key_exists($nome, $_POST)) {
        return $_POST[$nome];
    }
    if (array_key_exists($nome, $_GET)) {
        return $_GET[$nome];
    }
    return null;
};

switch ($acao) {
    case 'get_registro':
        $chave = (string) ($obterParametro('chave') ?? '');
        $chave = trim($chave);
        if ($chave === '') {
            echo json_encode(['erro' => 'Informe a chave final.'], $jsonFlags);
            exit;
        }

        $detalhes = $registroService->getDetalhesFromChave($chave);
        if ($detalhes === null || empty($detalhes['id'])) {
            echo json_encode(['erro' => 'Chave inválida.'], $jsonFlags);
            exit;
        }

        $registro = $registroService->getById($detalhes['id']);
        if ($registro === null) {
            echo json_encode(['erro' => 'Registro não encontrado.'], $jsonFlags);
            exit;
        }

        $permanente = isset($registro['permanente']) ? (int) $registro['permanente'] : 0;
        $dataFim = $registro['data_fim'] ?? null;
        $vigente = 1;

        if ($permanente === 0 && $dataFim !== null) {
            try {
                $timezone = new \DateTimeZone(date_default_timezone_get());
                $hoje = new \DateTimeImmutable('today', $timezone);
                $fim = \DateTimeImmutable::createFromFormat('Y-m-d', $dataFim, $timezone);
                if ($fim instanceof \DateTimeImmutable && $fim < $hoje) {
                    $vigente = 0;
                }
            } catch (\Throwable $throwable) {
                $vigente = 1;
            }
        }

        echo json_encode([
            'nome' => $registro['nome_cliente'] ?? null,
            'email' => $registro['email'] ?? null,
            'telefone' => $registro['telefone'] ?? null,
            'data_registro' => $registro['data_registro'] ?? null,
            'permanente' => $permanente,
            'datafim' => $dataFim,
            'nome_sistema' => $registro['nome_sistema'] ?? null,
            'ativa' => isset($registro['ativo']) ? (int) $registro['ativo'] : 0,
            'vigente' => $vigente,
        ], $jsonFlags);
        exit;

    case 'inserir_registro':
        $tokenBruto = $obterParametro('token');
        $token = is_string($tokenBruto) ? trim($tokenBruto) : '';
        if ($token === '') {
            echo json_encode(['status' => 'Erro: Token obrigatório.'], $jsonFlags);
            exit;
        }

        $dadosRegistro = [
            'nome_sistema' => $obterParametro('nome_sistema'),
            'email' => $obterParametro('email'),
            'nome_cliente' => $obterParametro('nome'),
            'telefone' => $obterParametro('telefone'),
            'permanente' => $obterParametro('permanente'),
            'data_registro' => $obterParametro('data_registro'),
            'data_fim' => $obterParametro('datafim') ?? $obterParametro('data_fim'),
        ];

        $resultado = $registroService->registrar($token, $dadosRegistro);
        if (isset($resultado['erro'])) {
            echo json_encode(['status' => 'Erro: ' . $resultado['erro']], $jsonFlags);
            exit;
        }

        echo json_encode(['status' => 'Sucesso'], $jsonFlags);
        exit;

    default:
        echo json_encode(['erro' => 'Ação desconhecida.'], $jsonFlags);
        exit;
}
