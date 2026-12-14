<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\CourseMember;
use App\Models\User;
use App\Services\Sianida\SianidaAccountProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Login guru lewat SSO Sianida (lihat docs/RENCANA-SSO-SIANIDA-GURU.md).
 */
class SianidaSsoGuruLoginTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    private const URL = 'https://sianida.test';

    private const VERIFY = self::URL.'/api/lms/verify';

    private const SID = 'aaaaaaaa-1111-1111-1111-111111111111';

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
     * @param  array<string, mixed>  $overrides
     */
    private function fakeGuru(array $overrides = []): void
    {
        Http::fake([self::VERIFY => Http::response(array_merge([
            'peran' => 'guru',
            'user_id' => self::SID,
            'guru_id' => 'g-1',
            'username' => 'pakbudi',
            'name' => 'Budi Hartono, S.Kom',
            'email' => 'budi.hartono@sekolah.sch.id',
            'nip' => '198001012005011001',
        ], $overrides))]);
    }

    private function loginAs(string $login, string $password = 'rahasia-sianida')
    {
        return $this->post(route('login.store'), ['login' => $login, 'password' => $password]);
    }

    // --- Alur 2: guru belum ada ---

    public function test_guru_baru_dibuat_dengan_role_guru(): void
    {
        $this->fakeGuru();

        $this->loginAs('pakbudi')->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('sianida_user_id', self::SID)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasRole(Role::Guru->value));
        $this->assertFalse($user->hasRole(Role::Siswa->value));
        $this->assertSame('pakbudi', $user->username);
        $this->assertSame('Budi Hartono, S.Kom', $user->name);
        $this->assertSame('budi.hartono@sekolah.sch.id', $user->email);
        $this->assertSame('198001012005011001', $user->nip);
        $this->assertNull($user->nis);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_guru_baru_tanpa_email_memakai_email_pengganti_guru(): void
    {
        $this->fakeGuru(['email' => null]);

        $this->loginAs('pakbudi');

        $this->assertSame(
            'pakbudi@'.SianidaAccountProvisioner::GURU_PLACEHOLDER_DOMAIN,
            User::where('sianida_user_id', self::SID)->value('email'),
        );
    }

    // --- Alur 1: guru sudah tertaut ---

    public function test_guru_tertaut_login_dan_data_diperbarui(): void
    {
        $guru = $this->userWithRole(Role::Guru, [
            'name' => 'Nama Lama',
            'username' => 'pakbudi',
            'sianida_user_id' => self::SID,
        ]);
        $this->fakeGuru(['nip' => '199']);

        $this->loginAs('pakbudi');

        $this->assertAuthenticatedAs($guru);
        $guru->refresh();
        $this->assertSame('Budi Hartono, S.Kom', $guru->name);
        $this->assertSame('199', $guru->nip);
        $this->assertSame(1, User::count());
    }

    public function test_guru_tertaut_ditolak_bila_password_sianida_salah(): void
    {
        $this->userWithRole(Role::Guru, ['username' => 'pakbudi', 'sianida_user_id' => self::SID]);
        Http::fake([self::VERIFY => Http::response(['message' => 'Kredensial tidak valid'], 401)]);

        $this->loginAs('pakbudi', 'salah')->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_guru_tertaut_tidak_bisa_login_dengan_email_lokal(): void
    {
        Http::fake();
        $guru = $this->userWithRole(Role::Guru, [
            'password' => 'password-lama',
            'username' => 'pakbudi',
            'sianida_user_id' => self::SID,
        ]);

        $this->loginAs($guru->email, 'password-lama')->assertSessionHasErrors('login');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    // --- Penautan otomatis guru LMS lama ---

    public function test_guru_lama_ditautkan_berdasarkan_email_dan_course_tetap_miliknya(): void
    {
        $lama = $this->userWithRole(Role::Guru, ['email' => 'Budi.Hartono@Sekolah.sch.id', 'password' => 'password-lama']);
        $member = CourseMember::factory()->create(['user_id' => $lama->id, 'peran' => MemberRole::Guru]);
        $this->fakeGuru();

        $this->loginAs('pakbudi');

        $this->assertAuthenticatedAs($lama);
        // Factory course ikut membuat pemilik; yang penting tidak ada akun guru baru.
        $this->assertSame(1, User::where('sianida_user_id', self::SID)->count());
        $this->assertSame(0, User::where('email', 'like', '%@'.SianidaAccountProvisioner::GURU_PLACEHOLDER_DOMAIN)->count());
        $lama->refresh();
        $this->assertSame(self::SID, $lama->sianida_user_id);
        $this->assertSame('pakbudi', $lama->username);
        $this->assertSame($lama->id, $member->refresh()->user_id);

        // Setelah tertaut, password lokal lama tidak berlaku lagi.
        $this->post(route('logout'));
        Http::fake();
        $this->loginAs('budi.hartono@sekolah.sch.id', 'password-lama')->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_guru_lama_belum_tertaut_tetap_bisa_login_dengan_email(): void
    {
        Http::fake();
        $lama = $this->userWithRole(Role::Guru, ['password' => 'password-lama']);

        $this->loginAs($lama->email, 'password-lama');

        $this->assertAuthenticatedAs($lama);
        Http::assertNothingSent();
    }

    public function test_tidak_menautkan_ke_akun_siswa_dengan_email_sama(): void
    {
        $siswa = $this->userWithRole(Role::Siswa, ['email' => 'budi.hartono@sekolah.sch.id']);
        $this->fakeGuru();

        $this->loginAs('pakbudi');

        $guru = User::where('sianida_user_id', self::SID)->firstOrFail();
        $this->assertNotSame($siswa->id, $guru->id);
        $this->assertNull($siswa->refresh()->sianida_user_id);
        $this->assertStringEndsWith('@'.SianidaAccountProvisioner::GURU_PLACEHOLDER_DOMAIN, $guru->email);
    }

    public function test_tidak_menautkan_ke_guru_yang_sudah_tertaut_akun_lain(): void
    {
        $lain = $this->userWithRole(Role::Guru, [
            'email' => 'budi.hartono@sekolah.sch.id',
            'username' => 'guru_lain',
            'sianida_user_id' => 'bbbbbbbb-0000-0000-0000-000000000000',
        ]);
        $this->fakeGuru();

        $this->loginAs('pakbudi');

        $this->assertSame('bbbbbbbb-0000-0000-0000-000000000000', $lain->refresh()->sianida_user_id);
        $this->assertSame(2, User::count());
    }

    public function test_tidak_menautkan_ke_guru_nonaktif_di_lms(): void
    {
        $lama = $this->userWithRole(Role::Guru, ['email' => 'budi.hartono@sekolah.sch.id', 'deactivated_at' => now()]);
        $this->fakeGuru();

        $this->loginAs('pakbudi');

        $this->assertNull($lama->refresh()->sianida_user_id);
    }

    // --- Admin ---

    public function test_admin_tidak_bisa_masuk_lewat_username_sianida(): void
    {
        $this->userWithRole(Role::Admin, ['email' => 'budi.hartono@sekolah.sch.id']);
        $this->fakeGuru();

        $this->loginAs('pakbudi')->assertSessionHasErrors(['login' => SianidaAccountProvisioner::MSG_ADMIN]);

        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_guru_sekaligus_admin_tetap_login_dengan_email(): void
    {
        Http::fake();
        $admin = $this->userWithRole(Role::Admin, ['password' => 'rahasia-admin']);
        $admin->assignRole(Role::Guru->value);

        $this->loginAs($admin->email, 'rahasia-admin');

        $this->assertAuthenticatedAs($admin);
        Http::assertNothingSent();
    }

    public function test_akun_tertaut_yang_kemudian_dijadikan_admin_ditolak_lewat_sso(): void
    {
        $user = $this->userWithRole(Role::Guru, ['username' => 'pakbudi', 'sianida_user_id' => self::SID]);
        $user->assignRole(Role::Admin->value);
        $this->fakeGuru();

        $this->loginAs('pakbudi')->assertSessionHasErrors(['login' => SianidaAccountProvisioner::MSG_ADMIN]);
        $this->assertGuest();
    }

    // --- Penolakan ---

    public function test_guru_nonaktif_di_sianida_ditolak_dan_akun_lms_tidak_berubah(): void
    {
        $guru = $this->userWithRole(Role::Guru, ['name' => 'Tetap', 'username' => 'pakbudi', 'sianida_user_id' => self::SID]);
        Http::fake([self::VERIFY => Http::response(['message' => 'Guru tidak aktif', 'reason' => 'guru_nonaktif'], 403)]);

        $this->loginAs('pakbudi')->assertSessionHasErrors([
            'login' => 'Akun guru Anda tidak aktif di Sianida. Hubungi admin sekolah.',
        ]);

        $this->assertGuest();
        $this->assertSame('Tetap', $guru->refresh()->name);
        $this->assertTrue($guru->isActive());
    }

    public function test_peran_tidak_cocok_ditolak(): void
    {
        // Akun tertaut sebagai siswa, tetapi Sianida kini menyatakan guru.
        $this->userWithRole(Role::Siswa, ['username' => 'pakbudi', 'sianida_user_id' => self::SID]);
        $this->fakeGuru();

        $this->loginAs('pakbudi')->assertSessionHasErrors(['login' => SianidaAccountProvisioner::MSG_PERAN]);

        $this->assertGuest();
    }

    public function test_peran_tidak_dikenal_dianggap_sianida_bermasalah(): void
    {
        $this->fakeGuru(['peran' => 'kepala_sekolah']);

        $this->loginAs('pakbudi')->assertSessionHasErrors([
            'login' => 'Layanan Sianida sedang tidak dapat dihubungi. Coba lagi beberapa saat.',
        ]);
        $this->assertSame(0, User::count());
    }

    public function test_guru_sso_tidak_bisa_membuka_halaman_keamanan(): void
    {
        $guru = $this->userWithRole(Role::Guru, ['username' => 'pakbudi', 'sianida_user_id' => self::SID]);

        $this->actingAs($guru)
            ->get(route('security.edit'))
            ->assertRedirect(route('profile.edit'));
    }
}
