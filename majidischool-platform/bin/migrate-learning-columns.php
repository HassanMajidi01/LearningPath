<?php
declare(strict_types=1);

use Majidi\Core\Database;

// The live export already has some of these columns. Preserve their values and types.
$learningColumns = [
    'games' => [
        'designer_name' => 'VARCHAR(190)',
        'topic' => 'VARCHAR(120)',
        'activity_type' => 'VARCHAR(40)',
        'published_at' => 'DATETIME',
        'cover_alt' => 'VARCHAR(500)',
        'package_key' => 'VARCHAR(48)',
        'reports_results' => 'INTEGER NOT NULL DEFAULT 0',
    ],
    'posts' => [
        'featured_image_alt' => 'VARCHAR(500)',
    ],
    'products' => [
        'cover_alt' => 'VARCHAR(500)',
    ],
];
foreach ($learningColumns as $table => $definitions) {
    $existing = Database::all($driver === 'sqlite' ? "PRAGMA table_info($table)" : "SHOW COLUMNS FROM $table");
    $names = array_column($existing, $driver === 'sqlite' ? 'name' : 'Field');
    foreach ($definitions as $column => $type) {
        if (!in_array($column, $names, true)) {
            Database::pdo()->exec("ALTER TABLE $table ADD COLUMN $column $type");
        }
    }
}
