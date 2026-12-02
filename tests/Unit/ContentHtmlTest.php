<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Unit;

use Dandrum\PageBuilder\Contracts\InternalHostResolver;
use Dandrum\PageBuilder\Support\ContentHtml;
use Dandrum\PageBuilder\Tests\Fixtures\ArrayHostResolver;
use Dandrum\PageBuilder\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ContentHtmlTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'http://localhost');
        ArrayHostResolver::$hosts = ['kempen.test'];
        $this->app->singleton(InternalHostResolver::class, ArrayHostResolver::class);
    }

    private function enable(): void
    {
        config()->set('pagebuilder.links.external_attributes', [
            'rel' => 'noopener noreferrer',
            'target' => '_blank',
            'data-umami-event' => 'outbound-click',
        ]);
    }

    public function test_demote_h1_keeps_attributes_and_is_idempotent(): void
    {
        $once = ContentHtml::demoteH1('<H1 class="a">x</H1><h1>y</h1><h2>z</h2><h10>q</h10>');

        $this->assertSame('<h2 class="a">x</h2><h2>y</h2><h2>z</h2><h10>q</h10>', $once);
        $this->assertSame($once, ContentHtml::demoteH1($once));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function internalLinks(): array
    {
        return [
            'relative' => ['/rel'],
            'anchor' => ['#x'],
            'own host' => ['https://localhost/x'],
            'www and port' => ['https://WWW.localhost:8080/x'],
            'resolver host' => ['https://kempen.test/y'],
            'mailto' => ['mailto:a@b.de'],
        ];
    }

    #[DataProvider('internalLinks')]
    public function test_internal_links_get_no_external_attributes(string $href): void
    {
        $this->enable();

        $out = ContentHtml::forDisplay('<p><a href="'.$href.'" rel="nofollow" target="_blank">x</a></p>');

        $this->assertStringNotContainsString('noopener', $out);
        $this->assertStringNotContainsString('data-umami-event', $out);

        if (str_starts_with($href, 'http')) {
            $this->assertSame('<p><a href="'.$href.'">x</a></p>', $out);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function externalLinks(): array
    {
        return [
            'https' => ['https://example.com'],
            'protocol relative' => ['//example.com/x'],
            'lookalike host' => ['http://sub.localhost.evil.com'],
        ];
    }

    #[DataProvider('externalLinks')]
    public function test_external_links_get_exactly_the_configured_attributes(string $href): void
    {
        $this->enable();

        $out = ContentHtml::forDisplay('<a href="'.$href.'" rel="nofollow">x</a>');

        $this->assertSame('<a href="'.$href.'" rel="noopener noreferrer" target="_blank" data-umami-event="outbound-click">x</a>', $out);
    }

    public function test_empty_config_and_text_without_links_stay_byte_identical(): void
    {
        $html = '<p>a <a href="https://example.com" rel="nofollow">x</a> &amp; b</p>';

        $this->assertSame($html, ContentHtml::forDisplay($html));

        $this->enable();

        $this->assertSame('<p>a &amp; b <abbr>x</abbr></p>', ContentHtml::forDisplay('<p>a &amp; b <abbr>x</abbr></p>'));
    }

    public function test_ampersands_stay_escaped_and_a_quote_cannot_inject_an_attribute(): void
    {
        $this->enable();

        $out = ContentHtml::forDisplay('<a href="https://example.com/?a=1&amp;b=2">x</a>');

        $this->assertStringContainsString('href="https://example.com/?a=1&amp;b=2"', $out);

        $out = ContentHtml::forDisplay('<a href="https://example.com/?q=&quot; onmouseover=&quot;alert(1)">x</a>');

        $this->assertStringContainsString('href="https://example.com/?q=&quot; onmouseover=&quot;alert(1)"', $out);
        $this->assertSame(1, substr_count($out, 'href='));
        $this->assertStringNotContainsString('" onmouseover=', $out);
    }

    public function test_h1_is_demoted_in_for_display_too(): void
    {
        $this->assertSame('<h2>a</h2>', ContentHtml::forDisplay('<h1>a</h1>'));
    }
}
