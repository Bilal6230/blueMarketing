<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class BookingProposalBladeSyntaxTest extends TestCase
{
    public function test_proposal_templates_compile_to_valid_php(): void
    {
        foreach ([
            'admin/booking/proposals.blade.php',
            'admin/booking/partials/proposal-editor.blade.php',
            'admin/booking/partials/proposal-detail.blade.php',
        ] as $path) {
            $source = file_get_contents(resource_path('views/'.$path));
            $compiled = Blade::compileString($source);
            try {
                $tokens = token_get_all($compiled, TOKEN_PARSE);
                self::assertNotEmpty($tokens, $path);
            } catch (\ParseError $error) {
                self::fail($path.': '.$error->getMessage());
            }
        }
    }
}
