<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class EmiratesIdUploadTest extends TestCase
{
    use RefreshDatabase;

    private const SAMPLE = 'C:/Users/webi_/Downloads/EID_AhmadQasim.pdf';

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
    }

    public function test_upload_fills_fields_and_does_not_create_a_tenant(): void
    {
        if (! is_file(self::SAMPLE)) {
            $this->markTestSkipped('Emirates ID sample is not on this machine.');
        }

        $user = User::factory()->create(['is_admin' => true]);
        $upload = new UploadedFile(self::SAMPLE, 'EID_AhmadQasim.pdf', 'application/pdf', null, true);

        $response = $this->actingAs($user)->postJson('/tenants/emirates-id', [
            'file' => $upload,
        ]);

        $response->assertOk();
        $response->assertJson([
            'name' => 'Ahmad Akram Zohdi Qasim',
            'national_id' => '784-1999-1915947-7',
            'nationality' => 'الأردن',
            'expiry' => '2028-04-16',
        ]);
        $this->assertSame(0, Tenant::query()->count());
        $this->assertTrue(
            (new DateTimeImmutable('2026-10-15', new DateTimeZone('Asia/Dubai')))->format('Y-m-d') < $response->json('expiry')
        );
    }
}
