<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Session;
use App\Models\Sport;
use App\Models\SportCategory;
use App\Models\SquadMember;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FacultySquadHardeningTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: EventParticipant}
     */
    private function setUpFaculty(bool $squadWindowOpen): array
    {
        $org = Organization::factory()->create();
        $session = Session::factory()->create([
            'organization_id' => $org->id,
            'event_registration_deadline' => now()->subWeek()->toDateString(),
            'squad_registration_start_date' => null,
            'squad_registration_deadline' => $squadWindowOpen ? now()->addWeek()->toDateString() : now()->subDay()->toDateString(),
        ]);
        $tournament = Tournament::factory()->create(['organization_id' => $org->id, 'session_id' => $session->id]);
        $sport = Sport::factory()->create(['organization_id' => $org->id]);
        $category = SportCategory::factory()->create([
            'organization_id' => $org->id,
            'sport_id' => $sport->id,
            'quota_mode' => 'fixed',
            'max_athletes_total' => 10,
            'max_male_athletes' => 10,
            'min_male_athletes' => 0,
        ]);
        $event = Event::factory()->create([
            'organization_id' => $org->id,
            'tournament_id' => $tournament->id,
            'sport_id' => $sport->id,
            'sport_category_id' => $category->id,
        ]);
        $participant = Participant::factory()->create(['organization_id' => $org->id, 'session_id' => $session->id]);
        $ep = EventParticipant::create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'participant_id' => $participant->id,
            'status' => 'confirmed',
        ]);

        Role::firstOrCreate(['name' => 'faculty-representative', 'guard_name' => 'web']);
        $user = User::factory()->create(['organization_id' => $org->id, 'participant_id' => $participant->id]);
        $user->assignRole('faculty-representative');

        return [$user, $ep];
    }

    private function squadMember(EventParticipant $ep): SquadMember
    {
        return SquadMember::create([
            'event_participant_id' => $ep->id,
            'organization_id' => $ep->organization_id,
            'name' => 'Ali',
            'role' => 'athlete_male',
            'matrix_no' => 'B000001',
        ]);
    }

    public function test_squad_member_cannot_be_removed_after_squad_window_closes(): void
    {
        [$user, $ep] = $this->setUpFaculty(squadWindowOpen: false);
        $member = $this->squadMember($ep);

        $this->actingAs($user)
            ->delete(route('faculty.squad.destroy', $member))
            ->assertRedirect(route('faculty.registrations'))
            ->assertSessionHas('error', 'Officials and athlete registration is not currently open.');

        $this->assertNotNull(SquadMember::find($member->id));
    }

    public function test_squad_member_can_be_removed_while_window_is_open(): void
    {
        [$user, $ep] = $this->setUpFaculty(squadWindowOpen: true);
        $member = $this->squadMember($ep);

        $this->actingAs($user)
            ->delete(route('faculty.squad.destroy', $member))
            ->assertRedirect(route('faculty.registrations'))
            ->assertSessionHas('success');

        $this->assertNull(SquadMember::find($member->id));
    }

    public function test_import_reads_from_stored_copy_and_cleans_it_up(): void
    {
        Storage::fake('local');
        [$user, $ep] = $this->setUpFaculty(squadWindowOpen: true);
        $capturedPath = null;

        Excel::shouldReceive('import')
            ->once()
            ->withArgs(function ($import, $path, $disk = null) use (&$capturedPath) {
                $capturedPath = $path;

                return $disk === 'local'
                    && is_string($path)
                    && str_starts_with($path, 'imports/squad/')
                    && str_ends_with($path, '.csv')
                    && Storage::disk('local')->exists($path);
            })
            ->andReturnNull();

        $this->actingAs($user)
            ->post(route('faculty.squad.import'), [
                'event_participant_id' => $ep->id,
                'file' => UploadedFile::fake()->createWithContent('squad.csv', "name,role,matrix_no\nAli,athlete_male,B1\n"),
            ])
            ->assertRedirect(route('faculty.registrations'))
            ->assertSessionHas('success');

        $this->assertNotNull($capturedPath);
        Storage::disk('local')->assertMissing($capturedPath);
    }

    public function test_import_failure_does_not_leak_exception_message(): void
    {
        Storage::fake('local');
        [$user, $ep] = $this->setUpFaculty(squadWindowOpen: true);
        Log::spy();

        Excel::shouldReceive('import')->once()->andThrow(new \RuntimeException('Path must not be empty C:\\secret\\tmp'));

        $response = $this->actingAs($user)
            ->post(route('faculty.squad.import'), [
                'event_participant_id' => $ep->id,
                'file' => UploadedFile::fake()->createWithContent('squad.csv', "name,role\nAli,athlete_male\n"),
            ]);

        $response->assertRedirect(route('faculty.registrations'));
        $this->assertStringNotContainsString('Path must not be empty', (string) session('error'));
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Squad import failed'
            && str_contains($context['error'], 'Path must not be empty')
            && $context['event_participant_id'] === $ep->id);
        $this->assertSame([], Storage::disk('local')->allFiles('imports/squad'));
    }
}
