<?php

namespace Tests\Feature;

use Tests\TestCase;

class StylesheetTest extends TestCase
{
    public function test_compiled_stylesheet_carries_the_shared_tokens_and_evening_block(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'Run npm run build first.');

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $this->assertArrayHasKey('resources/css/app.css', $manifest);

        $css = file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));

        $this->assertStringContainsString('--comelo-color-paper', $css);
        $this->assertStringContainsString('.dark', $css);
        $this->assertStringContainsString('--comelo-evening-wood-veil', $css);
        $this->assertStringContainsString('PatrickHand', $css);
        $this->assertStringContainsString('.comelo-wood', $css);
    }
}
