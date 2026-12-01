<?php

namespace Tests\Unit;

use App\Support\SpreadsheetCell;
use PHPUnit\Framework\TestCase;

class SpreadsheetCellTest extends TestCase
{
    public function test_formula_triggers_are_prefixed_with_a_quote(): void
    {
        foreach (['=1+1', '+SUM(A1)', '-2+3*cmd', '@SUM(A1)', "\tx", "\rx"] as $value) {
            $this->assertSame("'".$value, SpreadsheetCell::safe($value));
        }
    }

    public function test_numbers_placeholders_and_plain_text_are_untouched(): void
    {
        foreach ([5, -5, 1.5, '-3', '-2.5', '12', '-', '', 'BC9', '1 - 0', null] as $value) {
            $this->assertSame($value, SpreadsheetCell::safe($value));
        }

        $this->assertSame([1, "'=x", 'ok'], SpreadsheetCell::row([1, '=x', 'ok']));
    }
}
