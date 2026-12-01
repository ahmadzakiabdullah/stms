<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class ParticipantLogoPathHardeningTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private function updatePayload(Participant $participant, array $extra): array
    {
        return array_merge([
            'name' => $participant->name,
            'slug' => $participant->slug,
            'participant_type' => $participant->participant_type,
        ], $extra);
    }

    public static function maliciousPaths(): array
    {
        return [
            'traversal' => ['logos/../backups/db.png'],
            'backslash' => ['logos\\..\\secret.png'],
            'outside logos' => ['other/file.png'],
            'non image' => ['logos/script.php'],
        ];
    }

    #[DataProvider('maliciousPaths')]
    public function test_malicious_existing_logo_path_is_rejected(string $path): void
    {
        Storage::fake('public');
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        Storage::disk('public')->put('logos/current.png', 'current');
        $participant = Participant::factory()->create(['organization_id' => $org->id, 'logo_path' => 'logos/current.png']);

        $this->actingAs($admin)
            ->put(route('participants.update', $participant), $this->updatePayload($participant, ['logo_path_existing' => $path]))
            ->assertSessionHasErrors('logo_path_existing');

        $this->assertSame('logos/current.png', $participant->fresh()->logo_path);
        Storage::disk('public')->assertExists('logos/current.png');
    }

    public function test_unreferenced_or_other_organization_logo_cannot_be_selected(): void
    {
        Storage::fake('public');
        $org = Organization::factory()->create();
        $otherOrg = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        Storage::disk('public')->put('logos/foreign.png', 'foreign');
        Storage::disk('public')->put('logos/orphan.png', 'orphan');
        Participant::factory()->create(['organization_id' => $otherOrg->id, 'logo_path' => 'logos/foreign.png']);
        $participant = Participant::factory()->create(['organization_id' => $org->id]);

        foreach (['logos/foreign.png', 'logos/orphan.png'] as $path) {
            $this->actingAs($admin)
                ->put(route('participants.update', $participant), $this->updatePayload($participant, ['logo_path_existing' => $path]))
                ->assertSessionHasErrors('logo_path_existing');
        }

        $this->assertNull($participant->fresh()->logo_path);
        Storage::disk('public')->assertExists('logos/foreign.png');
    }

    public function test_reusing_shared_logo_keeps_files_still_referenced(): void
    {
        Storage::fake('public');
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        Storage::disk('public')->put('logos/shared.png', 'shared');
        Storage::disk('public')->put('logos/library.png', 'library');
        Participant::factory()->create(['organization_id' => $org->id, 'logo_path' => 'logos/shared.png']);
        Participant::factory()->create(['organization_id' => $org->id, 'logo_path' => 'logos/library.png']);
        $participant = Participant::factory()->create(['organization_id' => $org->id, 'logo_path' => 'logos/shared.png']);

        $this->actingAs($admin)
            ->put(route('participants.update', $participant), $this->updatePayload($participant, ['logo_path_existing' => 'logos/library.png']))
            ->assertRedirect(route('participants.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('logos/library.png', $participant->fresh()->logo_path);
        // Old logo is still used by another participant, so it must survive.
        Storage::disk('public')->assertExists('logos/shared.png');
        Storage::disk('public')->assertExists('logos/library.png');
    }

    public function test_replaced_logo_is_deleted_when_no_longer_referenced(): void
    {
        Storage::fake('public');
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        Storage::disk('public')->put('logos/old.png', 'old');
        Storage::disk('public')->put('logos/library.png', 'library');
        Participant::factory()->create(['organization_id' => $org->id, 'logo_path' => 'logos/library.png']);
        $participant = Participant::factory()->create(['organization_id' => $org->id, 'logo_path' => 'logos/old.png']);

        $this->actingAs($admin)
            ->put(route('participants.update', $participant), $this->updatePayload($participant, ['logo_path_existing' => 'logos/library.png']))
            ->assertRedirect(route('participants.index'));

        Storage::disk('public')->assertMissing('logos/old.png');
        Storage::disk('public')->assertExists('logos/library.png');
    }
}
