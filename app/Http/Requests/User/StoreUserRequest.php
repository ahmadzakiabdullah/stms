<?php

namespace App\Http\Requests\User;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    public function rules(): array
    {
        $actor = $this->user();
        $isSuperAdmin = $actor?->hasRole('super-admin') ?? false;
        $organizationId = $actor?->organization_id;
        $superAdminRoleId = $isSuperAdmin ? null : Role::query()
            ->where('name', 'super-admin')
            ->where('guard_name', 'web')
            ->value('id');

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'lowercase', 'alpha_dash', 'min:3', 'max:64', Rule::unique('users', 'username')],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'organization_id' => [
                $isSuperAdmin ? 'nullable' : 'required',
                'uuid',
                $isSuperAdmin
                    ? Rule::exists('organizations', 'id')
                    : Rule::in([$organizationId]),
            ],
            'participant_id' => [
                'nullable',
                'uuid',
                Rule::exists('participants', 'id')->when(
                    ! $isSuperAdmin,
                    fn ($query) => $query->where('organization_id', $organizationId),
                ),
            ],
            'is_active' => ['boolean'],
            'roles' => ['array'],
            'roles.*' => [
                'integer',
                Rule::exists('roles', 'id'),
                Rule::notIn(array_filter([$superAdminRoleId])),
            ],
            'sports' => ['array'],
            'sports.*' => [
                'uuid',
                Rule::exists('sports', 'id')->when(
                    ! $isSuperAdmin,
                    fn ($query) => $query->where('organization_id', $organizationId),
                ),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        // The users form has no organization picker. Without this, users created by a
        // super-admin got no organization, so tenant-scoped validation rejected all their data.
        if (! $this->filled('organization_id')) {
            $organizationId = $this->user()?->organization_id ?? Organization::soleId();

            if ($organizationId) {
                $this->merge(['organization_id' => $organizationId]);
            }
        }
    }
}
