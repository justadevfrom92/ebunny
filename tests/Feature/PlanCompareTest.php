<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Website plan comparison: the script and styles that draw it ship with the site (checked in a browser too). */
class PlanCompareTest extends TestCase
{
    public function test_compare_ships_with_the_website(): void
    {
        $js = file_get_contents(public_path('frontend/js/main.js'));
        foreach (['data-compare', 'compare-bar', 'Compare Plans', 'At 1,000 kWh', 'compare.max'] as $s) {
            $this->assertStringContainsString($s, $js);
        }
        $css = file_get_contents(public_path('frontend/css/style.css'));
        $this->assertStringContainsString('.compare-panel', $css);
        $this->assertStringContainsString('.compare-bar', $css);
    }
}
