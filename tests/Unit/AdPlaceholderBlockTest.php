<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Unit;

use Dandrum\PageBuilder\Blocks\AdPlaceholderBlock;
use Dandrum\PageBuilder\Support\BlockRegistry;
use Dandrum\PageBuilder\Support\PageBuilderDocument;
use Dandrum\PageBuilder\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;

final class AdPlaceholderBlockTest extends TestCase
{
    private const A = '11111111-1111-4111-8111-111111111111';

    private const B = '22222222-2222-4222-8222-222222222222';

    private const C = '33333333-3333-4333-8333-333333333333';

    private const D = '44444444-4444-4444-8444-444444444444';

    public function test_key_label_and_default_data(): void
    {
        $block = new AdPlaceholderBlock;

        $this->assertSame('ad_placeholder', AdPlaceholderBlock::key());
        $this->assertSame('Ad space', $block->label());
        $this->assertSame(['slot' => 'article'], $block->defaultData());
        $this->assertSame('pagebuilder::blocks.edit.ad-placeholder', $block->editorView());
        $this->assertSame('pagebuilder::blocks.render.ad-placeholder', $block->renderView());
    }

    public function test_the_label_is_german(): void
    {
        app()->setLocale('de');

        $this->assertSame('Werbefläche', (new AdPlaceholderBlock)->label());
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function slotInputs(): array
    {
        return [
            'valid slot' => [['slot' => 'article']],
            'missing slot' => [[]],
            'unknown slot' => [['slot' => 'header']],
            'wrong type' => [['slot' => ['article']]],
            'extra keys' => [['slot' => 'article', 'html' => '<b>x</b>', 'foo' => 1]],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('slotInputs')]
    public function test_normalize_always_returns_the_article_slot_only(array $input): void
    {
        $this->assertSame(['slot' => 'article'], (new AdPlaceholderBlock)->normalize($input));
    }

    public function test_plain_text_is_empty(): void
    {
        $this->assertSame('', (new AdPlaceholderBlock)->plainText(['slot' => 'article']));
    }

    public function test_rules_accept_only_known_slots(): void
    {
        $rules = (new AdPlaceholderBlock)->rules();

        $this->assertTrue(Validator::make(['slot' => 'article'], $rules)->passes());
        $this->assertTrue(Validator::make(['slot' => null], $rules)->passes());
        $this->assertTrue(Validator::make(['slot' => 'header'], $rules)->fails());
    }

    public function test_it_is_registered_after_the_gallery(): void
    {
        $registry = app(BlockRegistry::class);
        $keys = array_keys($registry->all());

        $this->assertTrue($registry->has('ad_placeholder'));
        $this->assertSame(array_search('gallery', $keys, true) + 1, array_search('ad_placeholder', $keys, true));
    }

    public function test_the_render_view_outputs_nothing(): void
    {
        $html = Blade::render('<x-pagebuilder::render :blocks="$doc" />', ['doc' => ['version' => 1, 'blocks' => [
            ['id' => self::A, 'type' => 'ad_placeholder', 'data' => ['slot' => 'article']],
        ]]]);

        $this->assertSame('', trim($html));
    }

    public function test_it_adds_no_media_ids_and_no_text(): void
    {
        $doc = (new PageBuilderDocument(1, [
            ['id' => self::A, 'type' => 'ad_placeholder', 'data' => ['slot' => 'article']],
        ]))->normalized();

        $this->assertSame([], $doc->mediaIds());
        $this->assertSame('', $doc->plainText());
    }

    private static function paragraph(string $id, string $html = 'Text'): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'data' => ['html' => $html]];
    }

    private static function ad(string $id): array
    {
        return ['id' => $id, 'type' => 'ad_placeholder', 'data' => ['slot' => 'article']];
    }

    /**
     * @return array<string, array{0: list<string>, 1: list<string>}>
     */
    public static function documents(): array
    {
        return [
            'in the middle' => [['p', 'ad', 'p'], ['p', 'ad', 'p']],
            'first block stays' => [['ad', 'p'], ['ad', 'p']],
            'last block stays' => [['p', 'ad'], ['p', 'ad']],
            'only block stays' => [['ad'], ['ad']],
            'second is dropped' => [['p', 'ad', 'p', 'ad'], ['p', 'ad', 'p']],
            'two in a row keep the first' => [['ad', 'ad', 'p'], ['ad', 'p']],
            'three keep the first' => [['p', 'ad', 'ad', 'ad'], ['p', 'ad']],
            'none' => [['p', 'p'], ['p', 'p']],
        ];
    }

    /**
     * @param  list<string>  $input
     * @param  list<string>  $expected
     */
    #[DataProvider('documents')]
    public function test_normalized_keeps_at_most_the_first_placeholder(array $input, array $expected): void
    {
        $ids = [self::A, self::B, self::C, self::D];
        $blocks = [];

        foreach ($input as $i => $kind) {
            $blocks[] = $kind === 'ad' ? self::ad($ids[$i]) : self::paragraph($ids[$i]);
        }

        $doc = (new PageBuilderDocument(1, $blocks))->normalized();
        $kinds = array_map(fn (array $b) => $b['type'] === 'ad_placeholder' ? 'ad' : 'p', $doc->blocks);

        $this->assertSame($expected, $kinds);

        $firstAd = array_search('ad', $input, true);

        if ($firstAd !== false) {
            $this->assertSame($ids[$firstAd], collect($doc->blocks)->firstWhere('type', 'ad_placeholder')['id']);
        }

        $this->assertEquals($doc, $doc->normalized());
    }
}
