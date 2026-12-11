<?php
declare(strict_types=1);

namespace Majidi\Http;

use InvalidArgumentException;
use Majidi\Core\Auth;
use Majidi\Core\Database;
use Majidi\Core\View;
use Majidi\Domain\Games\GameRuntime;
use Majidi\Domain\Games\LearningAttempts;
use Majidi\Domain\Games\LearningCatalog;

final class LearningController
{
    public function event(string $gameId): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        $user = Auth::user();
        $game = Database::fetch("SELECT * FROM games WHERE id=? AND status='published'", [(int) $gameId]);
        if (!$user || !$game || !GameRuntime::allowed($game, $user)) {
            $this->json(['error' => 'دسترسی به تلاش مجاز نیست.'], 403);
            return;
        }
        try {
            $raw = file_get_contents('php://input', false, null, 0, 4097);
            if (strlen($raw) > 4096) {
                throw new InvalidArgumentException('رویداد بیش از حد طولانی است.');
            }
            $input = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            $exercise = $input['exercise'] ?? null;
            $type = $input['type'] ?? null;
            $options = LearningCatalog::exercises($game);
            if (!is_string($exercise) || !isset($options[$exercise]) || !is_string($type)) {
                throw new InvalidArgumentException('تمرین یا رویداد معتبر نیست.');
            }
            $attempts = new LearningAttempts();
            $id = $input['attempt'] ?? null;
            if ($id !== null && (!is_int($id) || $id < 1)) {
                throw new InvalidArgumentException('شناسهٔ تلاش معتبر نیست.');
            }
            $writer = $input['writer'] ?? '';
            if ($type !== 'start' && (!is_string($writer) || !preg_match('/^[a-f0-9]{48}$/D', $writer))) {
                throw new InvalidArgumentException('شناسهٔ نشست تلاش معتبر نیست.');
            }
            $row = $type === 'start'
                ? $attempts->start((int) $user['id'], (int) $game['id'], $exercise, $id)
                : $attempts->record((int) $user['id'], (int) $game['id'], $exercise, $id ?? 0, $writer, $type, $input, $options[$exercise]['results']);
            $this->json($row ?? ['error' => 'تلاش پیدا نشد.'], $row ? 200 : 404);
        } catch (InvalidArgumentException | \JsonException $error) {
            $this->json(['error' => $error instanceof \JsonException ? 'قالب رویداد معتبر نیست.' : $error->getMessage()], 422);
        }
    }

    private function json(array $data, int $status): void
    {
        http_response_code($status);
        header('Cache-Control: private, no-store');
        echo json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function dashboard(): void
    {
        $user = Auth::requireUser();
        $report = $this->report(false, (int) $user['id']);
        View::render('pages/dashboard', compact('user', 'report') + ['section' => 'progress', 'title' => 'پیشرفت من']);
    }

    public function admin(): void
    {
        Auth::requireRole(['admin', 'super_admin']);
        $report = $this->report(true);
        $games = Database::all('SELECT * FROM games ORDER BY title');
        View::render('pages/learning-admin', compact('report', 'games') + ['title' => 'گزارش پیشرفت یادگیری']);
    }

    private function report(bool $admin, ?int $user = null): array
    {
        $filters = $admin ? array_map(static fn ($value) => is_string($value) ? trim($value) : '', $_GET) : [];
        $clauses = [];
        $params = [];
        $userId = $user ?? (int) ($filters['user'] ?? 0);
        if ($userId > 0) {
            $clauses[] = 'a.user_id=?';
            $params[] = $userId;
        }
        if ((int) ($filters['game'] ?? 0) > 0) {
            $clauses[] = 'a.game_id=?';
            $params[] = (int) $filters['game'];
        }
        if (in_array($filters['collection'] ?? '', ['bank-tamrin-hamkaran', 'tamrin-farsi-aval'], true)) {
            $keys = LearningCatalog::exerciseKeys($filters['collection']);
            $clauses[] = '(g.package_key IS NULL AND a.exercise_key IN (' . implode(',', array_fill(0, count($keys), '?')) . '))';
            array_push($params, ...$keys);
        }
        if (($filters['collection'] ?? '') === 'uploaded') {
            $clauses[] = "g.learning_exercises IS NOT NULL AND a.exercise_key<>'game'";
        }
        if (preg_match('/^[a-z0-9:-]{1,100}$/D', $filters['exercise'] ?? '')) {
            $clauses[] = 'a.exercise_key=?';
            $params[] = $filters['exercise'];
        }
        foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $field => [$operator, $time]) {
            $value = $filters[$field] ?? '';
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
                $clauses[] = "a.last_activity_at $operator ?";
                $params[] = $value . $time;
            }
        }
        $where = $clauses ? ' WHERE ' . implode(' AND ', $clauses) : '';
        $join = ' FROM learning_attempts a JOIN games g ON g.id=a.game_id JOIN users u ON u.id=a.user_id';
        $grouping = $admin ? 'a.user_id,a.game_id,a.exercise_key' : 'a.game_id,a.exercise_key';
        $page = max(1, min(100000, (int) ($_GET['page'] ?? 1)));
        $offset = ($page - 1) * 50;
        $inactive = date('Y-m-d H:i:s', time() - 90);
        $summaries = Database::all(
            "SELECT $grouping, COUNT(*) AS attempts, SUM(CASE WHEN a.completed_at IS NOT NULL THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN a.completed_at IS NULL AND (a.active_slot IS NULL OR a.last_activity_at < ?) THEN 1 ELSE 0 END) AS incomplete,
                MAX(a.last_activity_at) AS latest, MAX(a.id) AS latest_id $join $where
             GROUP BY $grouping ORDER BY latest DESC, latest_id DESC LIMIT 51 OFFSET $offset",
            [$inactive, ...$params]
        );
        $latestIds = array_values(array_column(array_slice($summaries, 0, 50), 'latest_id'));
        $fields = 'a.*,g.title AS title,g.entry_path,g.package_key,g.reports_results,g.learning_exercises,u.name AS user_name';
        $latest = $latestIds ? array_column(Database::all(
            "SELECT $fields $join WHERE a.id IN (" . implode(',', array_fill(0, count($latestIds), '?')) . ')',
            $latestIds
        ), null, 'id') : [];
        $details = $admin ? Database::all(
            "SELECT $fields $join $where ORDER BY a.last_activity_at DESC, a.id DESC LIMIT 51 OFFSET $offset",
            $params
        ) : [];
        return compact('summaries', 'latest', 'details', 'filters', 'page', 'admin');
    }
}
