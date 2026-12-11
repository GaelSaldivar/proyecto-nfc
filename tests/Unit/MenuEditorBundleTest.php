<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** El sitio sirve public/menu-editor.js, que se arma con `npm run build` a partir de resources/qr. */
class MenuEditorBundleTest extends TestCase
{
    public function test_public_editor_matches_its_sources(): void
    {
        $root = dirname(__DIR__, 2);
        $sources = implode("\n", array_map(fn ($f) => file_get_contents("{$root}/resources/qr/{$f}"), ['menu-excel.js', 'menu-editor.js']));
        $this->assertTrue(
            $sources === file_get_contents("{$root}/public/menu-editor.js"),
            'public/menu-editor.js no está al día: corre `npm run build` después de cambiar resources/qr/menu-editor.js o menu-excel.js.'
        );
    }
}
