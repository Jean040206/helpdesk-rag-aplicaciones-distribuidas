<?php

declare(strict_types=1);

/**
 * Crea la base de datos aislada para la suite E2E (F3.4) si aún no existe.
 * Se usa la configuración de conexión local del proyecto (MySQL/MariaDB).
 */
$host = getenv('DB_HOST') ?: '127.0.0.1';
$puerto = getenv('DB_PORT') ?: '3306';
$usuario = getenv('DB_USERNAME') ?: 'root';
$clave = getenv('DB_PASSWORD') ?: '';
$nombre = getenv('E2E_DB_DATABASE') ?: 'helpdesk_rag_db_e2e';

if (! preg_match('/^[A-Za-z0-9_]+$/', $nombre)) {
    fwrite(STDERR, "Nombre de base E2E inválido: {$nombre}\n");
    exit(1);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$puerto};charset=utf8mb4",
        $usuario,
        $clave,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$nombre}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "Base de datos lista: {$nombre}\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo preparar la base E2E: '.$error->getMessage()."\n");
    exit(1);
}
