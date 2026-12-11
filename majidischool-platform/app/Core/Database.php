<?php
declare(strict_types=1);

namespace Majidi\Core;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $driver = Config::get('DB_DRIVER', 'mysql');
        if ($driver === 'sqlite') {
            $path = (string) Config::get('DB_DATABASE', 'storage/majidischool.sqlite');
            if (!preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/)/', $path)) {
                $path = BASE_PATH . '/' . ltrim($path, '/');
            }
            if (!is_file($path) && !is_dir(dirname($path))) {
                mkdir(dirname($path), 0750, true);
            }
            $dsn = 'sqlite:' . $path;
            self::$pdo = new PDO($dsn);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        } else {
            $host = Config::get('DB_HOST', '127.0.0.1');
            $port = Config::get('DB_PORT', '3306');
            $name = Config::get('DB_NAME', 'majidischool');
            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
            self::$pdo = new PDO($dsn, Config::get('DB_USER', ''), Config::get('DB_PASSWORD', ''));
        }

        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        return self::$pdo;
    }

    public static function pdo(): PDO
    {
        return self::$pdo ?? throw new RuntimeException('Database is not connected.');
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $statement = self::pdo()->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public static function all(string $sql, array $params = []): array
    {
        $statement = self::pdo()->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public static function execute(string $sql, array $params = []): int
    {
        $statement = self::pdo()->prepare($sql);
        $statement->execute($params);
        return $statement->rowCount();
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}

