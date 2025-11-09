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
            <li>Monte a URL: <code><?php echo h($endpointUrl); ?>?action=NOME_DA_ACAO&amp;token=SEU_TOKEN...</code></li>
            <li>Inclua os parâmetros específicos da ação (GET ou POST).</li>
            <li>Leia a resposta JSON. Em caso de erro, haverá um campo <code>erro</code> com a mensagem.</li>
        </ol>
        <p class="mb-1"><strong>Token</strong>: utilize o valor definido em <code>config.php</code>. Sem ele a API retorna <code>{"erro": "Token inválido."}</code>.</p>
        <p class="mb-0"><strong>Formato da resposta</strong>: JSON com campos de dados em caso de sucesso ou <code>{"erro": "mensagem"}</code> quando algo falha.</p>
    </section>

    <section class="mb-4">
        <h2 class="h5">Ações disponíveis</h2>
        <p class="text-muted">Clique para ver parâmetros, exemplos prontos de URL e respostas.</p>

        <details class="mb-3" open>
            <summary class="h6 mb-0">1. Consultar licença</summary>
            <div class="mt-3">
                <p><strong>Action:</strong> <code>consultar</code></p>
                <p><strong>Parâmetros obrigatórios:</strong></p>
                <ul>
                    <li><code>token</code> — credencial da API.</li>
                    <li><code>idu</code> — informe o identificador de 15 caracteres <em>ou</em> a chave completa. Você também pode mandar pelo parâmetro <code>chave</code>.</li>
                </ul>
                <p><strong>Exemplo (GET):</strong></p>
<pre><code><?php echo h($endpointUrl); ?>?action=consultar&amp;token=SEU_TOKEN&amp;idu=ABC123DEF456GHI</code></pre>
                <p><strong>Resposta com registro:</strong></p>
<pre><code>{
  "id": "ABC123DEF456GHI",
  "nome_cliente": "Nome",
  "nome_sistema": "file_splitter",
  "nome_amigavel": "File Splitter",
  "email": "cliente@exemplo.com",
  "telefone": "",
  "numero_pedido": "",
  "permanente": 0,
  "data_registro": "2025-11-09 14:32:00",
  "data_fim": null,
  "ativo": 1,
  "chave_final": "ABC123DEF456GHI-CADEIA..."
}</code></pre>
                <p><strong>Quando não encontra:</strong> <code>{"erro": "Registro não encontrado."}</code></p>
            </div>
        </details>

        <details class="mb-3">
            <summary class="h6 mb-0">2. Registrar licença</summary>
            <div class="mt-3">
                <p><strong>Action:</strong> <code>registrar</code></p>
                <p>Disponível por GET ou POST. Para POST você pode enviar JSON ou formulário tradicional.</p>
                <p><strong>Parâmetros obrigatórios:</strong> <code>token</code>, <code>nome_sistema</code> (deve existir em “Sistemas”), <code>email</code>.</p>
                <p><strong>Parâmetros opcionais:</strong> <code>nome_cliente</code>, <code>telefone</code>, <code>numero_pedido</code>, <code>permanente</code> (1 ou 0), <code>ativo</code> (1 ou 0), <code>data_registro</code> (formato <code>AAAA-MM-DD HH:ii[:ss]</code> ou <code>AAAA-MM-DDTHH:ii</code>), <code>data_fim</code> (formato <code>AAAA-MM-DD</code>).</p>
                <p><strong>Exemplo (GET simples):</strong></p>
<pre><code><?php echo h($endpointUrl); ?>?action=registrar&amp;token=SEU_TOKEN&amp;nome_sistema=file_splitter&amp;email=cliente@exemplo.com&amp;nome_cliente=Cliente</code></pre>
                <p><strong>Exemplo (POST JSON):</strong></p>
<pre><code>{
  "token": "SEU_TOKEN",
  "nome_sistema": "file_splitter",
  "email": "cliente@exemplo.com",
  "nome_cliente": "Cliente de Exemplo",
  "permanente": 0,
  "data_registro": "2025-11-09T14:32"
}</code></pre>
                <p><strong>Resposta:</strong></p>
<pre><code>{
  "chave_final": "ABC123DEF456GHI-CADEIA...",
  "id": "ABC123DEF456GHI",
  "data_registro": "2025-11-09 14:32:00",
  "nome_sistema": "file_splitter",
  "nome_amigavel": "File Splitter"
}</code></pre>
                <p>Falhas retornam <code>{"erro": "mensagem"}</code>.</p>
            </div>
        </details>

        <details class="mb-3">
            <summary class="h6 mb-0">3. Obter IDU a partir da chave</summary>
            <div class="mt-3">
                <p><strong>Action:</strong> <code>chave_para_idu</code></p>
                <p><strong>Parâmetros:</strong> <code>token</code>, <code>chave</code> (chave final completa).</p>
                <p><strong>Exemplo (GET):</strong></p>
<pre><code><?php echo h($endpointUrl); ?>?action=chave_para_idu&amp;token=SEU_TOKEN&amp;chave=ABC123DEF456GHI-CADEIA</code></pre>
                <p><strong>Resposta:</strong> <code>{"id": "ABC123DEF456GHI"}</code></p>
                <p>Em caso de chave inválida: <code>{"erro": "Chave inválida."}</code></p>
            </div>
        </details>

        <details class="mb-3">
            <summary class="h6 mb-0">4. Obter data gravada na chave</summary>
            <div class="mt-3">
                <p><strong>Action:</strong> <code>chave_para_data</code></p>
                <p><strong>Parâmetros:</strong> <code>token</code>, <code>chave</code>.</p>
                <p><strong>Exemplo (GET):</strong></p>
<pre><code><?php echo h($endpointUrl); ?>?action=chave_para_data&amp;token=SEU_TOKEN&amp;chave=ABC123DEF456GHI-CADEIA</code></pre>
                <p><strong>Resposta:</strong> <code>{"data_registro": "2025-11-09 14:32:00"}</code></p>
            </div>
        </details>
    </section>

    <section class="mb-4">
        <h2 class="h5">Erros comuns</h2>
        <ul>
            <li><code>{"erro": "Token inválido."}</code> — confirme o parâmetro <code>token</code>.</li>
            <li><code>{"erro": "Informe o identificador (idu ou chave)."}</code> — faltou <code>idu</code> ou <code>chave</code> na consulta.</li>
            <li><code>{"erro": "Chave inválida."}</code> — a chave informada não bate com o padrão ou foi adulterada.</li>
            <li><code>{"erro": "Campos obrigatórios ausentes."}</code> — tente registrar uma licença sem os parâmetros mínimos.</li>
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
$data = $registro->getDataRegistroFromChave($chaveFinal);   // 'Y-m-d H:i:s' ou null</code></pre>
        <p class="mb-0">Esses métodos seguem a mesma regra da API: se a chave for inválida, retornam <code>null</code> ou um array com <code>erro</code>.</p>
    </section>
</div>
</body>
</html>

