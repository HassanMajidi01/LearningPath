<?php
declare(strict_types=1);

use Majidi\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
if (count($argv) > 2 || (isset($argv[1]) && !preg_match('/^--user=[1-9][0-9]*$/D', $argv[1]))) {
    fwrite(STDERR, "Usage: php bin/purge-learning-attempts.php [--user=USER_ID]\n");
    exit(2);
}

require dirname(__DIR__) . '/app/bootstrap.php';

if (isset($argv[1])) {
    $count = Database::execute('DELETE FROM learning_attempts WHERE user_id=?', [(int) substr($argv[1], 7)]);
} else {
    $cutoff = (new DateTimeImmutable('now'))->modify('-365 days')->format('Y-m-d H:i:s');
    $count = Database::execute('DELETE FROM learning_attempts WHERE last_activity_at<?', [$cutoff]);
}
echo "Removed $count learning attempts.\n";
