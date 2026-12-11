<?php
declare(strict_types=1);

use Majidi\Core\Auth;
use Majidi\Domain\Games\GameRuntime;
use Majidi\Domain\MediaLibrary;
use Majidi\Http\GameAdmin;

$gameAdmin = new GameAdmin();
$router->get('/admin/games', [$gameAdmin, 'form']);
$router->post('/admin/games', [$gameAdmin, 'save'], false);
$router->get('/game-fonts/{name}', [GameRuntime::class, 'serveFont']);
$router->get('/game-runtime/{id}/{access}/{path...}', [GameRuntime::class, 'serve']);

$router->get('/admin/media/search', static function (): void {
    Auth::requireRole(['super_admin', 'admin', 'editor']);
    $query = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 255) : '';
    $assets = array_map(static fn (array $item): array => [
        'id' => $item['id'], 'name' => $item['original_name'], 'alt' => $item['alt_text'],
        'src' => url('/uploads/' . $item['path']),
    ], (new MediaLibrary())->all($query));
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store');
    echo json_encode($assets, JSON_THROW_ON_ERROR);
});

$router->post('/admin/media/upload', static function (): void {
    $actor = Auth::requireRole(['super_admin', 'admin', 'editor']);
    header('Content-Type: application/json; charset=UTF-8');
    try {
        $image = (new MediaLibrary())->upload((int) $actor['id'], $_FILES['image_upload'] ?? [], (string) ($_POST['image_alt'] ?? ''));
        echo json_encode(['id' => $image['id'], 'name' => $image['original_name'], 'src' => url('/uploads/' . $image['path'])], JSON_THROW_ON_ERROR);
    } catch (RuntimeException $error) {
        http_response_code(422);
        echo json_encode(['error' => $error instanceof PDOException ? 'ثبت رسانه انجام نشد.' : $error->getMessage()], JSON_THROW_ON_ERROR);
    }
});
