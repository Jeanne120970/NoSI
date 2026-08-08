<?php

namespace Nosim\Config;

use PDO;
use PDOException;

/**
 * Conexión a MySQL bajo patrón Singleton, usando la extensión PDO
 * que viene integrada en PHP (no requiere instalar nada extra, a
 * diferencia del driver de MongoDB) — por eso funciona en hosting
 * compartido como InfinityFree, donde no se pueden agregar extensiones.
 */
class DatabaseConnection
{
    private static ?DatabaseConnection $instance = null;
    private PDO $pdo;

    private function __construct()
    {
        $host = $_ENV['MYSQL_HOST'] ?? 'localhost';
        $port = $_ENV['MYSQL_PORT'] ?? '3306';
        $dbName = $_ENV['MYSQL_DB'] ?? 'nosim_db';
        $usuario = $_ENV['MYSQL_USER'] ?? 'root';
        $password = $_ENV['MYSQL_PASS'] ?? '';

        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";

        try {
            $this->pdo = new PDO($dsn, $usuario, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            // Se relanza tal cual: SaludController y el manejador global de
            // errores fatales se encargan de convertirlo en un JSON legible.
            throw $e;
        }
    }

    public static function getInstance(): DatabaseConnection
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getPDO(): PDO
    {
        return $this->pdo;
    }

    private function __clone() {}
    public function __wakeup()
    {
        throw new \Exception("No se puede deserializar un Singleton.");
    }
}
