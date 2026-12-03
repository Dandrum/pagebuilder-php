<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Fixtures;

use Dandrum\PageBuilder\Contracts\ImageMediaResolver;
use Dandrum\PageBuilder\Contracts\ImagePreviewSrcset;

final class ArrayMediaResolver implements ImageMediaResolver, ImagePreviewSrcset
{
    public static int $calls = 0;

    /** @var array<int, array{alt: string, caption: string, credit: string, url: string|null, srcset?: string|null}> */
    public static array $media = [];

    public static function reset(): void
    {
        self::$calls = 0;
        self::$media = [
            1 => ['alt' => 'Rathaus', 'caption' => 'Das Rathaus', 'credit' => 'Max Muster', 'url' => '/m/1.jpg', 'srcset' => '/m/1-640.jpg 640w, /m/1-960.jpg 960w'],
            2 => ['alt' => 'Brücke', 'caption' => '', 'credit' => 'Eva Beispiel', 'url' => null],
        ];
    }

    public function findMany(array $ids): array
    {
        self::$calls++;

        return array_intersect_key(self::$media, array_flip(array_map('intval', $ids)));
    }

    public function previewUrl(mixed $media): ?string
    {
        return $media['url'];
    }

    public function previewSrcset(mixed $media): ?string
    {
        return $media['srcset'] ?? null;
    }

    public function metadata(mixed $media): array
    {
        return ['alt' => $media['alt'], 'caption' => $media['caption'], 'credit' => $media['credit']];
    }
}
