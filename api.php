<?php
require __DIR__ . '/bootstrap.php';
require_login();

$baseDir = dirname($_SERVER['PHP_SELF']);
$baseUrl = rtrim(str_replace('\\', '/', $baseDir), '/');
$endpointUrl = $baseUrl . '/api_endpoint.php';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>API de Licenças</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">API de Licenças Banana Software</h1>
        <a class="btn btn-secondary" href="admin.php">Voltar</a>
    </div>

    <div class="alert alert-primary" role="alert">
        <strong>Endpoint base:</strong> <code><?php echo h($endpointUrl); ?></code>
        <div class="small mt-2 mb-0">Todas as chamadas usam este arquivo com o parâmetro <code>action</code>.</div>
    </div>

    <section class="mb-4">
        <h2 class="h5">Como funciona</h2>
        <ol class="mb-3">
            <li>Monte a URL: <code><?php echo h($endpointUrl); ?>?action=NOME_DA_ACAO&amp;...</code></li>
            <li>Envie os parâmetros exigidos (GET, POST tradicional ou JSON).</li>
            <li>Leia a resposta JSON. Você receberá os campos solicitados ou uma mensagem de erro.</li>
        </ol>
        <p class="mb-1"><strong>Token</strong>: obrigatório apenas para <code>inserir_registro</code>. Use o valor definido em <code>config.php</code>.</p>
        <p class="mb-0"><strong>Formato das respostas</strong>:
            <code>get_registro</code> retorna os dados completos do cliente ou <code>{"erro": "mensagem"}</code>.
            <code>inserir_registro</code> retorna sempre <code>{"status": "Sucesso"}</code> ou <code>{"status": "Erro: ..."}</code>.
        </p>
    </section>

    <section class="mb-4">
        <h2 class="h5">Ações disponíveis</h2>
        <p class="text-muted">Clique para ver parâmetros, exemplos prontos de URL e respostas.</p>

        <details class="mb-3" open>
            <summary class="h6 mb-0">1. Validar registro (público)</summary>
            <div class="mt-3">
                <p><strong>Action:</strong> <code>get_registro</code></p>
                <p><strong>Parâmetros:</strong> apenas <code>chave</code> com a chave-final completa. Não é necessário enviar token.</p>
                <p><strong>Exemplo (GET):</strong></p>
<pre><code><?php echo h($endpointUrl); ?>?action=get_registro&amp;chave=ABC123DEF456GHI-CADEIA...</code></pre>
                <p><strong>Resposta (sucesso):</strong></p>
<pre><code>{
  "nome": "Cliente de Exemplo",
  "email": "cliente@exemplo.com",
  "telefone": "",
  "data_registro": "2025-11-09 14:32:00",
  "permanente": 0,
  "datafim": "2026-11-09",
  "nome_sistema": "file_splitter",
  "ativa": 1,
  "vigente": 1
}</code></pre>
                <p><strong>Resposta (expirada):</strong> igual ao sucesso, porém <code>vigente</code> = 0 quando <code>permanente</code> = 0 e <code>datafim</code> é anterior ao dia atual.</p>
                <p><strong>Erros possíveis:</strong> <code>{"erro": "Chave inválida."}</code>, <code>{"erro": "Registro não encontrado."}</code>.</p>
            </div>
        </details>

        <details class="mb-3">
            <summary class="h6 mb-0">2. Inserir registro (privado)</summary>
            <div class="mt-3">
                <p><strong>Action:</strong> <code>inserir_registro</code></p>
                <p>Requer o token configurado em <code>config.php</code>. Aceita requisições GET, POST (form-data) ou JSON.</p>
                <p><strong>Parâmetros obrigatórios:</strong> <code>token</code>, <code>nome_sistema</code> (já cadastrado em “Sistemas”), <code>email</code>.</p>
                <p><strong>Parâmetros opcionais:</strong> <code>nome</code>, <code>telefone</code>, <code>permanente</code> (0 ou 1), <code>data_registro</code> (<code>AAAA-MM-DD HH:ii[:ss]</code>), <code>datafim</code> (<code>AAAA-MM-DD</code>).</p>
                <p><strong>Exemplo (POST JSON):</strong></p>
<pre><code>{
  "action": "inserir_registro",
  "token": "SEU_TOKEN",
  "nome_sistema": "file_splitter",
  "email": "cliente@exemplo.com",
  "nome": "Cliente Teste",
  "permanente": 0,
  "data_registro": "2025-11-09 14:32",
  "datafim": "2026-11-09"
}</code></pre>
                <p><strong>Resposta:</strong> <code>{"status": "Sucesso"}</code> ou <code>{"status": "Erro: mensagem"}</code>.</p>
            </div>
        </details>
    </section>

    <section class="mb-4">
        <h2 class="h5">Erros comuns</h2>
        <ul>
            <li><code>{"erro": "Chave inválida."}</code> — formato incorreto ou chave adulterada.</li>
            <li><code>{"erro": "Registro não encontrado."}</code> — a chave é válida, porém não está cadastrada.</li>
            <li><code>{"status": "Erro: Token obrigatório."}</code> — enviado para <code>inserir_registro</code> sem token.</li>
            <li><code>{"status": "Erro: mensagem"}</code> — problemas de validação ao inserir (campos ausentes, sistema inexistente, etc.).</li>
        </ul>
    </section>

    <section>
        <h2 class="h5">Integração direta via PHP (opcional)</h2>
        <p class="mb-2">Se precisar das mesmas conversões dentro do seu código PHP (fora de HTTP), use os métodos a seguir:</p>
<pre><code>require 'class_registro.php';
$config = require 'config.php';
$registro = new RegistroService($config['db_path'], $config['token']);

$idu = $registro->getIdFromChave($chaveFinal);             // IDU ou null
$dados = $registro->consultar($config['token'], $idu);      // Dados completos da licença
$data = $registro->getDataRegistroFromChave($chaveFinal);   // 'Y-m-d H:i:s' ou null
$detalhes = $registro->getDetalhesFromChave($chaveFinal);   // ['id', 'data_registro', 'data_fim', 'permanente']</code></pre>
    <p class="mb-0">Esses métodos seguem a mesma regra da API: se a chave for inválida, retornam <code>null</code> ou um array com <code>erro</code>.</p>
    </section>
</div>
</body>
</html>

