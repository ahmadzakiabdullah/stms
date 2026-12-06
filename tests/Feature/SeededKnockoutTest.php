<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventPerformance;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Result;
use App\Models\Session;
use App\Models\Tournament;
use App\Services\EventPodiumService;
use App\Services\KnockoutStageService;
use App\Services\ResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * A qualification round ranks the entries; the top 8 play a seeded knockout
 * (1v8, 4v5, 2v7, 3v6) that decides the medals. Reference data: SAF 2026
 * Memanah Campuran (overall team qualification score, then Mix Team Event).
 */
class SeededKnockoutTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private const QUALIFICATION = [
        'ftkm' => 304, 'ftke' => 492, 'ftkek' => 363, 'faix' => 458,
        'fptt' => 255, 'ftkip' => 305, 'step' => 470, 'ftmk' => 372,
    ];

    private Organization $org;

    private Event $event;

    /** @var array<string, Participant> */
    private array $teams = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 30.2]])]);

        $this->org = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $this->org->id, 'is_active' => true]);
        config(['app.public_org_slug' => $this->org->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $this->event = Event::factory()->forTournament($tournament)->create(['format' => Event::FORMAT_SEEDED_KNOCKOUT]);

        foreach (array_keys(self::QUALIFICATION) as $slug) {
            $this->teams[$slug] = Participant::factory()->create(['organization_id' => $this->org->id, 'session_id' => $session->id, 'slug' => $slug, 'name' => strtoupper($slug), 'is_active' => true]);
            EventParticipant::query()->create([
                'organization_id' => $this->org->id,
                'event_id' => $this->event->id,
                'participant_id' => $this->teams[$slug]->id,
                'registration_date' => now(),
                'status' => 'confirmed',
            ]);
        }
    }

    private function recordQualification(array $scores, bool $approve = true): void
    {
        foreach ($scores as $slug => $score) {
            EventPerformance::query()->create([
                'organization_id' => $this->org->id,
                'event_id' => $this->event->id,
                'participant_id' => $this->teams[$slug]->id,
                'value' => $score,
                'status' => 'ok',
            ]);
        }

        if ($approve) {
            $this->event->forceFill(['performances_approved_at' => now()])->save();
        }
    }

    private function fixture(string $stage, int $round): Fixture
    {
        return Fixture::query()->where('event_id', $this->event->id)->where('stage', $stage)->where('round', $round)->firstOrFail();
    }

    /** @return array{0: ?string, 1: ?string} slugs of home and away */
    private function sides(string $stage, int $round): array
    {
        $fixture = $this->fixture($stage, $round);
        $slug = fn (?string $id) => $id ? array_search($id, array_map(fn (Participant $team) => $team->id, $this->teams), true) : null;

        return [$slug($fixture->home_participant_id), $slug($fixture->away_participant_id)];
    }

    /** Records an approved result with the winner only (no score kept). */
    private function win(string $stage, int $round, string $winner): void
    {
        $result = app(ResultService::class)->create($this->org, [
            'match_id' => $this->fixture($stage, $round)->id,
            'winner_participant_id' => $this->teams[$winner]->id,
        ]);
        $result->update(['status' => Result::STATUS_APPROVED]);
    }

    public function test_archery_bracket_is_seeded_from_qualification_and_decides_the_podium(): void
    {
        $this->actingAs($this->createOrgAdmin($this->org));
        $this->recordQualification(self::QUALIFICATION);

        $this->assertSame(8, app(KnockoutStageService::class)->generateSeeded($this->event->fresh()));

        // Ranking: FTKE 492, STEP 470, FAIX 458, FTMK 372, FTKEK 363, FTKIP 305, FTKM 304, FPTT 255.
        $this->assertSame(['ftke', 'fptt'], $this->sides('quarter_final', 1));
        $this->assertSame(['ftmk', 'ftkek'], $this->sides('quarter_final', 2));
        $this->assertSame(['step', 'ftkm'], $this->sides('quarter_final', 3));
        $this->assertSame(['faix', 'ftkip'], $this->sides('quarter_final', 4));
        $this->assertSame([null, null], $this->sides('semi_final', 1));

        $this->win('quarter_final', 1, 'ftke');
        $this->win('quarter_final', 2, 'ftmk');
        $this->win('quarter_final', 3, 'step');
        $this->win('quarter_final', 4, 'ftkip');
        $this->assertSame(['ftke', 'ftmk'], $this->sides('semi_final', 1));
        $this->assertSame(['step', 'ftkip'], $this->sides('semi_final', 2));

        $this->win('semi_final', 1, 'ftmk');
        $this->win('semi_final', 2, 'step');
        $this->assertSame(['ftmk', 'step'], $this->sides('final', 4));
        $this->assertSame(['ftke', 'ftkip'], $this->sides('bronze', 3));

        $this->win('final', 4, 'step');
        $this->win('bronze', 3, 'ftke');

        // Official result: Johan STEP, Naib Johan FTMK, Ke-3 FTKE, Ke-4 FTKIP (not the qualification order).
        $placings = app(EventPodiumService::class)->placings($this->event->fresh())
            ->map(fn (array $row) => [array_search($row['participant_id'], array_map(fn (Participant $team) => $team->id, $this->teams), true), $row['rank']])
            ->all();
        $this->assertSame([['step', 1], ['ftmk', 2], ['ftke', 3], ['ftkip', 4]], $placings);
    }

    public function test_semi_final_sides_are_labelled_by_the_quarter_final_they_come_from(): void
    {
        $this->actingAs($this->createOrgAdmin($this->org));
        $this->recordQualification(self::QUALIFICATION);
        app(KnockoutStageService::class)->generateSeeded($this->event->fresh());

        $semi = $this->fixture('semi_final', 1)->load('event');
        $quarter = $this->fixture('quarter_final', 1)->load('event');
        $labels = app(KnockoutStageService::class)->placeholders($semi);

        $this->assertSame('Winner '.$quarter->display_code, $labels['home']['name']);
    }

    public function test_four_ranked_entries_play_semi_finals_one_v_four_and_two_v_three(): void
    {
        $this->recordQualification(['ftke' => 492, 'step' => 470, 'faix' => 458, 'ftmk' => 372]);

        $this->assertSame(4, app(KnockoutStageService::class)->generateSeeded($this->event->fresh()));
        $this->assertSame(['ftke', 'ftmk'], $this->sides('semi_final', 1));
        $this->assertSame(['step', 'faix'], $this->sides('semi_final', 2));
    }

    public function test_bracket_waits_for_approved_qualification_and_an_untied_cut_off(): void
    {
        $this->recordQualification(self::QUALIFICATION, approve: false);

        $this->assertFalse(app(KnockoutStageService::class)->canSeed($this->event->fresh()));
        $this->expectException(\InvalidArgumentException::class);
        app(KnockoutStageService::class)->generateSeeded($this->event->fresh());
    }

    public function test_a_tie_across_the_cut_off_must_be_broken_first(): void
    {
        $extra = Participant::factory()->create(['organization_id' => $this->org->id, 'slug' => 'extra', 'is_active' => true]);
        EventParticipant::query()->create(['organization_id' => $this->org->id, 'event_id' => $this->event->id, 'participant_id' => $extra->id, 'registration_date' => now(), 'status' => 'confirmed']);
        $this->teams['extra'] = $extra;
        $this->recordQualification([...self::QUALIFICATION, 'extra' => 255]);

        $this->expectExceptionMessage('Qualification places 8 and 9 are tied');
        app(KnockoutStageService::class)->generateSeeded($this->event->fresh());
    }

    public function test_matches_page_offers_the_seeded_bracket_and_generates_it(): void
    {
        $admin = $this->createOrgAdmin($this->org);
        $this->recordQualification(self::QUALIFICATION);

        $this->actingAs($admin)
            ->get(route('matches.index', ['event' => $this->event->slug]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedEventId', $this->event->id)
                ->where('knockout.seeded', true)
                ->where('knockout.can_seed', true));

        $this->actingAs($admin)
            ->post(route('matches.generate-knockout', $this->event))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, '8 fixtures'));

        $this->assertSame(4, Fixture::query()->where('event_id', $this->event->id)->where('stage', 'quarter_final')->count());
    }

    public function test_seeded_event_records_qualification_scores_and_has_no_draw(): void
    {
        $admin = $this->createOrgAdmin($this->org);

        $this->actingAs($admin)
            ->get(route('events.performances', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('event.kind', 'points')->where('event.order', 'desc'));

        $this->actingAs($admin)
            ->post(route('events.draw', $this->event))
            ->assertRedirect(route('events.performances', $this->event));
    }
}
