<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use App\Models\WorkRealization;
use App\Services\CurrentClientService;

class WorkRealizationPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->status === 'active' && ($user->is_super_admin || $user->clients()->wherePivot('status', 'active')->exists());
    }

    /**
     * Determine whether the user can view the model.
     * An employee sees realizations assigned to them or created by them; any
     * other role granted the "realizations" menu sees every client realization.
     */
    public function view(User $user, WorkRealization $workRealization): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->is_super_admin) {
            return true;
        }

        $client = Client::query()->find($workRealization->client_id);

        if ($client && in_array($user->roleCodeFor($client), ['leader', 'employee'], true)) {
            return $this->belongsToEmployee($user, $workRealization) || $workRealization->created_by === $user->id;
        }

        return true;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        $client = app(CurrentClientService::class);

        return $user->status === 'active'
            && ($user->is_super_admin || ($client->isResolved() && in_array($user->roleCodeFor($client->get()), ['admin', 'leader', 'employee'], true)));
    }

    /**
     * Determine whether the user can update the model. Only admins and super admins edit a
     * saved realization, whoever created it or is assigned to it.
     */
    public function update(User $user, WorkRealization $workRealization): bool
    {
        return $this->adminUpdate($user, $workRealization);
    }

    /**
     * Determine whether the admin or super admin can edit the realization master data.
     */
    public function adminUpdate(User $user, WorkRealization $workRealization): bool
    {
        $client = app(CurrentClientService::class);

        return $user->status === 'active'
            && $client->isResolved()
            && $workRealization->client_id === $client->id()
            && ($user->is_super_admin || $user->roleCodeFor($client->get()) === 'admin');
    }

    /**
     * Determine whether the user can assign employees to a saved realization. Assigning
     * re-splits the pay, so it follows the edit permission.
     */
    public function assign(User $user, WorkRealization $workRealization): bool
    {
        return $this->adminUpdate($user, $workRealization);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, WorkRealization $workRealization): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, WorkRealization $workRealization): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, WorkRealization $workRealization): bool
    {
        return false;
    }

    private function belongsToEmployee(User $user, WorkRealization $workRealization): bool
    {
        return $workRealization->employeeAssignments()
            ->whereHas('employee', fn ($query) => $query->where('user_id', $user->id))
            ->exists();
    }
}
