<?php

namespace App\Services;

use App\Models\Participant;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UserService
{
    /**
     * Create a user with optional role assignment.
     * Password is always hashed.
     */
    public function createUser(array $data): User
    {
        $data = $this->constrainManagedData($data);

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'] ?? null,
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'organization_id' => $data['organization_id'] ?? null,
            'participant_id' => $data['participant_id'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        if (! empty($data['roles'])) {
            $roles = Role::whereIn('id', $data['roles'])->get();
            $user->syncRoles($roles);
        }

        if (isset($data['sports'])) {
            $this->syncUserSports($user, $data['sports']);
        }

        Log::info('User created', ['id' => $user->getKey(), 'email' => $user->email, 'org_id' => $user->organization_id]);

        return $user;
    }

    /**
     * Update a user.
     * Only hashes password if provided.
     * Only updates organization_id if explicitly set.
     * Syncs roles if provided in data.
     */
    public function updateUser(User $user, array $data): User
    {
        $data = $this->constrainManagedData($data, $user);

        $updateData = [
            'name' => $data['name'],
            'username' => $data['username'] ?? $user->username,
            'email' => $data['email'],
            'is_active' => $data['is_active'] ?? $user->is_active,
        ];

        if (! empty($data['password'])) {
            $updateData['password'] = Hash::make($data['password']);
        }

        if (isset($data['organization_id'])) {
            $updateData['organization_id'] = $data['organization_id'];
        }

        if (isset($data['participant_id'])) {
            $updateData['participant_id'] = $data['participant_id'];
        } else {
            $updateData['participant_id'] = null;
        }

        $user->update($updateData);

        if (isset($data['roles'])) {
            $roles = Role::whereIn('id', $data['roles'])->get();
            $user->syncRoles($roles);
        }

        if (isset($data['sports'])) {
            $this->syncUserSports($user, $data['sports']);
        }

        Log::info('User updated', ['id' => $user->getKey(), 'email' => $user->email]);

        return $user;
    }

    /**
     * Sync the sports an admin-sport user may manage.
     * Organization-bound users are limited to their tenant; pivot rows always
     * retain the selected sport's organization, including for global users.
     */
    protected function syncUserSports(User $user, array $sports): void
    {
        $orgId = $user->organization_id;

        $assignedSports = Sport::query()
            ->when($orgId, fn ($query) => $query->where('organization_id', $orgId))
            ->whereIn('id', $sports)
            ->get(['id', 'organization_id']);

        $user->sports()->detach();
        foreach ($assignedSports as $sport) {
            $user->sports()->attach($sport->id, ['organization_id' => $sport->organization_id]);
        }
    }

    private function constrainManagedData(array $data, ?User $target = null): array
    {
        $actor = Auth::user();

        if ($actor && ! $actor->hasRole('super-admin')) {
            $data['organization_id'] = $actor->organization_id;
        }

        $organizationId = $data['organization_id'] ?? $target?->organization_id ?? $actor?->organization_id;

        if (array_key_exists('participant_id', $data) && $data['participant_id'] !== null) {
            $participantId = Participant::forOrganization($organizationId)
                ->where('organization_id', $organizationId)
                ->whereKey($data['participant_id'])
                ->value('id');

            if (! $participantId) {
                throw ValidationException::withMessages([
                    'participant_id' => ['The participant must belong to the selected organization.'],
                ]);
            }

            $data['participant_id'] = $participantId;
        }

        if (isset($data['roles'])) {
            $data['roles'] = Role::query()
                ->whereIn('id', $data['roles'])
                ->where('name', '!=', 'super-admin')
                ->pluck('id')
                ->all();
        }

        if (isset($data['sports'])) {
            $sportIds = Sport::query()
                ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
                ->whereIn('id', $data['sports'])
                ->pluck('id')
                ->all();

            if (count($sportIds) !== count(array_unique($data['sports']))) {
                throw ValidationException::withMessages([
                    'sports' => ['All assigned sports must belong to the selected organization.'],
                ]);
            }

            $data['sports'] = $sportIds;
        }

        return $data;
    }

    /**
     * Delete a user (soft delete).
     */
    public function deleteUser(User $user): void
    {
        $user->delete();

        Log::info('User deleted', ['id' => $user->getKey(), 'email' => $user->email]);
    }
}
