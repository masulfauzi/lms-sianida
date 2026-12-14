<?php

namespace Tests\Feature;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class TautkanGuruTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    private const URL = 'https://sianida.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();

        config([
            'services.sianida.url' => self::URL,
            'services.sianida.secret' => 'lms-secret-test',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $guru
     */
    private function fakeDaftar(array $guru): void
    {
        Http::fake([self::URL.'/api/lms/guru' => Http::response([
            'total' => count($guru),
            'guru' => array_map(fn (array $g) => array_merge([
                'guru_id' => 'g-'.$g['username'],
                'name' => 'Guru '.$g['username'],
                'nip' => '1980',
                'is_aktif' => true,
            ], $g), $guru),
        ])]);
    }

    public function test_pratinjau_tidak_mengubah_apa_pun(): void
    {
        $guru = $this->userWithRole(Role::Guru, ['email' => 'ani@sekolah.sch.id']);
        $this->fakeDaftar([['user_id' => 'sid-ani', 'username' => 'bu_ani', 'email' => 'ani@sekolah.sch.id']]);

        $this->artisan('sso:tautkan-guru')
            ->expectsOutputToContain('1 guru cocok')
            ->expectsOutputToContain('Pratinjau saja')
            ->assertSuccessful();

        $this->assertNull($guru->refresh()->sianida_user_id);
        Http::assertSent(fn (Request $r) => $r->url() === self::URL.'/api/lms/guru' && $r->hasHeader('X-LMS-Secret', 'lms-secret-test'));
    }

    public function test_force_menautkan_guru_yang_cocok(): void
    {
        $ani = $this->userWithRole(Role::Guru, ['email' => 'Ani@Sekolah.sch.id']);
        $this->fakeDaftar([['user_id' => 'sid-ani', 'username' => 'bu_ani', 'email' => 'ani@sekolah.sch.id', 'nip' => '1999']]);

        $this->artisan('sso:tautkan-guru', ['--force' => true])
            ->expectsOutputToContain('1 guru ditautkan')
            ->assertSuccessful();

        $ani->refresh();
        $this->assertSame('sid-ani', $ani->sianida_user_id);
        $this->assertSame('bu_ani', $ani->username);
        $this->assertSame('1999', $ani->nip);
    }

    public function test_melaporkan_dan_melewati_yang_bermasalah(): void
    {
        $tanpaPasangan = $this->userWithRole(Role::Guru, ['email' => 'hilang@sekolah.sch.id']);
        $ganda = $this->userWithRole(Role::Guru, ['email' => 'ganda@sekolah.sch.id']);
        $sudahDipakai = $this->userWithRole(Role::Guru, ['email' => 'dipakai@sekolah.sch.id']);
        $this->userWithRole(Role::Guru, ['email' => 'lain@sekolah.sch.id', 'username' => 'x', 'sianida_user_id' => 'sid-dipakai']);

        $this->fakeDaftar([
            ['user_id' => 'sid-g1', 'username' => 'g1', 'email' => 'ganda@sekolah.sch.id'],
            ['user_id' => 'sid-g2', 'username' => 'g2', 'email' => 'ganda@sekolah.sch.id'],
            ['user_id' => 'sid-dipakai', 'username' => 'dipakai', 'email' => 'dipakai@sekolah.sch.id'],
        ]);

        $this->artisan('sso:tautkan-guru', ['--force' => true])
            ->expectsOutputToContain('3 guru tidak bisa ditautkan')
            ->expectsOutputToContain('Tidak ada guru yang bisa ditautkan')
            ->assertSuccessful();

        $this->assertNull($tanpaPasangan->refresh()->sianida_user_id);
        $this->assertNull($ganda->refresh()->sianida_user_id);
        $this->assertNull($sudahDipakai->refresh()->sianida_user_id);
    }

    public function test_admin_siswa_dan_guru_nonaktif_tidak_ditautkan(): void
    {
        $admin = $this->userWithRole(Role::Admin, ['email' => 'admin@sekolah.sch.id']);
        $admin->assignRole(Role::Guru->value);
        $siswa = $this->userWithRole(Role::Siswa, ['email' => 'siswa@sekolah.sch.id']);
        $nonaktif = $this->userWithRole(Role::Guru, ['email' => 'off@sekolah.sch.id', 'deactivated_at' => now()]);

        $this->fakeDaftar([
            ['user_id' => 's1', 'username' => 'admin', 'email' => 'admin@sekolah.sch.id'],
            ['user_id' => 's2', 'username' => 'siswa', 'email' => 'siswa@sekolah.sch.id'],
            ['user_id' => 's3', 'username' => 'off', 'email' => 'off@sekolah.sch.id'],
        ]);

        $this->artisan('sso:tautkan-guru', ['--force' => true])->assertSuccessful();

        $this->assertNull($admin->refresh()->sianida_user_id);
        $this->assertNull($siswa->refresh()->sianida_user_id);
        $this->assertNull($nonaktif->refresh()->sianida_user_id);
    }

    public function test_sianida_tidak_tersedia(): void
    {
        Http::fake([self::URL.'/api/lms/guru' => Http::response('oops', 500)]);

        $this->artisan('sso:tautkan-guru')
            ->expectsOutputToContain('Gagal mengambil daftar guru')
            ->assertFailed();
    }
}
