<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Log;

trait HasRolesCare
{

    public function hasPermission(string $permission): bool
    {
        return $this->roles()->whereHas('permissions', function ($query) use ($permission) {
            $query->where('name', $permission);
        })->exists();
    }

    public function hasAnyPermission(array $permissions): bool
    {
        return $this->roles()->whereHas('permissions', function ($query) use ($permissions) {
            $query->whereIn('name', $permissions);
        })->exists();
    }

    public function hasRole(string $role): bool
    {
        return $this->roles->pluck('name')->contains($role);
    }

    public function assignRole(int $roleId): bool
	{
		try {
			$this->roles()->attach($roleId);
			return true; // Successful operation
		} catch (\Exception $e) {
			$message = $e->getMessage();
			Log::info("Failed Assign Role $roleId");
			Log::info($message);
			return false; // Operation failed
		}
	}

	public function removeRole(int $roleId): bool
	{
		try {
			$this->roles()->detach($roleId);
			return true; // Successful operation
		} catch (\Exception $e) {
			$message = $e->getMessage();
			Log::info("Failed Remove Role $roleId");
			Log::info($message);
			return false; // Operation failed
		}
	}
}
