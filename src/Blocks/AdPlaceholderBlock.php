<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Blocks;

use Dandrum\PageBuilder\Contracts\BlockType;
use Dandrum\PageBuilder\Contracts\ContentAwareBlock;
use Illuminate\Validation\Rule;

/**
 * Marks the place where the host app may show an ad ("Werbefläche"). Carries no user data and
 * outputs nothing itself; at most one per document (see PageBuilderDocument::normalized()).
 */
final class AdPlaceholderBlock implements BlockType, ContentAwareBlock
{
    public const SLOTS = ['article'];

    public const DEFAULT_SLOT = 'article';

    public static function key(): string
    {
        return 'ad_placeholder';
    }

    public function label(): string
    {
        return __('Ad space');
    }

    public function defaultData(): array
    {
        return ['slot' => self::DEFAULT_SLOT];
    }

    public function rules(): array
    {
        return [
            'slot' => ['nullable', 'string', Rule::in(self::SLOTS)],
        ];
    }

    public function editorView(): string
    {
        return 'pagebuilder::blocks.edit.ad-placeholder';
    }

    public function renderView(): string
    {
        return 'pagebuilder::blocks.render.ad-placeholder';
    }

    public function normalize(array $data): ?array
    {
        $slot = $data['slot'] ?? null;

        return ['slot' => is_string($slot) && in_array($slot, self::SLOTS, true) ? $slot : self::DEFAULT_SLOT];
    }

    public function plainText(array $data): string
    {
        return '';
    }
}
