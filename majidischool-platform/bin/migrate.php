<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Majidi\Core\Config;
use Majidi\Core\Database;

$driver = Config::get('DB_DRIVER', 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
$files = glob(BASE_PATH . '/database/migrations/*.' . $driver . '.sql') ?: [];
sort($files, SORT_NATURAL);
foreach ($files as $file) {
    $name = basename($file);
    $applied = false;
    try {
        $applied = Database::fetch('SELECT id FROM migrations WHERE migration = ?', [$name]) !== null;
    } catch (Throwable) {
        // The first migration creates the migrations table.
    }
    if ($applied) {
        continue;
    }
    $sql = file_get_contents($file);
    if ($sql === false) {
        throw new RuntimeException('Migration file not found: ' . $name);
    }
    if (str_starts_with($name, '005_learning_workflow.')) {
        require __DIR__ . '/migrate-learning-columns.php';
    }
    Database::pdo()->exec($sql);
    Database::execute('INSERT INTO migrations (migration, applied_at) VALUES (?, ?)', [$name, date('Y-m-d H:i:s')]);
    echo "Applied {$name}\n";
}
echo "Migration complete ({$driver}).\n";

