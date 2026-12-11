<?php
declare(strict_types=1);

namespace Majidi\Domain\Seo;

use Majidi\Core\Auth;

final class StructuredData
{
    /** @return list<array<string,mixed>> */
    public static function game(array $game): array
    {
        $slug = (string) ($game['slug'] ?? '');
        $url = Auth::url('/games/' . $slug);
        $description = trim((string) ($game['description'] ?? ''));
        $resource = [
            '@context' => 'https://schema.org',
            '@type' => 'LearningResource',
            'name' => (string) ($game['title'] ?? ''),
            'description' => $description,
            'url' => $url,
            'inLanguage' => 'fa-IR',
            'isAccessibleForFree' => (string) ($game['access_type'] ?? 'free') === 'free',
            'learningResourceType' => self::activityLabel((string) ($game['activity_type'] ?? 'interactive_exercise')),
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'مدرسه مجازی مجیدی',
                'url' => Auth::url('/'),
                'logo' => ['@type' => 'ImageObject', 'url' => Auth::url('/assets/majidischool-mark.svg?v=2')],
            ],
        ];

        $grade = trim((string) ($game['grade'] ?? ''));
        if ($grade !== '') {
            $resource['educationalLevel'] = $grade;
        }
        $subject = trim((string) ($game['subject'] ?? ''));
        $topic = trim((string) ($game['topic'] ?? ''));
        if ($subject !== '' || $topic !== '') {
            $resource['about'] = implode(' — ', array_filter([$subject, $topic]));
        }
        $designer = trim((string) ($game['designer_name'] ?? ''));
        if ($designer !== '') {
            $resource['creator'] = ['@type' => 'Person', 'name' => $designer];
        }
        $cover = ltrim((string) ($game['cover_path'] ?? ''), '/');
        $resource['image'] = $cover !== ''
            ? Auth::url('/uploads/' . $cover)
            : Auth::url('/assets/majidischool-mark.svg?v=2');

        return [
            $resource,
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'خانه', 'item' => Auth::url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'بازی‌ها و تمرین‌ها', 'item' => Auth::url('/games')],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => (string) ($game['title'] ?? ''), 'item' => $url],
                ],
            ],
        ];
    }

    private static function activityLabel(string $activity): string
    {
        return match ($activity) {
            'educational_game' => 'بازی آموزشی',
            'quiz' => 'آزمون آموزشی',
            'worksheet' => 'کاربرگ',
            default => 'تمرین تعاملی',
        };
    }
}
