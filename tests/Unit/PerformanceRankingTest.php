<?php

namespace Tests\Unit;

use App\Services\PerformanceService;
use PHPUnit\Framework\TestCase;

class PerformanceRankingTest extends TestCase
{
    private function rank(array $rows, string $order = 'asc'): array
    {
        return PerformanceService::rank(collect($rows), $order)
            ->map(fn (array $row) => [$row['participant_id'], $row['rank']])
            ->all();
    }

    public function test_fastest_time_ranks_first(): void
    {
        $this->assertSame([['b', 1], ['c', 2], ['a', 3]], $this->rank([
            ['participant_id' => 'a', 'value' => 90_000, 'status' => 'ok'],
            ['participant_id' => 'b', 'value' => 60_500, 'status' => 'ok'],
            ['participant_id' => 'c', 'value' => 61_000, 'status' => 'ok'],
        ]));
    }

    public function test_equal_times_share_a_rank_and_the_next_rank_is_skipped(): void
    {
        $this->assertSame([['a', 1], ['b', 2], ['c', 2], ['d', 4]], $this->rank([
            ['participant_id' => 'a', 'value' => 10, 'status' => 'ok'],
            ['participant_id' => 'b', 'value' => 20, 'status' => 'ok'],
            ['participant_id' => 'c', 'value' => 20, 'status' => 'ok'],
            ['participant_id' => 'd', 'value' => 30, 'status' => 'ok'],
        ]));
    }

    public function test_highest_value_ranks_first_when_configured(): void
    {
        $this->assertSame([['b', 1], ['a', 2]], $this->rank([
            ['participant_id' => 'a', 'value' => 5, 'status' => 'ok'],
            ['participant_id' => 'b', 'value' => 9, 'status' => 'ok'],
        ], 'desc'));
    }

    public function test_entries_without_a_finishing_time_are_unranked_and_listed_last(): void
    {
        $this->assertSame([['ok', 1], ['empty', null], ['dnf', null], ['dq', null]], $this->rank([
            ['participant_id' => 'dq', 'value' => null, 'status' => 'dq'],
            ['participant_id' => 'dnf', 'value' => 5, 'status' => 'dnf'],
            ['participant_id' => 'empty', 'value' => null, 'status' => 'ok'],
            ['participant_id' => 'ok', 'value' => 50, 'status' => 'ok'],
        ]));
    }
}
