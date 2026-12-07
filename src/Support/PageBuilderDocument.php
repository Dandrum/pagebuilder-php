<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Support;

use Dandrum\PageBuilder\Blocks\AdPlaceholderBlock;
use Dandrum\PageBuilder\Contracts\ContentAwareBlock;

final class PageBuilderDocument
{
    /**
     * @param  array<int, array{id: string, type: string, data: array<string, mixed>}>  $blocks
     */
    public function __construct(
        public readonly int $version,
        public readonly array $blocks,
    ) {}

    public static function fromJson(?string $json): self
    {
        if (blank($json)) {
            return new self(1, []);
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($json, true);

        return self::fromArray(is_array($decoded) ? $decoded : []);
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function fromArray(?array $data): self
    {
        $blocks = $data['blocks'] ?? [];

        return new self(
            version: (int) ($data['version'] ?? 1),
            blocks: is_array($blocks) ? $blocks : [],
        );
    }

    /**
     * Drops malformed, unregistered and duplicate-id blocks, lets every block clean its own data
     * (whitelisting keys, sanitizing HTML, dropping empty ones) and re-indexes. Idempotent.
     */
    public function normalized(): self
    {
        $registry = app(BlockRegistry::class);
        $seen = [];
        $blocks = [];

        foreach ($this->blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $id = $block['id'] ?? null;
            $type = $block['type'] ?? null;
            $data = $block['data'] ?? [];

            if (! is_string($id) || $id === '' || ! is_string($type) || ! is_array($data)) {
                continue;
            }

            if (isset($seen[$id]) || ! $registry->has($type)) {
                continue;
            }

            $blockType = $registry->get($type);

            if ($blockType instanceof ContentAwareBlock) {
                $data = $blockType->normalize($data);

                if ($data === null) {
                    continue;
                }
            }

            $seen[$id] = true;
            $blocks[] = ['id' => $id, 'type' => $type, 'data' => $data];
        }

        return new self($this->version, $this->keepFirstAdPlaceholder($blocks));
    }

    /**
     * At most one ad placeholder per document: the first stays, later ones are dropped.
     *
     * @param  array<int, array{id: string, type: string, data: array<string, mixed>}>  $blocks
     * @return array<int, array{id: string, type: string, data: array<string, mixed>}>
     */
    private function keepFirstAdPlaceholder(array $blocks): array
    {
        $found = false;
        $kept = [];

        foreach ($blocks as $block) {
            if ($block['type'] === AdPlaceholderBlock::key()) {
                if ($found) {
                    continue;
                }

                $found = true;
            }

            $kept[] = $block;
        }

        return $kept;
    }

    /**
     * Distinct, non-empty `data.media_id` values of all blocks, including the `data.items[].media_id`
     * of gallery blocks, in document order.
     *
     * @return list<int|string>
     */
    public function mediaIds(): array
    {
        $ids = [];

        foreach ($this->blocks as $block) {
            if (! is_array($block) || ! is_array($block['data'] ?? null)) {
                continue;
            }

            $candidates = [$block['data']['media_id'] ?? null];

            foreach (is_array($block['data']['items'] ?? null) ? $block['data']['items'] : [] as $item) {
                $candidates[] = is_array($item) ? ($item['media_id'] ?? null) : null;
            }

            foreach ($candidates as $id) {
                if ((is_int($id) || is_string($id)) && $id !== '' && ! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    /**
     * True when the headings, in document order, jump down by more than one level (e.g. h2 -> h4).
     * Levels come from `<h1>`-`<h6>` in `data.html` and from `data.level` of heading blocks; h1 counts
     * as 2 because it renders as h2. `$startLevel` is the level the content starts below (1 = the page title,
     * so the first heading may be h2, and a first heading deeper than `$startLevel + 1` counts as a skip).
     */
    public function skipsHeadingLevel(int $startLevel = 1): bool
    {
        $previous = $startLevel;

        foreach ($this->blocks as $block) {
            if (! is_array($block) || ! is_array($block['data'] ?? null)) {
                continue;
            }

            $levels = [];

            if (($block['type'] ?? null) === 'heading' && is_numeric($block['data']['level'] ?? null)) {
                $levels[] = (int) $block['data']['level'];
            }

            if (is_string($block['data']['html'] ?? null)
                && preg_match_all('~<h([1-6])\b~i', $block['data']['html'], $matches) > 0) {
                foreach ($matches[1] as $level) {
                    $levels[] = (int) $level;
                }
            }

            foreach ($levels as $level) {
                $level = max(2, min(6, $level));

                if ($level > $previous + 1) {
                    return true;
                }

                $previous = $level;
            }
        }

        return false;
    }

    /**
     * Plain text of all blocks, with a space between blocks so words don't merge.
     */
    public function plainText(): string
    {
        $registry = app(BlockRegistry::class);
        $parts = [];

        foreach ($this->blocks as $block) {
            if (! is_array($block) || ! is_string($block['type'] ?? null) || ! $registry->has($block['type'])) {
                continue;
            }

            $blockType = $registry->get($block['type']);

            if (! $blockType instanceof ContentAwareBlock) {
                continue;
            }

            $text = $blockType->plainText(is_array($block['data'] ?? null) ? $block['data'] : []);

            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * @return array{version: int, blocks: array<int, array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'blocks' => array_values($this->blocks),
        ];
    }

    public function toJson(int $options = 0): string
    {
        return json_encode($this->toArray(), $options) ?: '{"version":1,"blocks":[]}';
    }
}
