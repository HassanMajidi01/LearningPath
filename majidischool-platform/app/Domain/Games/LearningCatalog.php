<?php
declare(strict_types=1);

namespace Majidi\Domain\Games;

final class LearningCatalog
{
    public static function collection(array $game): ?string
    {
        if (!empty($game['package_key'])) {
            return null;
        }
        $folder = explode('/', GameRuntime::legacyPath((string) $game['entry_path']), 2)[0];
        return array_key_exists($folder, self::catalog()) ? $folder : null;
    }

    public static function exercises(array $game): array
    {
        if (!empty($game['learning_exercises'])) {
            return json_decode($game['learning_exercises'], true, 8, JSON_THROW_ON_ERROR);
        }
        return self::catalog()[self::collection($game)] ?? [
            'game' => ['title' => $game['title'], 'results' => (bool) ($game['reports_results'] ?? false)
                || (empty($game['package_key']) && GameRuntime::legacyPath($game['entry_path']) === 'age-of-persia/index.html')],
        ];
    }

    public static function existingExercise(string $key): ?array
    {
        foreach (self::catalog() as $collection) {
            if (isset($collection[$key])) {
                return $collection[$key];
            }
        }
        return null;
    }

    public static function exerciseKeys(string $collection): array
    {
        return array_keys(self::catalog()[$collection] ?? []);
    }

    private static function catalog(): array
    {
        static $catalog;
        return $catalog ??= json_decode(file_get_contents(__DIR__ . '/exercises.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
