<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Feature;

use Dandrum\PageBuilder\Contracts\ImageMediaResolver;
use Dandrum\PageBuilder\Tests\Fixtures\ArrayMediaResolver;
use Dandrum\PageBuilder\Tests\Fixtures\MetaEditorHost;
use Dandrum\PageBuilder\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;

final class ImageMetaEditingTest extends TestCase
{
    private const G = '99999999-9999-4999-8999-999999999999';

    private const I1 = '11111111-1111-4111-8111-111111111111';

    private const I2 = '22222222-2222-4222-8222-222222222222';

    protected function setUp(): void
    {
        parent::setUp();

        MetaEditorHost::$mayEdit = true;
        MetaEditorHost::$updated = [];
        ArrayMediaResolver::reset();
        view()->share('errors', new ViewErrorBag);

        config()->set('pagebuilder.image', ['source' => 'media', 'upload' => 'deferred', 'picker' => true, 'upload_required' => ['caption', 'credit']]);
        $this->app->singleton(ImageMediaResolver::class, ArrayMediaResolver::class);
    }

    private function editor(): mixed
    {
        return Livewire::test(MetaEditorHost::class, ['initial' => ['blocks' => [
            ['id' => self::G, 'type' => 'gallery', 'data' => ['slideshow' => false, 'items' => [
                ['id' => self::I1, 'media_id' => 1],
                ['id' => self::I2, 'media_id' => 2],
            ]]],
        ]]]);
    }

    public function test_it_loads_the_library_texts_by_media_id(): void
    {
        $this->editor()
            ->assertSet('pageBuilderImageMeta.m1.credit', 'Max Muster')
            ->assertSet('pageBuilderImageMeta.m2.credit', 'Eva Beispiel');
    }

    public function test_only_changed_texts_are_written(): void
    {
        $this->editor()
            ->set('pageBuilderImageMeta.m2.credit', '  Neue Fotografin ')
            ->call('validateAll')
            ->assertHasNoErrors()
            ->call('storePending');

        $this->assertSame([2 => ['alt' => 'Brücke', 'credit' => 'Neue Fotografin']], MetaEditorHost::$updated);
    }

    public function test_a_required_credit_cannot_be_emptied(): void
    {
        $this->editor()
            ->set('pageBuilderImageMeta.m1.credit', '')
            ->call('validateAll')
            ->assertHasErrors('pageBuilderImageMeta.m1.credit');
    }

    public function test_nothing_is_written_without_the_right_to_edit(): void
    {
        MetaEditorHost::$mayEdit = false;

        $this->editor()
            ->assertSet('pageBuilderImageMeta', [])
            ->set('pageBuilderImageMeta', ['m1' => ['alt' => 'x', 'credit' => 'y']])
            ->call('storePending');

        $this->assertSame([], MetaEditorHost::$updated);
    }

    public function test_a_late_write_to_a_removed_item_leaves_no_entry_behind(): void
    {
        $component = $this->editor()
            ->call('removePageBuilderGalleryItem', self::G, self::I2)
            ->set('pageBuilderBlocks.0.data.items.1.caption', 'verspätet');

        $this->assertSame([self::I1], array_column($component->get('pageBuilderBlocks.0.data.items'), 'id'));
        $component->call('validateAll')->assertHasNoErrors();
    }

    public function test_a_late_write_to_a_removed_block_leaves_no_entry_behind(): void
    {
        $component = $this->editor()->set('pageBuilderBlocks.5.data.text', 'verspätet');

        $this->assertCount(1, $component->get('pageBuilderBlocks'));
    }

    public function test_the_wire_key_of_the_fields_follows_their_position(): void
    {
        $blocks = [['id' => self::G, 'type' => 'gallery', 'data' => ['slideshow' => false, 'items' => [['id' => self::I1, 'media_id' => 1]]]]];

        $html = (string) $this->blade('<x-pagebuilder::editor :blocks="$blocks" />', ['blocks' => $blocks]);
        $moved = (string) $this->blade('<x-pagebuilder::editor :blocks="$blocks" />', ['blocks' => [
            ['id' => self::I2, 'type' => 'quote', 'data' => ['text' => '']], ...$blocks,
        ]]);

        $this->assertStringContainsString('wire:key="pb-meta-pageBuilderBlocks.0.data.items.0.', $html);
        $this->assertStringContainsString('wire:key="pb-meta-pageBuilderBlocks.1.data.items.0.', $moved);
    }
}
