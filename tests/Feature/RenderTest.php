<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Feature;

use Dandrum\PageBuilder\Contracts\ImageMediaResolver;
use Dandrum\PageBuilder\Contracts\InternalHostResolver;
use Dandrum\PageBuilder\Support\PageBuilderDocument;
use Dandrum\PageBuilder\Tests\Fixtures\ArrayHostResolver;
use Dandrum\PageBuilder\Tests\Fixtures\ArrayMediaResolver;
use Dandrum\PageBuilder\Tests\Fixtures\EditorHost;
use Dandrum\PageBuilder\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;

final class RenderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ArrayMediaResolver::reset();

        // Outside a Livewire render / the web middleware group nothing shares `$errors`.
        view()->share('errors', new ViewErrorBag);
    }

    private function useMediaSource(?string $renderView = null): void
    {
        config()->set('pagebuilder.image', [
            'source' => 'media',
            'render_view' => $renderView,
        ]);

        $this->app->singleton(ImageMediaResolver::class, ArrayMediaResolver::class);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function render(array $document): string
    {
        return Blade::render('<x-pagebuilder::render :blocks="$doc" />', ['doc' => $document]);
    }

    public function test_it_renders_outside_livewire_and_outputs_the_stored_html_raw(): void
    {
        $html = $this->render(['version' => 1, 'blocks' => [
            ['id' => 'a', 'type' => 'paragraph', 'data' => ['html' => '<p>Hallo <strong>Welt</strong></p>', 'align' => 'center']],
        ]]);

        $this->assertStringContainsString('<p>Hallo <strong>Welt</strong></p>', $html);
        $this->assertStringContainsString('pb-block--paragraph', $html);
        $this->assertStringContainsString('pb-align-center', $html);
    }

    public function test_alignment_classes_vanish_when_alignment_is_off(): void
    {
        config()->set('pagebuilder.alignment', false);

        $html = $this->render(['blocks' => [
            ['id' => 'a', 'type' => 'paragraph', 'data' => ['html' => '<p>x</p>', 'align' => 'center']],
        ]]);

        $this->assertStringNotContainsString('pb-align-', $html);
    }

    public function test_it_accepts_json_and_a_bare_blocks_array(): void
    {
        $block = ['id' => 'a', 'type' => 'paragraph', 'data' => ['html' => '<p>JSON</p>']];

        $this->assertStringContainsString('JSON', Blade::render('<x-pagebuilder::render :blocks="$doc" />', ['doc' => json_encode(['blocks' => [$block]])]));
        $this->assertStringContainsString('JSON', $this->render([$block]));
    }

    public function test_null_and_empty_documents_render_nothing(): void
    {
        $this->assertSame('', trim(Blade::render('<x-pagebuilder::render :blocks="null" />')));
        $this->assertSame('', trim($this->render(['blocks' => []])));
    }

    public function test_unknown_and_malformed_blocks_are_skipped(): void
    {
        $html = $this->render(['blocks' => [
            ['id' => 'a', 'type' => 'quote', 'data' => ['html' => '<p>nope</p>']],
            'garbage',
            ['id' => 'b', 'type' => 'paragraph', 'data' => ['html' => '<p>da</p>']],
        ]]);

        $this->assertStringNotContainsString('nope', $html);
        $this->assertStringContainsString('<p>da</p>', $html);
    }

    public function test_a_url_image_renders_with_alt_and_caption(): void
    {
        $html = $this->render(['blocks' => [
            ['id' => 'a', 'type' => 'image', 'data' => ['url' => '/x.jpg', 'alt' => 'Alt "text"', 'caption' => 'Unterschrift']],
        ]]);

        $this->assertStringContainsString('src="/x.jpg"', $html);
        $this->assertStringContainsString('alt="Alt &quot;text&quot;"', $html);
        $this->assertStringContainsString('<figcaption>Unterschrift</figcaption>', $html);
    }

    public function test_a_media_image_uses_the_resolver_metadata_and_caption_override(): void
    {
        $this->useMediaSource();

        $inherited = $this->render(['blocks' => [['id' => 'a', 'type' => 'image', 'data' => ['media_id' => 1]]]]);
        $overridden = $this->render(['blocks' => [['id' => 'a', 'type' => 'image', 'data' => ['media_id' => 1, 'caption' => 'Eigene']]]]);

        $this->assertStringContainsString('src="/m/1.jpg"', $inherited);
        $this->assertStringContainsString('alt="Rathaus"', $inherited);
        $this->assertStringContainsString('Das Rathaus', $inherited);
        $this->assertStringContainsString('Max Muster', $inherited);
        $this->assertStringContainsString('Eigene', $overridden);
        $this->assertStringNotContainsString('Das Rathaus', $overridden);
    }

    public function test_a_missing_media_renders_nothing(): void
    {
        $this->useMediaSource();

        $html = $this->render(['blocks' => [['id' => 'a', 'type' => 'image', 'data' => ['media_id' => 404]]]]);

        $this->assertStringNotContainsString('<figure', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_a_media_without_a_preview_url_renders_nothing(): void
    {
        $this->useMediaSource();

        $html = $this->render(['blocks' => [['id' => 'a', 'type' => 'image', 'data' => ['media_id' => 2]]]]);

        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_the_resolver_is_called_once_for_several_image_blocks(): void
    {
        $this->useMediaSource();

        $this->render(['blocks' => [
            ['id' => 'a', 'type' => 'image', 'data' => ['media_id' => 1]],
            ['id' => 'b', 'type' => 'image', 'data' => ['media_id' => 2]],
            ['id' => 'c', 'type' => 'image', 'data' => ['media_id' => 1]],
        ]]);

        $this->assertSame(1, ArrayMediaResolver::$calls);
    }

    public function test_the_resolver_is_not_called_without_image_blocks(): void
    {
        $this->useMediaSource();

        $this->render(['blocks' => [['id' => 'a', 'type' => 'paragraph', 'data' => ['html' => '<p>x</p>']]]]);

        $this->assertSame(0, ArrayMediaResolver::$calls);
    }

    public function test_a_configured_render_view_replaces_the_default_image_markup(): void
    {
        $this->app['view']->addNamespace('testviews', __DIR__.'/../views');
        $this->useMediaSource('testviews::custom-image');

        $html = $this->render(['blocks' => [['id' => 'a', 'type' => 'image', 'data' => ['media_id' => 1, 'caption' => 'K']]]]);

        $this->assertStringContainsString('custom:K:Rathaus', $html);
        $this->assertStringNotContainsString('<figure', $html);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function galleryDocument(array $items, bool $slideshow = false): array
    {
        return ['blocks' => [['id' => 'g', 'type' => 'gallery', 'data' => ['slideshow' => $slideshow, 'items' => $items]]]];
    }

    public function test_a_gallery_falls_back_to_a_plain_list_with_captions_and_credits(): void
    {
        $this->useMediaSource();
        ArrayMediaResolver::$media[2]['url'] = '/m/2.jpg';

        $html = $this->render($this->galleryDocument([
            ['id' => 'i1', 'media_id' => 1],
            ['id' => 'i2', 'media_id' => 2, 'caption' => 'Eigene'],
        ]));

        $this->assertStringContainsString('pb-block--gallery', $html);
        $this->assertSame(2, substr_count($html, '<img '));
        $this->assertStringContainsString('src="/m/1.jpg"', $html);
        $this->assertStringContainsString('Das Rathaus', $html);
        $this->assertStringContainsString('Max Muster', $html);
        $this->assertStringContainsString('src="/m/2.jpg"', $html);
        $this->assertStringContainsString('Eigene', $html);
    }

    public function test_a_gallery_of_url_images_renders_without_a_resolver(): void
    {
        $html = $this->render($this->galleryDocument([
            ['id' => 'i1', 'url' => '/a.jpg', 'alt' => 'A', 'caption' => 'Erstes'],
            ['id' => 'i2', 'url' => '/b.jpg', 'alt' => 'B'],
        ]));

        $this->assertStringContainsString('src="/a.jpg"', $html);
        $this->assertStringContainsString('src="/b.jpg"', $html);
        $this->assertStringContainsString('Erstes', $html);
    }

    public function test_the_gallery_render_hook_receives_the_resolved_images(): void
    {
        $this->app['view']->addNamespace('testviews', __DIR__.'/../views');
        $this->useMediaSource();
        config()->set('pagebuilder.gallery.render_view', 'testviews::custom-gallery');

        $html = $this->render($this->galleryDocument([
            ['id' => 'i1', 'media_id' => 1, 'caption' => 'Eigene'],
            ['id' => 'i2', 'media_id' => 404],
        ], true));

        $this->assertStringContainsString('gallery:1:on:Rathaus:Eigene:g', $html);
        $this->assertStringNotContainsString('pb-gallery', $html);
    }

    public function test_missing_media_are_skipped_and_a_gallery_without_images_renders_nothing(): void
    {
        $this->useMediaSource();

        $partial = $this->render($this->galleryDocument([
            ['id' => 'i1', 'media_id' => 404],
            ['id' => 'i2', 'media_id' => 1],
        ]));

        $this->assertSame(1, substr_count($partial, '<img '));

        $this->assertSame('', trim($this->render($this->galleryDocument([['id' => 'i1', 'media_id' => 404]]))));
        $this->assertSame('', trim($this->render($this->galleryDocument([]))));
    }

    public function test_the_media_of_the_whole_document_including_galleries_come_from_one_query(): void
    {
        $this->useMediaSource();

        $this->render(['blocks' => [
            ['id' => 'a', 'type' => 'image', 'data' => ['media_id' => 1]],
            ['id' => 'g', 'type' => 'gallery', 'data' => ['items' => [['id' => 'i1', 'media_id' => 2], ['id' => 'i2', 'media_id' => 1]]]],
        ]]);

        $this->assertSame(1, ArrayMediaResolver::$calls);
    }

    public function test_the_editor_renders_with_handles_and_labelled_buttons(): void
    {
        $id = '11111111-1111-4111-8111-111111111111';

        $html = Livewire::test(EditorHost::class, ['initial' => ['blocks' => [
            ['id' => $id, 'type' => 'paragraph', 'data' => ['html' => '<p>x</p>']],
            ['id' => '22222222-2222-4222-8222-222222222222', 'type' => 'image', 'data' => []],
        ]]])->html();

        $editor = Blade::render('<x-pagebuilder::editor :blocks="$blocks" :block-types="$types" :context="$context" />', [
            'blocks' => [
                ['id' => $id, 'type' => 'paragraph', 'data' => ['html' => '<p>x</p>', 'align' => 'left']],
                ['id' => '22222222-2222-4222-8222-222222222222', 'type' => 'image', 'data' => ['media_id' => null, 'url' => '', 'alt' => '', 'caption' => '', 'credit' => '']],
            ],
            'types' => [['key' => 'paragraph', 'label' => 'Paragraph'], ['key' => 'image', 'label' => 'Image']],
            'context' => [],
        ]);

        $this->assertNotSame('', $html);
        $this->assertStringContainsString('wire:sort="sortPageBuilderBlock"', $editor);
        $this->assertStringContainsString('wire:sort:handle', $editor);
        $this->assertStringContainsString('wire:sort:item="'.$id.'"', $editor);
        $this->assertStringContainsString('aria-label="Move Paragraph 1 up"', $editor);
        $this->assertStringContainsString('aria-label="Insert Image after block 2"', $editor);
        $this->assertStringContainsString('aria-label="Insert Paragraph at the start"', $editor);
        $this->assertStringContainsString('<trix-toolbar id="pb-'.$id.'-toolbar"', $editor);
        $this->assertStringNotContainsString('@entangle', $editor);
        $this->assertStringNotContainsString('data-trix-attribute="heading1"', $editor);
        $this->assertStringContainsString('data-trix-attribute="heading2"', $editor);
        $this->assertStringContainsString('data-trix-attribute="heading6"', $editor);
        $this->assertStringContainsString('pb-align-tools', $editor);
        $this->assertStringContainsString('aria-label="Align left"', $editor);
        $this->assertStringContainsString('aria-label="Align center"', $editor);
        $this->assertStringContainsString('aria-label="Align right"', $editor);
        $this->assertStringContainsString('aria-label="Justify"', $editor);
        $this->assertStringContainsString('swapHeading($event)', $editor);
        $this->assertStringNotContainsString('<select', $editor);
        $this->assertStringContainsString('textAlign: align()', $editor);
    }

    public function test_a_stored_h1_renders_as_h2_in_paragraph_and_image_text_blocks(): void
    {
        $html = $this->render(['blocks' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'paragraph', 'data' => ['html' => '<h1>Eins</h1><p>x</p>']],
            ['id' => '22222222-2222-4222-8222-222222222222', 'type' => 'image_text', 'data' => ['html' => '<h1 class="a">Zwei</h1>', 'imageUrl' => '/i.jpg', 'alt' => 'a']],
        ]]);

        $this->assertStringNotContainsString('<h1', $html);
        $this->assertStringContainsString('<h2>Eins</h2>', $html);
        $this->assertStringContainsString('<h2 class="a">Zwei</h2>', $html);
    }

    public function test_links_stay_untouched_by_default(): void
    {
        $html = $this->render(['blocks' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'paragraph', 'data' => ['html' => '<p><a href="https://example.com" rel="nofollow">x</a></p>']],
        ]]);

        $this->assertStringContainsString('<a href="https://example.com" rel="nofollow">x</a>', $html);
    }

    public function test_configured_link_attributes_apply_to_external_links_only(): void
    {
        config()->set('app.url', 'https://meine.test');
        config()->set('pagebuilder.links.external_attributes', ['rel' => 'noopener noreferrer', 'target' => '_blank']);
        config()->set('pagebuilder.links.internal_hosts', ArrayHostResolver::class);
        $this->app->singleton(InternalHostResolver::class, ArrayHostResolver::class);
        ArrayHostResolver::$hosts = ['kempen.test'];

        $html = $this->render(['blocks' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'paragraph', 'data' => ['html' => '<p><a href="https://example.com/a" rel="nofollow">e</a> <a href="https://www.meine.test/b" rel="nofollow">i</a> <a href="https://kempen.test/c">k</a> <a href="/d">r</a> <a href="mailto:a@b.de">m</a></p>']],
        ]]);

        $this->assertStringContainsString('<a href="https://example.com/a" rel="noopener noreferrer" target="_blank">e</a>', $html);
        $this->assertStringContainsString('<a href="https://www.meine.test/b">i</a>', $html);
        $this->assertStringContainsString('<a href="https://kempen.test/c">k</a>', $html);
        $this->assertStringContainsString('<a href="/d">r</a>', $html);
        $this->assertStringContainsString('<a href="mailto:a@b.de">m</a>', $html);
    }

    public function test_the_image_text_editor_has_the_alignment_buttons(): void
    {
        $editor = Blade::render('<x-pagebuilder::editor :blocks="$blocks" :block-types="[]" />', [
            'blocks' => [['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'image_text', 'data' => ['html' => '', 'align' => 'right']]],
        ]);

        $this->assertStringContainsString('pb-align-tools', $editor);
        $this->assertStringContainsString('aria-label="Align center"', $editor);
        $this->assertStringContainsString('textAlign: align()', $editor);
        $this->assertStringNotContainsString('<select', $editor);
    }

    public function test_the_text_part_of_image_text_gets_the_alignment_class(): void
    {
        $html = $this->render(['blocks' => [
            ['id' => 'a', 'type' => 'image_text', 'data' => ['imageUrl' => 'https://example.com/a.jpg', 'html' => '<p>x</p>', 'align' => 'right']],
        ]]);

        $this->assertStringContainsString('pb-image-text-body pb-prose pb-align-right', $html);
    }

    public function test_a_tampered_align_renders_as_left_after_normalizing(): void
    {
        $doc = PageBuilderDocument::fromArray(['blocks' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'paragraph', 'data' => ['html' => '<p>x</p>', 'align' => 'diagonal']],
        ]])->normalized();

        $this->assertStringContainsString('pb-align-left', $this->render($doc->toArray()));
    }

    public function test_the_editor_hides_alignment_when_disabled(): void
    {
        config()->set('pagebuilder.alignment', false);

        $editor = Blade::render('<x-pagebuilder::editor :blocks="$blocks" :block-types="[]" />', [
            'blocks' => [['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'paragraph', 'data' => ['html' => '', 'align' => 'left']]],
        ]);

        $this->assertStringNotContainsString('pb-align-tools', $editor);
        $this->assertStringNotContainsString('textAlign', $editor);
    }

    public function test_the_image_editor_shows_the_picker_only_when_enabled(): void
    {
        $block = ['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'image', 'data' => ['media_id' => null]];

        $with = Blade::render('<x-pagebuilder::editor :blocks="[$block]" :block-types="[]" :context="$context" />', [
            'block' => $block,
            'context' => ['options' => ['source' => 'media', 'picker' => true, 'upload' => 'deferred']],
        ]);
        $without = Blade::render('<x-pagebuilder::editor :blocks="[$block]" :block-types="[]" :context="$context" />', [
            'block' => $block,
            'context' => ['options' => ['source' => 'media', 'picker' => false, 'upload' => 'off', 'notice' => 'Erst Lokalseite wählen.']],
        ]);

        $this->assertStringContainsString('pagebuilder-pick-image', $with);
        $this->assertStringContainsString('type="file"', $with);
        $this->assertStringNotContainsString('pagebuilder-pick-image', $without);
        $this->assertStringNotContainsString('type="file"', $without);
        $this->assertStringContainsString('Erst Lokalseite wählen.', $without);
    }
}
