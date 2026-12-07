<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Feature;

use Dandrum\PageBuilder\Tests\Fixtures\EditorHost;
use Dandrum\PageBuilder\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

final class AdPlaceholderEditorTest extends TestCase
{
    private const P1 = '11111111-1111-4111-8111-111111111111';

    private const AD = '22222222-2222-4222-8222-222222222222';

    private const P2 = '33333333-3333-4333-8333-333333333333';

    private const AD2 = '44444444-4444-4444-8444-444444444444';

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        view()->share('errors', new ViewErrorBag);
    }

    /**
     * @param  list<array{id: string, type: string, data: array<string, mixed>}>  $blocks
     */
    private function host(array $blocks): Testable
    {
        return Livewire::test(EditorHost::class, ['initial' => ['version' => 1, 'blocks' => $blocks]]);
    }

    private static function p(string $id): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'data' => ['html' => 'Text']];
    }

    private static function ad(string $id): array
    {
        return ['id' => $id, 'type' => 'ad_placeholder', 'data' => ['slot' => 'article']];
    }

    public function test_the_block_type_is_listed_after_the_gallery(): void
    {
        $keys = array_column(Livewire::test(EditorHost::class)->instance()->pageBuilderBlockTypes(), 'key');

        $this->assertSame(array_search('gallery', $keys, true) + 1, array_search('ad_placeholder', $keys, true));
    }

    public function test_insert_adds_a_block_with_the_default_data(): void
    {
        $component = $this->host([self::p(self::P1)])->call('insertPageBuilderBlock', 'ad_placeholder', self::P1);

        $this->assertSame('ad_placeholder', $component->get('pageBuilderBlocks.1.type'));
        $this->assertSame(['slot' => 'article'], $component->get('pageBuilderBlocks.1.data'));
        $component->assertHasNoErrors();
    }

    public function test_a_second_insert_is_refused_with_a_message(): void
    {
        $component = $this->host([self::p(self::P1), self::ad(self::AD)])
            ->call('insertPageBuilderBlock', 'ad_placeholder', self::P1);

        $this->assertCount(2, $component->get('pageBuilderBlocks'));
        $component->assertHasErrors('pageBuilderBlocks');
        $this->assertSame('There can be only one ad space per text.', $component->errors()->first('pageBuilderBlocks'));
    }

    public function test_the_message_is_german(): void
    {
        app()->setLocale('de');

        $component = $this->host([self::ad(self::AD)])->call('insertPageBuilderBlock', 'ad_placeholder');

        $this->assertSame('Es kann nur eine Werbefläche pro Text geben.', $component->errors()->first('pageBuilderBlocks'));
    }

    public function test_duplicating_the_placeholder_is_refused(): void
    {
        $component = $this->host([self::p(self::P1), self::ad(self::AD)])
            ->call('duplicatePageBuilderBlock', self::AD);

        $this->assertCount(2, $component->get('pageBuilderBlocks'));
        $component->assertHasErrors('pageBuilderBlocks');
    }

    public function test_duplicating_other_blocks_still_works_and_clears_the_error(): void
    {
        $component = $this->host([self::p(self::P1), self::ad(self::AD)])
            ->call('duplicatePageBuilderBlock', self::AD)
            ->call('duplicatePageBuilderBlock', self::P1);

        $this->assertCount(3, $component->get('pageBuilderBlocks'));
        $component->assertHasNoErrors();
    }

    public function test_after_deleting_the_placeholder_a_new_one_can_be_inserted(): void
    {
        $component = $this->host([self::p(self::P1), self::ad(self::AD)])
            ->call('removePageBuilderBlock', self::AD)
            ->call('insertPageBuilderBlock', 'ad_placeholder', self::P1);

        $this->assertSame(['paragraph', 'ad_placeholder'], array_column($component->get('pageBuilderBlocks'), 'type'));
        $component->assertHasNoErrors();
    }

    public function test_the_rules_fail_for_two_placeholders(): void
    {
        $this->host([self::ad(self::AD), self::p(self::P1), self::ad(self::AD2)])
            ->call('validateAll')
            ->assertHasErrors('pageBuilderBlocks');
    }

    public function test_the_rules_pass_for_one_placeholder_even_at_the_edges(): void
    {
        $this->host([self::ad(self::AD), self::p(self::P1)])->call('validateAll')->assertHasNoErrors();
        $this->host([self::p(self::P1), self::ad(self::AD)])->call('validateAll')->assertHasNoErrors();
        $this->host([self::ad(self::AD)])->call('validateAll')->assertHasNoErrors();
    }

    public function test_the_document_keeps_the_first_placeholder_wherever_it_is(): void
    {
        $component = $this->host([self::ad(self::AD), self::p(self::P1), self::ad(self::AD2)]);

        $document = $component->instance()->getPageBuilderDocumentArray();

        $this->assertSame(['ad_placeholder', 'paragraph'], array_column($document['blocks'], 'type'));
        $this->assertSame(self::AD, $document['blocks'][0]['id']);

        $last = $this->host([self::p(self::P1), self::ad(self::AD)])->instance()->getPageBuilderDocumentArray();

        $this->assertSame(['paragraph', 'ad_placeholder'], array_column($last['blocks'], 'type'));
    }

    public function test_the_edit_view_has_the_note_and_no_inputs(): void
    {
        $html = Blade::render('<x-pagebuilder::editor :blocks="$blocks" :block-types="[]" />', [
            'blocks' => [self::ad(self::AD)],
        ]);

        $this->assertStringContainsString('An ad may appear here. Whether and which one is decided by the ad management.', $html);
        $this->assertStringNotContainsString('pageBuilderBlocks.0.data.slot', $html);
        $this->assertStringNotContainsString('<textarea', $html);
    }

    public function test_the_german_note_exists(): void
    {
        app()->setLocale('de');

        $html = Blade::render('<x-pagebuilder::editor :blocks="$blocks" :block-types="[]" />', [
            'blocks' => [self::ad(self::AD)],
        ]);

        $this->assertStringContainsString('Hier kann eine Anzeige erscheinen. Ob und welche, entscheidet die Anzeigenverwaltung.', $html);
    }
}
