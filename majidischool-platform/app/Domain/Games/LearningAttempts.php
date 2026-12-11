<?php
declare(strict_types=1);

namespace Majidi\Domain\Games;

use InvalidArgumentException;
use Majidi\Core\Database;
use PDO;

final class LearningAttempts
{
    public function start(int $user, int $game, string $exercise, ?int $restart): array
    {
        return Database::transaction(function () use ($user, $game, $exercise, $restart): array {
            $identity = [$user, $game, $exercise];
            if ($restart) {
                Database::execute(
                    'UPDATE learning_attempts SET active_slot=NULL WHERE user_id=? AND game_id=? AND exercise_key=? AND active_slot=1 AND id=?',
                    [...$identity, $restart]
                );
            }

            $sqlite = Database::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
            $writer = bin2hex(random_bytes(24));
            $insert = 'INSERT INTO learning_attempts (user_id,game_id,exercise_key,started_at,last_activity_at,writer_token) VALUES (?,?,?,?,?,?)';
            $insert .= $sqlite
                ? ' ON CONFLICT (user_id,game_id,exercise_key,active_slot) DO UPDATE SET writer_token=excluded.writer_token'
                : ' ON DUPLICATE KEY UPDATE writer_token=VALUES(writer_token)';
            Database::execute($insert, [...$identity, now(), now(), $writer]);
            return Database::fetch(
                'SELECT id,event_sequence,completed_at,writer_token FROM learning_attempts WHERE user_id=? AND game_id=? AND exercise_key=? AND active_slot=1',
                $identity
            );
        });
    }

    public function record(int $user, int $game, string $exercise, int $id, string $writer, string $type, array $input, bool $results): ?array
    {
        $identity = [$id, $user, $game, $exercise, $writer];
        $match = 'id=? AND user_id=? AND game_id=? AND exercise_key=? AND writer_token=?';
        $row = Database::fetch("SELECT * FROM learning_attempts WHERE $match", $identity);
        if (!$row) {
            return null;
        }
        if ($row['completed_at'] !== null || !$row['active_slot']) {
            return array_intersect_key($row, array_flip(['id', 'event_sequence', 'completed_at']));
        }
        $now = now();
        $delta = time() - strtotime($row['last_activity_at']);
        if ($type === 'heartbeat') {
            if ($delta >= 15) {
                Database::execute(
                    "UPDATE learning_attempts SET last_activity_at=?,activity_seconds=activity_seconds+?
                     WHERE $match AND active_slot=1 AND completed_at IS NULL AND last_activity_at=?",
                    [$now, $delta <= 35 ? $delta : 0, ...$identity, $row['last_activity_at']]
                );
            }
        } elseif (in_array($type, ['progress', 'complete'], true) && $results) {
            $seq = self::number($input, 'sequence', 1, 1000000);
            if ($seq === null) {
                throw new InvalidArgumentException('شمارهٔ رویداد معتبر نیست.');
            }
            $correct = self::number($input, 'correct', 0, 100000);
            $incorrect = self::number($input, 'incorrect', 0, 100000);
            $score = self::number($input, 'score', -1000000, 1000000);
            $progress = self::number($input, 'progress', 0, 100);
            $result = $input['result'] ?? null;
            $milestone = $input['milestone'] ?? null;
            if (($result !== null && !in_array($result, ['passed', 'failed', 'finished'], true))
                || ($milestone !== null && (!is_string($milestone) || !preg_match('/^[\p{L}\p{M}\p{N} _.-]{1,100}$/uD', $milestone)))) {
                throw new InvalidArgumentException('نتیجه یا مرحلهٔ گزارش‌شده معتبر نیست.');
            }
            Database::execute(
                "UPDATE learning_attempts SET event_sequence=?, correct_count=COALESCE(?,correct_count),
                 incorrect_count=COALESCE(?,incorrect_count), score=COALESCE(?,score), progress=COALESCE(?,progress),
                 result_code=COALESCE(?,result_code), milestone=COALESCE(?,milestone), completed_at=?,
                 activity_seconds=activity_seconds+CASE WHEN last_activity_at=? THEN ? ELSE 0 END,
                 last_activity_at=CASE WHEN last_activity_at<? THEN ? ELSE last_activity_at END
                 WHERE $match AND active_slot=1 AND completed_at IS NULL AND event_sequence<?",
                [$seq, $correct, $incorrect, $score, $progress, $result, $milestone, $type === 'complete' ? $now : null,
                 $row['last_activity_at'], $delta >= 0 && $delta <= 35 ? $delta : 0, $now, $now, ...$identity, $seq]
            );
        } else {
            throw new InvalidArgumentException('این بازی از ثبت نتیجه پشتیبانی نمی‌کند.');
        }
        return Database::fetch("SELECT id,event_sequence,completed_at FROM learning_attempts WHERE $match", $identity);
    }

    private static function number(array $input, string $key, int $min, int $max): ?int
    {
        $value = $input[$key] ?? null;
        if ($value !== null && (!is_int($value) || $value < $min || $value > $max)) {
            throw new InvalidArgumentException('مقدار عددی رویداد معتبر نیست.');
        }
        return $value;
    }
}
