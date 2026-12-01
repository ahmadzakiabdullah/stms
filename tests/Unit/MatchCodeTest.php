<?php

namespace Tests\Unit;

use App\Support\MatchCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MatchCodeTest extends TestCase
{
    /**
     * Shared with resources/js/lib/matchNumber.ts so both implementations
     * produce identical labels.
     */
    public static function vectors(): array
    {
        $vectors = json_decode((string) file_get_contents(__DIR__.'/../fixtures/match-code-vectors.json'), true, flags: JSON_THROW_ON_ERROR);

        return collect($vectors)
            ->mapWithKeys(fn (array $vector, int $index) => ["#{$index} {$vector['expected']}" => [$vector]])
            ->all();
    }

    #[DataProvider('vectors')]
    public function test_effective_code_matches_shared_vectors(array $vector): void
    {
        $this->assertSame($vector['expected'], MatchCode::effective(
            $vector['match_code'],
            $vector['match_number'],
            $vector['sport'],
            $vector['category'],
            $vector['event'],
        ));
    }
}
