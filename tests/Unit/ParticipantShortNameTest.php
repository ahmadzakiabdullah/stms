<?php

namespace Tests\Unit;

use App\Models\Participant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ParticipantShortNameTest extends TestCase
{
    public static function slugs(): array
    {
        return [
            'faculty code' => ['ftkip', 'FTKIP'],
            'mixed case code' => ['FaiX', 'FAIX'],
            'code with digits' => ['k2', 'K2'],
            'hyphenated athlete slug' => ['ahmad-zaki', null],
            'too long' => ['facultyofai', null],
            'single letter' => ['a', null],
            'empty' => ['', null],
            'missing' => [null, null],
        ];
    }

    #[DataProvider('slugs')]
    public function test_short_name_comes_only_from_a_plain_code_slug(?string $slug, ?string $expected): void
    {
        $participant = new Participant;
        $participant->setRawAttributes($slug === null ? [] : ['slug' => $slug]);

        $this->assertSame($expected, $participant->publicShortName());
    }
}
