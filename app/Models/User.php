<?php

namespace App\Models;

use App\Support\Access;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'username', 'password', 'is_admin', 'permissions', 'property_ids'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'permissions' => 'array',
            'property_ids' => 'array',
        ];
    }

    /**
     * @return array<int, int>
     */
    public function assignedPropertyIds(): array
    {
        $ids = $this->property_ids ?? [];

        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_map(
            intval(...),
            array_filter($ids, fn (mixed $id) => is_numeric($id) && (int) $id > 0),
        )));
    }

    public function allows(string $permission): bool
    {
        if ($this->is_admin) {
            return true;
        }

        if ($permission === 'property-area') {
            return $this->assignedPropertyIds() !== [] || in_array('properties', $this->permissions ?? [], true);
        }

        if ($permission === 'unit-area') {
            return $this->assignedPropertyIds() !== [] || in_array('units', $this->permissions ?? [], true);
        }

        return in_array($permission, $this->permissions ?? [], true);
    }

    public function canEdit(): bool
    {
        return $this->allows('edit');
    }

    public function canDelete(): bool
    {
        return $this->allows('delete');
    }

    public function homePath(): string
    {
        foreach (Access::paths() as $permission => $path) {
            if ($this->allows($permission)) {
                return $path;
            }
        }

        return '/password';
    }

    /**
     * @return array<int, string>
     */
    public function permissionKeys(): array
    {
        if ($this->is_admin) {
            return array_keys(Access::all());
        }

        return array_values($this->permissions ?? []);
    }
}
