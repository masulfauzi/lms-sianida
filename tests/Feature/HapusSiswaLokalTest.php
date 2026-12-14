<?php

namespace Tests\Feature;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class HapusSiswaLokalTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();
    }

    public function test_tanpa_force_hanya_pratinjau(): void
    {
        $lokal = $this->userWithRole(Role::Siswa);

        $this->artisan('sso:hapus-siswa-lokal')
            ->expectsOutputToContain('1 akun siswa lokal akan dihapus')
            ->assertSuccessful();

        $this->assertFalse($lokal->refresh()->trashed());
    }

    public function test_force_hanya_menghapus_siswa_lokal(): void
    {
        $lokal = $this->userWithRole(Role::Siswa);
        $sso = $this->userWithRole(Role::Siswa, ['username' => 'budi', 'sianida_user_id' => 'sso-1']);
        $guru = $this->userWithRole(Role::Guru);
        $admin = $this->userWithRole(Role::Admin);
        $guruSekaligusSiswa = $this->userWithRole(Role::Guru);
        $guruSekaligusSiswa->assignRole(Role::Siswa->value);

        $this->artisan('sso:hapus-siswa-lokal', ['--force' => true])
            ->expectsOutputToContain('1 akun siswa lokal dihapus')
            ->assertSuccessful();

        $this->assertTrue($lokal->refresh()->trashed());
        $this->assertFalse($sso->refresh()->trashed());
        $this->assertFalse($guru->refresh()->trashed());
        $this->assertFalse($admin->refresh()->trashed());
        $this->assertFalse($guruSekaligusSiswa->refresh()->trashed());
    }

    public function test_tidak_ada_siswa_lokal(): void
    {
        $this->artisan('sso:hapus-siswa-lokal', ['--force' => true])
            ->expectsOutputToContain('Tidak ada akun siswa lokal')
            ->assertSuccessful();
    }
}
