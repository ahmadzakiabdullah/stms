<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Result;
use App\Models\Session;
use App\Models\Sport;
use App\Models\SquadMember;
use App\Models\Tournament;
use App\Models\User;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class CertificateTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $organization;

    private Session $session;

    private Event $event;

    /** @var array<string, Participant> */
    private array $faculties = [];

    /** @var array<string, SquadMember> */
    private array $members = [];

    private Fixture $bronze;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['is_active' => true]);
        $this->session = Session::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'name' => 'SAF 2026', 'slug' => 'saf-2026']);
        config(['app.public_org_slug' => $this->organization->slug]);
        $tournament = Tournament::factory()->forSession($this->session)->create();
        $sport = Sport::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Badminton', 'name_ms' => 'Badminton']);
        $this->event = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'name' => 'Mixed Doubles', 'name_ms' => 'Beregu Campuran']);

        foreach (['alpha' => 'Fakulti A', 'beta' => 'Fakulti B', 'gamma' => 'Fakulti C', 'delta' => 'Fakulti D'] as $key => $name) {
            $this->faculties[$key] = Participant::factory()->create(['organization_id' => $this->organization->id, 'session_id' => $this->session->id, 'is_active' => true, 'name' => $name]);
            $entry = EventParticipant::factory()->create(['organization_id' => $this->organization->id, 'event_id' => $this->event->id, 'participant_id' => $this->faculties[$key]->id, 'status' => 'confirmed']);
            $this->members[$key] = SquadMember::factory()->create([
                'organization_id' => $this->organization->id,
                'event_participant_id' => $entry->id,
                'name' => 'Atlet '.strtoupper($key),
                'role' => 'athlete_male',
                'matrix_no' => 'b'.strtoupper(substr($key, 0, 1)).'123',
                'identification_no' => '900101-01-'.str_pad((string) (count($this->members) + 1), 4, '0', STR_PAD_LEFT),
            ]);
        }

        $this->playMatch('final', 'alpha', 'beta', Result::STATUS_APPROVED);
        $this->bronze = $this->playMatch('bronze', 'gamma', 'delta', Result::STATUS_LOCKED);
    }

    public function test_certificates_wait_for_every_result_to_be_official(): void
    {
        $this->bronze->result->update(['status' => Result::STATUS_SUBMITTED]);
        $admin = $this->createOrgAdmin($this->organization);

        $this->assertSame('results_pending', app(CertificateService::class)->readiness($this->event)['reason']);
        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id))->assertSessionHas('error');
        $this->assertSame(0, Certificate::query()->count());
    }

    public function test_issuing_gives_everyone_participation_and_the_podium_achievement(): void
    {
        $admin = $this->createOrgAdmin($this->organization);

        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id))->assertSessionHas('success');

        // 4 participation + places 1, 2 and 3 (place 4 is not an achievement rank by default).
        $this->assertSame(4, Certificate::query()->where('type', Certificate::TYPE_PARTICIPATION)->count());
        $achievements = Certificate::query()->where('type', Certificate::TYPE_ACHIEVEMENT)->pluck('rank', 'participant_id');
        $this->assertSame([1, 2, 3], $achievements->sort()->values()->all());
        $this->assertSame(1, $achievements[$this->faculties['alpha']->id]);
        $this->assertArrayNotHasKey($this->faculties['delta']->id, $achievements->all());

        $certificate = Certificate::query()->where('squad_member_id', $this->members['alpha']->id)->where('type', Certificate::TYPE_ACHIEVEMENT)->first();
        $this->assertSame('BA123', $certificate->recipient_matrix_no);
        $this->assertSame('Beregu Campuran', $certificate->event_name_ms);
        $this->assertMatchesRegularExpression('/^SAF2026-\d{5}$/', $certificate->serial_no);
        $this->assertSame(7, Certificate::query()->distinct()->count('serial_no'));
    }

    public function test_issuing_again_only_adds_what_is_missing(): void
    {
        $admin = $this->createOrgAdmin($this->organization);
        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id));

        $entry = $this->members['alpha']->eventParticipant;
        SquadMember::factory()->create(['organization_id' => $this->organization->id, 'event_participant_id' => $entry->id, 'role' => 'coach', 'is_active' => true]);
        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id));

        // 7 from the first run, plus participation and achievement for the new coach.
        $this->assertSame(9, Certificate::query()->count());
        $this->assertSame(9, CertificateTemplate::query()->value('last_sequence'));
    }

    public function test_a_certificate_keeps_what_it_said_when_the_squad_changes(): void
    {
        $admin = $this->createOrgAdmin($this->organization);
        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id));

        $this->members['alpha']->update(['name' => 'Nama Baharu']);
        $this->members['alpha']->delete();

        $certificate = Certificate::query()->where('type', Certificate::TYPE_PARTICIPATION)->where('faculty_name', 'Fakulti A')->first();
        $this->assertSame('Atlet ALPHA', $certificate->recipient_name);
        $this->assertNull($certificate->squad_member_id);
    }

    public function test_revoking_shows_on_the_verification_page_and_allows_a_fresh_issue(): void
    {
        $admin = $this->createOrgAdmin($this->organization);
        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id));
        $certificate = Certificate::query()->first();

        $this->actingAs($admin)->post(route('certificates.events.revoke', $this->event->id), ['reason' => 'Keputusan dipinda'])->assertSessionHas('success');
        $this->assertSame(0, Certificate::query()->valid()->count());

        auth()->logout();
        $this->get(route('public.certificates.verify', $certificate->verification_code))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/CertificateVerify')
            ->where('certificate.valid', false)
            ->where('certificate.serial_no', $certificate->serial_no));

        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id));
        $this->assertSame(7, Certificate::query()->valid()->count());
        $this->assertSame(14, CertificateTemplate::query()->value('last_sequence'));
    }

    public function test_faculty_only_downloads_its_own_certificates(): void
    {
        $this->actingAs($this->createOrgAdmin($this->organization))->post(route('certificates.events.issue', $this->event->id));
        $faculty = $this->facultyUser('alpha');
        $own = Certificate::query()->where('participant_id', $this->faculties['alpha']->id)->first();
        $other = Certificate::query()->where('participant_id', $this->faculties['beta']->id)->first();

        $this->actingAs($faculty)->get(route('certificates.pdf', $own->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($faculty)->get(route('certificates.pdf', $other->id))->assertForbidden();
        $this->actingAs($faculty)->post(route('certificates.events.issue', $this->event->id))->assertForbidden();
        $this->actingAs($faculty)->post(route('certificates.revoke', $own->id), ['reason' => 'Cubaan'])->assertForbidden();

        $this->actingAs($faculty)->get(route('certificates.events.show', $this->event->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Certificates/Event')
            ->where('canIssue', false)
            ->has('certificates', 2));

        $this->actingAs($faculty)->get(route('certificates.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('isFaculty', true)
            ->where('template', null)
            ->has('events', 1)
            ->where('events.0.counts.achievement', 1));
    }

    public function test_event_pdf_holds_only_the_faculty_certificates(): void
    {
        $this->actingAs($this->createOrgAdmin($this->organization))->post(route('certificates.events.issue', $this->event->id));

        $this->actingAs($this->facultyUser('delta'))->get(route('certificates.events.pdf', $this->event->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->facultyUser('delta'))->get(route('certificates.events.pdf', ['event' => $this->event->id, 'part' => 2]))->assertNotFound();
    }

    public function test_faculty_pdf_holds_every_valid_certificate_of_that_faculty(): void
    {
        $admin = $this->createOrgAdmin($this->organization);
        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id));
        $alpha = $this->faculties['alpha'];
        // A revoked certificate is left out of the PDF and the faculty count.
        Certificate::query()->where('participant_id', $alpha->id)->where('type', Certificate::TYPE_ACHIEVEMENT)->update(['revoked_at' => now()]);
        $url = fn (Participant $faculty, int $part = 1) => route('certificates.faculties.pdf', ['session' => $this->session->id, 'participant' => $faculty->id, 'part' => $part]);

        $this->actingAs($this->facultyUser('alpha'))->get($url($alpha))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->facultyUser('alpha'))->get($url($this->faculties['beta']))->assertForbidden();
        $this->actingAs($this->facultyUser('alpha'))->get($url($alpha, 2))->assertNotFound();
        $this->actingAs($admin)->get($url($this->faculties['beta']))->assertOk();

        $adminSport = $this->createAdminSport($this->organization);
        $adminSport->sports()->attach($this->event->sport_id, ['organization_id' => $this->organization->id]);
        $this->actingAs($adminSport->fresh())->get($url($alpha))->assertForbidden();

        $outsider = $this->createOrgAdmin(Organization::factory()->create());
        $this->actingAs($outsider)->get($url($alpha))->assertNotFound();

        $this->actingAs($admin)->get(route('certificates.index'))->assertInertia(fn (Assert $page) => $page
            ->has('faculties', 4)
            ->where('faculties.0.name', 'Fakulti A')
            ->where('faculties.0.count', 1)
            ->where('faculties.1.count', 2));
        $this->actingAs($this->facultyUser('beta'))->get(route('certificates.index'))->assertInertia(fn (Assert $page) => $page
            ->has('faculties', 1)
            ->where('faculties.0.id', $this->faculties['beta']->id));
        $this->actingAs($adminSport->fresh())->get(route('certificates.index'))->assertInertia(fn (Assert $page) => $page->has('faculties', 0));
    }

    public function test_certificate_pdf_carries_a_qr_code_of_the_verification_link(): void
    {
        $this->actingAs($this->createOrgAdmin($this->organization))->post(route('certificates.events.issue', $this->event->id));
        $certificate = Certificate::query()->first();

        $view = null;
        View::composer('certificates.pdf', function ($composed) use (&$view) {
            $view = $composed;
        });
        $this->get(route('certificates.pdf', $certificate->id))->assertOk();

        $page = $view->getData()['pages'][0];
        $this->assertStringEndsWith('/sijil/sahkan/'.$certificate->verification_code, $page['verify_url']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $page['qr']);
        $this->assertStringContainsString('<svg', base64_decode(substr($page['qr'], strlen('data:image/svg+xml;base64,'))));
    }

    public function test_admin_sport_issues_only_for_assigned_sports(): void
    {
        $adminSport = $this->createAdminSport($this->organization);
        $this->actingAs($adminSport)->post(route('certificates.events.issue', $this->event->id))->assertForbidden();

        $adminSport->sports()->attach($this->event->sport_id, ['organization_id' => $this->organization->id]);
        $this->actingAs($adminSport->fresh())->post(route('certificates.events.issue', $this->event->id))->assertSessionHas('success');
    }

    public function test_other_organizations_cannot_reach_the_certificates(): void
    {
        $this->actingAs($this->createOrgAdmin($this->organization))->post(route('certificates.events.issue', $this->event->id));
        $certificate = Certificate::query()->first();
        $outsider = $this->createOrgAdmin(Organization::factory()->create());

        $this->actingAs($outsider)->get(route('certificates.pdf', $certificate->id))->assertNotFound();
        $this->actingAs($outsider)->post(route('certificates.events.issue', $this->event->id))->assertNotFound();
    }

    public function test_public_lookup_needs_both_numbers_and_an_open_template(): void
    {
        $this->actingAs($this->createOrgAdmin($this->organization))->post(route('certificates.events.issue', $this->event->id));
        auth()->logout();

        $this->get(route('public.certificates.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Certificates')->where('open', false));
        $this->post(route('public.certificates.lookup'), ['matrix_no' => 'BA123', 'identification_no' => '900101010001'])
            ->assertInertia(fn (Assert $page) => $page->where('open', false)->has('results', 0));

        CertificateTemplate::query()->update(['public_lookup_enabled' => true]);

        $this->post(route('public.certificates.lookup'), ['matrix_no' => 'BA123', 'identification_no' => '900101-01-9999'])
            ->assertInertia(fn (Assert $page) => $page->where('searched', true)->has('results', 0));

        $response = $this->post(route('public.certificates.lookup'), ['matrix_no' => ' ba-123 ', 'identification_no' => '900101010001']);
        $response->assertInertia(fn (Assert $page) => $page->has('results', 2));

        $url = $response->viewData('page')['props']['results'][0]['download_url'];
        $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');

        $certificate = Certificate::query()->where('recipient_matrix_no', 'BA123')->first();
        $this->get(route('public.certificates.download', $certificate->id))->assertForbidden();
    }

    public function test_public_lookup_is_rate_limited(): void
    {
        CertificateTemplate::query()->create(['organization_id' => $this->organization->id, 'session_id' => $this->session->id, 'serial_prefix' => 'SAF', 'achievement_ranks' => [1, 2, 3], 'public_lookup_enabled' => true]);

        for ($attempt = 0; $attempt < config('certificates.lookup_per_minute'); $attempt++) {
            $this->post(route('public.certificates.lookup'), ['matrix_no' => 'X'.$attempt, 'identification_no' => '1'])->assertOk();
        }

        $this->post(route('public.certificates.lookup'), ['matrix_no' => 'X', 'identification_no' => '1'])->assertStatus(429);
    }

    public function test_unknown_verification_code_shows_not_found(): void
    {
        $this->get(route('public.certificates.verify', 'NOSUCHCODE12'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('code', 'NOSUCHCODE12')
            ->where('certificate', null));
    }

    public function test_template_saves_signatory_and_private_images(): void
    {
        Storage::fake('local');
        $admin = $this->createOrgAdmin($this->organization);

        $this->actingAs($admin)->post(route('certificates.template.update'), [
            'session_id' => $this->session->id,
            'serial_prefix' => 'saf20',
            'achievement_ranks' => [1, 2],
            'signatory_name' => 'Pengarah Pusat Sukan',
            'signatory_title' => 'Pengarah',
            'public_lookup_enabled' => true,
            'signature' => UploadedFile::fake()->image('ttd.png', 400, 120),
        ])->assertSessionHas('success');

        $template = CertificateTemplate::query()->firstOrFail();
        $this->assertSame('SAF20', $template->serial_prefix);
        $this->assertSame([1, 2], $template->achievementRanks());
        Storage::disk('local')->assertExists($template->signature_path);

        $this->actingAs($admin)->post(route('certificates.events.issue', $this->event->id));
        $this->assertSame(2, Certificate::query()->where('type', Certificate::TYPE_ACHIEVEMENT)->count());
        $this->actingAs($admin)->get(route('certificates.pdf', Certificate::query()->first()->id))->assertOk();
    }

    public function test_template_rejects_svg_and_faculty_users(): void
    {
        $payload = ['session_id' => $this->session->id, 'serial_prefix' => 'SAF', 'achievement_ranks' => [1], 'public_lookup_enabled' => false];

        $this->actingAs($this->facultyUser('alpha'))->post(route('certificates.template.update'), $payload)->assertForbidden();
        $this->actingAs($this->createOrgAdmin($this->organization))
            ->post(route('certificates.template.update'), [...$payload, 'background' => UploadedFile::fake()->create('bg.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('background');
    }

    public function test_index_shows_readiness_to_issuers(): void
    {
        $this->actingAs($this->createOrgAdmin($this->organization))->get(route('certificates.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Certificates/Index')
            ->where('canManageTemplate', true)
            ->where('template.serial_prefix', 'SAF2026')
            ->has('events', 1)
            ->where('events.0.readiness.ready', true));
    }

    private function playMatch(string $stage, string $home, string $away, string $status): Fixture
    {
        $fixture = Fixture::factory()->completed()->create([
            'organization_id' => $this->organization->id,
            'event_id' => $this->event->id,
            'stage' => $stage,
            'home_participant_id' => $this->faculties[$home]->id,
            'away_participant_id' => $this->faculties[$away]->id,
        ]);
        Result::factory()->forOrganization($this->organization)->create([
            'match_id' => $fixture->id,
            'score_home' => 2,
            'score_away' => 0,
            'winner_participant_id' => $this->faculties[$home]->id,
            'status' => $status,
        ]);

        return $fixture->load('result');
    }

    private function facultyUser(string $key): User
    {
        $user = $this->createUserInOrganization($this->organization, ['participant_id' => $this->faculties[$key]->id]);
        $user->assignRole(Role::firstOrCreate(['name' => 'faculty-representative', 'guard_name' => 'web']));

        return $user;
    }
}
