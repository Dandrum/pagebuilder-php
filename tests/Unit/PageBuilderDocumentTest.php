<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Unit;

use Dandrum\PageBuilder\Support\PageBuilderDocument;
use Dandrum\PageBuilder\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PageBuilderDocumentTest extends TestCase
{
    private const A = '11111111-1111-4111-8111-111111111111';

    private const B = '22222222-2222-4222-8222-222222222222';

    /**
     * @param  array<string, mixed>  $data
     * @return array{id: string, type: string, data: array<string, mixed>}
     */
    private function block(string $id, string $type, array $data): array
    {
        return ['id' => $id, 'type' => $type, 'data' => $data];
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function emptyJson(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'whitespace' => ['   '],
            'invalid json' => ['{nope'],
            'scalar json' => ['42'],
            'blocks not an array' => ['{"version":1,"blocks":"x"}'],
        ];
    }

    #[DataProvider('emptyJson')]
    public function test_from_json_tolerates_garbage(?string $json): void
    {
        $this->assertSame([], PageBuilderDocument::fromJson($json)->blocks);
    }

    public function test_from_json_reads_a_document(): void
    {
        $doc = PageBuilderDocument::fromJson('{"version":1,"blocks":[{"id":"x","type":"paragraph","data":{}}]}');

        $this->assertCount(1, $doc->blocks);
    }

    public function test_normalized_drops_unknown_malformed_and_duplicate_blocks(): void
    {
        $doc = new PageBuilderDocument(1, [
            $this->block(self::A, 'paragraph', ['html' => '<p>one</p>']),
            $this->block(self::A, 'paragraph', ['html' => '<p>duplicate id</p>']),
            $this->block(self::B, 'quote', ['html' => '<p>unregistered type</p>']),
            'not an array',
            ['id' => 5, 'type' => 'paragraph', 'data' => []],
            ['id' => 'c', 'type' => 'paragraph', 'data' => 'nope'],
        ]);

        $normalized = $doc->normalized();

        $this->assertCount(1, $normalized->blocks);
        $this->assertSame('<p>one</p>', $normalized->blocks[0]['data']['html']);
    }

    public function test_normalized_sanitizes_and_whitelists_paragraph_data(): void
    {
        $doc = (new PageBuilderDocument(1, [
            $this->block(self::A, 'paragraph', ['html' => '<p onclick="x()">Hi<script>alert(1)</script></p>', 'align' => 'bogus', 'extra' => 'dropped']),
        ]))->normalized();

        $this->assertSame(['html' => '<p>Hi</p>', 'align' => 'left'], $doc->blocks[0]['data']);
    }

    public function test_paragraph_align_keeps_valid_values_and_resets_tampered_ones(): void
    {
        foreach (['left', 'center', 'right', 'justify'] as $align) {
            $doc = (new PageBuilderDocument(1, [$this->block(self::A, 'paragraph', ['html' => '<p>x</p>', 'align' => $align])]))->normalized();
            $this->assertSame($align, $doc->blocks[0]['data']['align']);
        }

        foreach (['CENTER', 'middle', 5, null, ['center']] as $bad) {
            $doc = (new PageBuilderDocument(1, [$this->block(self::A, 'paragraph', ['html' => '<p>x</p>', 'align' => $bad])]))->normalized();
            $this->assertSame('left', $doc->blocks[0]['data']['align']);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function emptyParagraphs(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ["  \n "],
            'empty p' => ['<p></p>'],
            'nbsp' => ['<p>&nbsp;</p>'],
            'raw nbsp' => ["<div>\u{00A0}</div>"],
            'br only' => ['<div><br></div>'],
            'tags only' => ['<div> <br> </div><p> </p>'],
        ];
    }

    #[DataProvider('emptyParagraphs')]
    public function test_normalized_drops_empty_paragraphs(string $html): void
    {
        $doc = (new PageBuilderDocument(1, [$this->block(self::A, 'paragraph', ['html' => $html])]))->normalized();

        $this->assertSame([], $doc->blocks);
    }

    public function test_normalized_is_idempotent(): void
    {
        $doc = (new PageBuilderDocument(1, [
            $this->block(self::A, 'paragraph', ['html' => '<div>Hi <b>x</b></div>']),
            $this->block(self::B, 'image', ['media_id' => '12', 'caption' => ' c ']),
        ]))->normalized();

        $this->assertSame($doc->toArray(), $doc->normalized()->toArray());
    }

    public function test_normalized_casts_media_id_and_whitelists_image_keys(): void
    {
        $doc = (new PageBuilderDocument(1, [
            $this->block(self::A, 'image', ['media_id' => '12', 'caption' => ' Unterschrift ', 'alt' => '', 'x' => 1, 'url' => 'javascript:alert(1)']),
        ]))->normalized();

        $this->assertSame(['media_id' => 12, 'caption' => 'Unterschrift'], $doc->blocks[0]['data']);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function imageUrls(): array
    {
        return [
            'https' => ['https://example.com/a.jpg', true],
            'http' => ['http://example.com/a.jpg', true],
            'relative path' => ['/storage/a.jpg', true],
            'javascript' => ['javascript:alert(1)', false],
            'data uri' => ['data:image/png;base64,AAAA', false],
            'protocol relative' => ['//evil.example/a.jpg', false],
        ];
    }

    #[DataProvider('imageUrls')]
    public function test_image_urls_are_restricted(string $url, bool $kept): void
    {
        $doc = (new PageBuilderDocument(1, [$this->block(self::A, 'image', ['url' => $url])]))->normalized();

        $this->assertCount($kept ? 1 : 0, $doc->blocks);
    }

    public function test_an_image_without_source_is_dropped(): void
    {
        $doc = (new PageBuilderDocument(1, [$this->block(self::A, 'image', ['alt' => 'only alt', 'media_id' => null])]))->normalized();

        $this->assertSame([], $doc->blocks);
    }

    public function test_heading_level_is_clamped(): void
    {
        $doc = (new PageBuilderDocument(1, [$this->block(self::A, 'heading', ['level' => 9, 'text' => ' Titel '])]))->normalized();

        $this->assertSame(['level' => 4, 'text' => 'Titel', 'align' => 'left'], $doc->blocks[0]['data']);
    }

    public function test_media_ids_are_distinct_and_non_empty(): void
    {
        $doc = new PageBuilderDocument(1, [
            $this->block(self::A, 'image', ['media_id' => 3]),
            $this->block(self::B, 'image', ['media_id' => 3]),
            $this->block('c', 'image', ['media_id' => null]),
            $this->block('d', 'image', ['media_id' => '']),
            $this->block('e', 'image', ['media_id' => 5]),
            $this->block('f', 'paragraph', ['html' => '<p>x</p>']),
        ]);

        $this->assertSame([3, 5], $doc->mediaIds());
    }

    public function test_media_ids_include_gallery_items_distinct_and_in_document_order(): void
    {
        $doc = new PageBuilderDocument(1, [
            $this->block(self::A, 'image', ['media_id' => 3]),
            $this->block(self::B, 'gallery', ['items' => [
                ['id' => 'i1', 'media_id' => 7],
                ['id' => 'i2', 'media_id' => 3],
                ['id' => 'i3', 'media_id' => null],
                'kaputt',
                ['id' => 'i4', 'media_id' => 5],
            ]]),
            $this->block('c', 'gallery', ['items' => 'nope']),
            $this->block('d', 'image', ['media_id' => 7]),
        ]);

        $this->assertSame([3, 7, 5], $doc->mediaIds());
    }

    public function test_plain_text_does_not_merge_words_between_blocks(): void
    {
        $doc = new PageBuilderDocument(1, [
            $this->block(self::A, 'paragraph', ['html' => '<p>Erster</p><p>Absatz&nbsp;mit &amp; Zeichen</p>']),
            $this->block(self::B, 'paragraph', ['html' => '<ul><li>eins</li><li>zwei</li></ul>']),
            $this->block('c', 'image', ['media_id' => 1, 'alt' => 'ignored']),
            $this->block('d', 'paragraph', ['html' => '<div>Zeile<br>zwei</div>']),
        ]);

        $this->assertSame('Erster Absatz mit & Zeichen eins zwei Zeile zwei', $doc->plainText());
    }

    public function test_plain_text_of_an_empty_document_is_empty(): void
    {
        $this->assertSame('', (new PageBuilderDocument(1, []))->plainText());
    }

    public function test_normalized_turns_h1_into_h2(): void
    {
        $doc = (new PageBuilderDocument(1, [
            $this->block(self::A, 'paragraph', ['html' => '<h1>Titel</h1><p>x</p>']),
        ]))->normalized();

        $this->assertStringContainsString('<h2>Titel</h2>', $doc->blocks[0]['data']['html']);
        $this->assertStringNotContainsString('<h1', $doc->blocks[0]['data']['html']);
    }

    /**
     * @return array<string, array{0: list<array<string, mixed>>, 1: bool}>
     */
    public static function headingOutlines(): array
    {
        return [
            'h2 then h3' => [[['type' => 'paragraph', 'data' => ['html' => '<h2>a</h2><p>x</p><h3>b</h3>']]], false],
            'starts at h3' => [[['type' => 'paragraph', 'data' => ['html' => '<h3>a</h3>']]], true],
            'h2 then h4' => [[['type' => 'paragraph', 'data' => ['html' => '<h2>a</h2><h4>b</h4>']]], true],
            'h1 counts as h2' => [[['type' => 'paragraph', 'data' => ['html' => '<h1>a</h1><h3>b</h3>']]], false],
            'across blocks' => [[
                ['type' => 'paragraph', 'data' => ['html' => '<h2>a</h2>']],
                ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'b']],
            ], false],
            'heading block skips' => [[
                ['type' => 'paragraph', 'data' => ['html' => '<h2>a</h2>']],
                ['type' => 'heading', 'data' => ['level' => 4, 'text' => 'b']],
            ], true],
            'empty' => [[], false],
            'no headings' => [[['type' => 'paragraph', 'data' => ['html' => '<p>x</p>']]], false],
            'h4 h2 h3' => [[['type' => 'paragraph', 'data' => ['html' => '<h4>a</h4><h2>b</h2><h3>c</h3>']]], true],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    #[DataProvider('headingOutlines')]
    public function test_skips_heading_level(array $blocks, bool $expected): void
    {
        $withIds = [];

        foreach ($blocks as $i => $block) {
            $withIds[] = ['id' => 'id-'.$i] + $block;
        }

        $this->assertSame($expected, (new PageBuilderDocument(1, $withIds))->skipsHeadingLevel());
    }
}
