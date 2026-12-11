<?php
// config/database.php
// Conexión segura a MariaDB/MySQL mediante PDO con manejo de excepciones

declare(strict_types=1);

define('DB_HOST', getenv('KOTO_DB_HOST') ?: '127.0.0.1');    // <---Esta es la conexión de la bd pero en su versión local, no se subió el database.php de la demostración cloud ya que contiene credenciales sensibles. -Bryan R.
define('DB_NAME', getenv('KOTO_DB_NAME') ?: 'kotoduo_taller');
define('DB_USER', getenv('KOTO_DB_USER') ?: 'root');
define('DB_PASS', getenv('KOTO_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

function getPDO(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // Consultas preparadas reales en el motor
        ];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }
    return $pdo;
}
