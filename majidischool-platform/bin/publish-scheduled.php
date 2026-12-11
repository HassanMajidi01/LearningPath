<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Majidi\Core\Database;

$count = Database::execute("UPDATE posts SET status = 'published', published_at = scheduled_at, updated_at = ? WHERE status = 'scheduled' AND scheduled_at IS NOT NULL AND scheduled_at <= ?", [now(), now()]);
echo "Published {$count} scheduled posts.\n";

