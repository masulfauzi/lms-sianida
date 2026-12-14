<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use App\Services\Sianida\SianidaAccountProvisioner;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Login siswa lewat SSO Sianida (lihat docs/RENCANA-SSO-SIANIDA.md).
 */
class SianidaSsoLoginTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    private const URL = 'https://sianida.test';

    private const SECRET = 'lms-secret-test';

    private const VERIFY = self::URL.'/api/lms/verify';

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();

        config([
            'services.sianida.url' => self::URL,
            'services.sianida.secret' => self::SECRET,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function siswaPayload(array $overrides = []): array
    {
        return array_merge([
            'peran' => 'siswa',
            'user_id' => '11111111-1111-1111-1111-111111111111',
            'siswa_id' => '22222222-2222-2222-2222-222222222222',
            'username' => 'budi',
            'name' => 'Budi Santoso',
            'email' => 'budi@sekolah.sch.id',
            'nis' => '12345',
            'nisn' => '0012345678',
            'kelas' => ['id' => 'k1', 'nama' => 'XI RPL 1', 'tingkat' => 'XI'],
        ], $overrides);
    }

    private function fakeSianidaOk(array $overrides = []): void
    {
        Http::fake([self::VERIFY => Http::response($this->siswaPayload($overrides))]);
    }

    private function loginAs(string $login, string $password = 'rahasia-sianida')
    {
        return $this->post(route('login.store'), ['login' => $login, 'password' => $password]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ssoUser(array $attributes = []): User
    {
        return $this->userWithRole(Role::Siswa, array_merge([
            'name' => 'Nama Lama',
            'email' => 'budi@sekolah.sch.id',
            'username' => 'budi',
            'sianida_user_id' => '11111111-1111-1111-1111-111111111111',
        ], $attributes));
    }

    // --- Alur 2: username belum ada di LMS ---

    public function test_siswa_baru_dibuat_dan_login_bila_sianida_cocok(): void
    {
        $this->fakeSianidaOk();

        $this->loginAs('budi')->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('username', 'budi')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Budi Santoso', $user->name);
        $this->assertSame('budi@sekolah.sch.id', $user->email);
        $this->assertSame('11111111-1111-1111-1111-111111111111', $user->sianida_user_id);
        $this->assertSame('12345', $user->nis);
        $this->assertSame('0012345678', $user->nisn);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->sianida_synced_at);
        $this->assertTrue($user->hasRole(Role::Siswa->value));
        $this->assertFalse($user->hasRole(Role::Guru->value));

        Http::assertSent(fn (Request $r) => $r->url() === self::VERIFY
            && $r->method() === 'POST'
            && $r->hasHeader('X-LMS-Secret', self::SECRET)
            && $r['username'] === 'budi'
            && $r['password'] === 'rahasia-sianida');
    }

    public function test_sianida_hanya_dihubungi_sekali_per_login(): void
    {
        $this->fakeSianidaOk();

        $this->loginAs('budi');

        Http::assertSentCount(1);
    }

    public function test_siswa_baru_tidak_dibuat_bila_sianida_menolak(): void
    {
        Http::fake([self::VERIFY => Http::response(['message' => 'Kredensial tidak valid'], 401)]);

        $this->loginAs('budi', 'salah')->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['username' => 'budi']);
    }

    public function test_email_bentrok_memakai_email_pengganti(): void
    {
        User::factory()->create(['email' => 'budi@sekolah.sch.id']);
        $this->fakeSianidaOk();

        $this->loginAs('budi');

        $user = User::where('username', 'budi')->firstOrFail();
        $this->assertSame('budi@'.SianidaAccountProvisioner::PLACEHOLDER_DOMAIN, $user->email);
        $this->assertAuthenticatedAs($user);
    }

    public function test_tanpa_email_sianida_memakai_email_pengganti(): void
    {
        $this->fakeSianidaOk(['email' => null, 'username' => 'Siti_Aminah']);

        $this->loginAs('Siti_Aminah');

        $this->assertSame(
            'siti.aminah@'.SianidaAccountProvisioner::PLACEHOLDER_DOMAIN,
            User::where('sianida_user_id', '11111111-1111-1111-1111-111111111111')->value('email'),
        );
    }

    // --- Alur 1: username sudah ada di LMS ---

    public function test_siswa_yang_ada_login_dan_datanya_diperbarui(): void
    {
        $user = $this->ssoUser();
        $this->fakeSianidaOk();

        $this->loginAs('budi')->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Budi Santoso', $user->refresh()->name);
        $this->assertSame(1, User::count());
    }

    public function test_siswa_yang_ada_ditolak_bila_password_sianida_salah(): void
    {
        $user = $this->ssoUser();
        Http::fake([self::VERIFY => Http::response(['message' => 'Kredensial tidak valid'], 401)]);

        $this->loginAs('budi', 'salah')->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertSame('Nama Lama', $user->refresh()->name);
    }

    public function test_username_diganti_di_sianida_tetap_akun_yang_sama(): void
    {
        $user = $this->ssoUser(['username' => 'budi_lama']);
        $this->fakeSianidaOk(['username' => 'budi']);

        $this->loginAs('budi');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('budi', $user->refresh()->username);
        $this->assertSame(1, User::count());
    }

    public function test_username_bekas_akun_lain_tidak_masuk_ke_akun_lama(): void
    {
        // Akun LMS lama (Sianida X) masih tercatat ber-username "budi", padahal di
        // Sianida "budi" kini milik akun Y.
        $lama = $this->ssoUser(['sianida_user_id' => 'xxxxxxxx-0000-0000-0000-000000000000', 'email' => 'lama@sekolah.sch.id']);
        $this->fakeSianidaOk(['user_id' => 'yyyyyyyy-0000-0000-0000-000000000000', 'email' => 'baru@sekolah.sch.id']);

        $this->loginAs('budi');

        $baru = User::where('sianida_user_id', 'yyyyyyyy-0000-0000-0000-000000000000')->firstOrFail();
        $this->assertAuthenticatedAs($baru);
        $this->assertSame('budi', $baru->username);
        $this->assertNull($lama->refresh()->username);
    }

    public function test_akun_siswa_yang_dihapus_admin_tidak_dibuat_ulang(): void
    {
        $user = $this->ssoUser();
        $user->delete();
        $this->fakeSianidaOk();

        $this->loginAs('budi')->assertSessionHasErrors(['login' => 'Akun LMS Anda telah dihapus. Hubungi admin sekolah.']);

        $this->assertGuest();
        $this->assertSame(0, User::count());
        $this->assertSame(1, User::withTrashed()->count());
    }

    public function test_akun_siswa_nonaktif_ditolak(): void
    {
        $this->ssoUser(['deactivated_at' => now()]);
        $this->fakeSianidaOk();

        $this->loginAs('budi')->assertSessionHasErrors(['login' => 'Akun Anda dinonaktifkan. Hubungi admin sekolah.']);

        $this->assertGuest();
    }

    // --- Penolakan dari Sianida ---

    public function test_siswa_lulus_ditolak(): void
    {
        Http::fake([self::VERIFY => Http::response(['message' => 'Siswa sudah lulus', 'reason' => 'lulus'], 403)]);

        $this->loginAs('alumni')->assertSessionHasErrors(['login' => 'Akun siswa yang sudah lulus tidak dapat masuk LMS.']);

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_akun_sianida_bukan_siswa_ditolak(): void
    {
        Http::fake([self::VERIFY => Http::response(['message' => 'Akun bukan siswa atau guru', 'reason' => 'bukan_siswa_atau_guru'], 403)]);

        $this->loginAs('guru1')->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_sianida_tidak_dapat_dihubungi(): void
    {
        Http::fake([self::VERIFY => Http::failedConnection()]);

        $this->loginAs('budi')->assertSessionHasErrors([
            'login' => 'Layanan Sianida sedang tidak dapat dihubungi. Coba lagi beberapa saat.',
        ]);

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_sianida_error_500_dianggap_tidak_tersedia(): void
    {
        Http::fake([self::VERIFY => Http::response('oops', 500)]);

        $this->loginAs('budi')->assertSessionHasErrors([
            'login' => 'Layanan Sianida sedang tidak dapat dihubungi. Coba lagi beberapa saat.',
        ]);
        $this->assertGuest();
    }

    public function test_secret_lms_salah_dianggap_tidak_tersedia_bukan_password_salah(): void
    {
        Http::fake([self::VERIFY => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->loginAs('budi')->assertSessionHasErrors([
            'login' => 'Layanan Sianida sedang tidak dapat dihubungi. Coba lagi beberapa saat.',
        ]);
    }

    public function test_sso_belum_dikonfigurasi(): void
    {
        config(['services.sianida.url' => null]);
        Http::fake();

        $this->loginAs('budi')->assertSessionHasErrors('login');

        Http::assertNothingSent();
        $this->assertGuest();
    }

    // --- Login lokal (admin/guru) tetap jalan ---

    public function test_guru_login_dengan_email_tanpa_memanggil_sianida(): void
    {
        Http::fake();
        $guru = $this->userWithRole(Role::Guru, ['password' => 'rahasia-guru']);

        $this->loginAs($guru->email, 'rahasia-guru')->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($guru);
        Http::assertNothingSent();
    }

    public function test_siswa_sso_tidak_bisa_login_dengan_email_dan_password_lokal(): void
    {
        Http::fake();
        $user = $this->ssoUser(['password' => 'password-lokal']);

        $this->loginAs($user->email, 'password-lokal')->assertSessionHasErrors('login');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    // --- Pembatasan & keamanan ---

    public function test_login_dibatasi_per_akun_sebelum_memanggil_sianida(): void
    {
        Http::fake([self::VERIFY => Http::response(['message' => 'Kredensial tidak valid'], 401)]);

        // 10 percobaan untuk satu akun dari IP berbeda, lalu diblokir.
        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->loginAs('budi', 'salah');
        }
        Http::assertSentCount(10);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->loginAs('budi', 'salah')->assertTooManyRequests();
        Http::assertSentCount(10);
    }

    public function test_password_tidak_masuk_log(): void
    {
        $logs = [];
        Log::listen(function ($event) use (&$logs) {
            $logs[] = $event->message.json_encode($event->context);
        });
        Http::fake([self::VERIFY => Http::response('oops', 500)]);

        $this->loginAs('budi', 'rahasia-sianida-xyz');

        $this->assertNotEmpty($logs);
        foreach ($logs as $line) {
            $this->assertStringNotContainsString('rahasia-sianida-xyz', $line);
            $this->assertStringNotContainsString(self::SECRET, $line);
        }
    }

    public function test_tautan_reset_password_tidak_dikirim_ke_siswa_sso(): void
    {
        Notification::fake();
        $user = $this->ssoUser();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertNotSentTo($user, ResetPassword::class);
    }
}
