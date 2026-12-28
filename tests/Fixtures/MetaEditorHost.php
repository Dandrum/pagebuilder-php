<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Fixtures;

use Dandrum\PageBuilder\Concerns\HasPageBuilder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * A host implementing the image meta hooks; it renders the editor context like a real view does.
 */
final class MetaEditorHost extends Component
{
    use HasPageBuilder;

    public static bool $mayEdit = true;

    /** @var array<int|string, array{alt: string, credit: string}> */
    public static array $updated = [];

    /** @var array<string, mixed>|null */
    public ?array $initial = null;

    /**
     * @param  array<string, mixed>|null  $initial
     */
    public function mount(?array $initial = null): void
    {
        $this->initial = $initial;
        $this->initializePageBuilder();
    }

    protected function getPageBuilderModel(): Model
    {
        return new Page(['content' => $this->initial]);
    }

    public function pageBuilderCanEditImageMeta(int|string $mediaId): bool
    {
        return self::$mayEdit;
    }

    /**
     * @param  array{alt: string, credit: string}  $meta
     */
    public function updatePageBuilderImageMeta(int|string $mediaId, array $meta): void
    {
        self::$updated[$mediaId] = $meta;
    }

    public function validateAll(): void
    {
        $this->validate($this->pageBuilderRules(), $this->pageBuilderMessages());
    }

    public function storePending(): void
    {
        $this->storePendingPageBuilderUploads();
    }

    public function render(): string
    {
        $this->pageBuilderEditorContext();

        return '<div></div>';
    }
}
