<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
loadEnv(dirname(__DIR__) . '/.env');

function db(): PDO
{
    static $pdo = null;
    if($pdo instanceof PDO) {
        return $pdo;
    }
    
    $host = trim((string) ($_ENV['DB_HOST'] ?? ''));
    $port = trim((string) ($_ENV['DB_PORT'] ?? '3306'));
    $name = trim((string) ($_ENV['DB_NAME'] ?? ''));
    $user = trim((string) ($_ENV['DB_USER'] ?? ''));
    $pass = (string) ($_ENV['DB_PASSWORD'] ?? '');
    $sslCa = trim((string) ($_ENV['DB_SSL_CA'] ?? ''));
    
    if($host === '' || $name === '' || $user === ''){
        throw new RuntimeException('Mankajo DB nastavitve v datoteki .env .');
    }
    
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    
    if($sslCa !== ''){
        $sslCaAttr = PHP_VERSION_ID >= 80500
                ? \Pdo\Mysql::ATTR_SSL_CA
                : PDO::MYSQL_ATTR_SSL_CA;
        $options[$sslCaAttr] = $sslCa;
    } elseif (str_ends_with(strtolower($host), '.db.enzonic.com')) {
        // Enzonic zahteva TLS. Nastavitev Å¡ifer ga vklopi tudi brez lastne datoteke CA.
        $sslCipherAttr = PHP_VERSION_ID >= 80500
            ? \Pdo\Mysql::ATTR_SSL_CIPHER
            : PDO::MYSQL_ATTR_SSL_CIPHER;
        $sslVerifyAttr = PHP_VERSION_ID >= 80500
            ? \Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT
            : PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT;
        $options[$sslCipherAttr] = 'DEFAULT';
        $options[$sslVerifyAttr] = true;
    }
    $pdo = new PDO($dsn, $user, $pass, $options);
    return $pdo;
}