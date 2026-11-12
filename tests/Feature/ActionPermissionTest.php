<?php

namespace Tests\Feature;

use App\Enums\PropertyKind;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Nationalities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActionPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
    }

    public function test_section_access_without_edit_or_delete_is_read_only(): void
    {
        $tenant = $this->tenant();
        $viewer = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['tenants', 'collections'],
        ]);

        $this->actingAs($viewer)->get('/tenants')->assertOk();
        $this->actingAs($viewer)->get('/tenants/create')->assertForbidden();
        $this->actingAs($viewer)->get('/collections')->assertOk();
        $this->actingAs($viewer)->get('/collections/create')->assertForbidden();
        $this->actingAs($viewer)->put('/tenants/'.$tenant->id, $this->tenantPayload('اسم جديد'))->assertForbidden();
        $this->actingAs($viewer)->delete('/tenants/'.$tenant->id)->assertForbidden();
    }

    public function test_edit_permission_allows_create_and_update_but_not_delete(): void
    {
        $tenant = $this->tenant();
        $editor = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['tenants', 'edit'],
        ]);

        $this->actingAs($editor)->get('/tenants/create')->assertOk();
        $this->actingAs($editor)->put('/tenants/'.$tenant->id, $this->tenantPayload('اسم معدّل'))->assertRedirect();
        $this->assertSame('اسم معدّل', $tenant->fresh()->name);
        $this->actingAs($editor)->delete('/tenants/'.$tenant->id)->assertForbidden();
        $this->assertNotNull($tenant->fresh());
    }

    public function test_delete_permission_allows_destroy_without_edit(): void
    {
        $tenant = $this->tenant();
        $remover = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['tenants', 'delete'],
        ]);

        $this->actingAs($remover)->get('/tenants/create')->assertForbidden();
        $this->actingAs($remover)->delete('/tenants/'.$tenant->id)->assertRedirect();
        $this->assertNull($tenant->fresh());
    }

    public function test_admin_grants_edit_and_delete_on_the_user_form(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $staff = User::factory()->create([
            'username' => 'staff_user',
            'is_admin' => false,
            'permissions' => ['dashboard'],
        ]);

        $this->actingAs($admin)->put('/users/'.$staff->id, [
            'name' => $staff->name,
            'username' => $staff->username,
            'is_admin' => false,
            'permissions' => ['dashboard', 'tenants', 'edit'],
            'property_ids' => [],
        ])->assertRedirect('/users');

        $this->assertEqualsCanonicalizing(['dashboard', 'tenants', 'edit'], $staff->fresh()->permissionKeys());
    }

    public function test_admin_always_has_edit_and_delete(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $property = Property::query()->create([
            'name' => 'عمارة',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '1',
        ]);

        $this->actingAs($admin)->get('/properties/create')->assertOk();
        $this->actingAs($admin)->get('/properties/'.$property->id.'/edit')->assertOk();
        $this->actingAs($admin)->delete('/properties/'.$property->id)->assertRedirect();
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->create([
            'name' => 'مستأجر',
            'kind' => 'person',
            'phone' => '0501234567',
            'national_id' => '784199012345678',
            'nationality' => Nationalities::values()[0],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function tenantPayload(string $name): array
    {
        return [
            'name' => $name,
            'kind' => 'person',
            'phone' => '0501234567',
            'national_id' => '784199012345678',
            'nationality' => Nationalities::values()[0],
        ];
    }
}
