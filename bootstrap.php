<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';

date_default_timezone_set($config['timezone'] ?? 'America/Sao_Paulo');
mb_internal_encoding('UTF-8');

if (session_status() === PHP_SESSION_NONE) {
    session_name('registro_admin');
    session_start();
}

require_once __DIR__ . '/class_registro.php';

$registroService = new RegistroService($config['db_path'], $config['token']);

function require_login(): void
{
    if (empty($_SESSION['usuario'])) {
        header('Location: index.php');
        exit;
    }
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
