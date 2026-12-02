<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Feature;

use Dandrum\PageBuilder\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;

final class ImageMetaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        view()->share('errors', new ViewErrorBag);
    }

    public function test_an_optional_field_with_a_hint_shows_it(): void
    {
        $html = Blade::render('<x-pagebuilder::image-meta prefix="p." :required="$required" :hints="$hints" />', [
            'required' => ['caption', 'credit'],
            'hints' => ['alt' => 'Hint about alt'],
        ]);

        $this->assertStringContainsString('<span class="pb-notice">Hint about alt</span>', $html);
    }

    public function test_a_required_field_shows_no_hint(): void
    {
        $html = Blade::render('<x-pagebuilder::image-meta prefix="p." :required="$required" :hints="$hints" />', [
            'required' => ['alt', 'caption', 'credit'],
            'hints' => ['alt' => 'Hint about alt'],
        ]);

        $this->assertStringNotContainsString('Hint about alt', $html);
    }

    public function test_the_editor_has_a_heading_hint_and_no_h1_button(): void
    {
        $html = Blade::render('<x-pagebuilder::editor :blocks="$blocks" :block-types="[]" :context="[]" />', [
            'blocks' => [['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'paragraph', 'data' => ['html' => '<h2>a</h2>', 'align' => 'left']]],
        ]);

        $this->assertStringContainsString('data-pb-heading-hint', $html);
        $this->assertStringContainsString('The headings skip a level', $html);
        $this->assertStringNotContainsString('data-trix-attribute="heading1"', $html);
        $this->assertStringContainsString('data-trix-attribute="heading2"', $html);
        $this->assertStringContainsString('data-trix-attribute="heading6"', $html);
    }
}
