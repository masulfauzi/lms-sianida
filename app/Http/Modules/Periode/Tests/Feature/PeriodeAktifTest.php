<?php

namespace App\Http\Modules\Periode\Tests\Feature;

use App\Enums\Role;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Periode\Services\PeriodeAktif;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * docs/RENCANA-LMS.md "Periode aktif per sesi".
 */
class PeriodeAktifTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    protected TahunAjaran $default;

    protected TahunAjaran $lama;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();
        $this->default = TahunAjaran::factory()->tahun(2026)->default()->create();
        $this->lama = TahunAjaran::factory()->tahun(2025)->create();
    }

    public function test_guests_cannot_switch(): void
    {
        $this->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id])->assertRedirect(route('login'));
        $this->delete(route('periode-aktif.destroy'))->assertRedirect(route('login'));
    }

    public function test_guests_get_no_periode_prop(): void
    {
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('periode', null));
    }

    public function test_guru_and_admin_can_switch_to_any_period_including_past_ones(): void
    {
        foreach ([Role::Guru, Role::Admin] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)
                ->from(route('dashboard'))
                ->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('dashboard'))
                ->assertSessionHas(PeriodeAktif::SESSION_KEY, $this->lama->id);

            $this->actingAs($user)->get(route('dashboard'))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('periode.active', ['id' => $this->lama->id, 'nama' => '2025/2026', 'is_default' => false])
                    ->where('periode.is_default', false)
                    ->where('periode.can_switch', true)
                    ->where('periode.options', [
                        ['id' => $this->default->id, 'nama' => '2026/2027', 'is_default' => true],
                        ['id' => $this->lama->id, 'nama' => '2025/2026', 'is_default' => false],
                    ]));

            $this->actingAs($user)
                ->delete(route('periode-aktif.destroy'))
                ->assertSessionHasNoErrors()
                ->assertSessionMissing(PeriodeAktif::SESSION_KEY);

            $this->actingAs($user)->get(route('dashboard'))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('periode.active.id', $this->default->id)
                    ->where('periode.is_default', true));
        }
    }

    public function test_session_stores_the_choice_under_one_key_only(): void
    {
        $this->actingAs($this->userWithRole(Role::Guru))
            ->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id]);

        $keys = array_filter(
            array_keys(session()->all()),
            fn (string $key) => str_contains(strtolower($key), 'periode') || str_contains($key, 'tahun'),
        );

        $this->assertSame([PeriodeAktif::SESSION_KEY], array_values($keys));
    }

    public function test_siswa_cannot_switch_and_always_uses_default(): void
    {
        $siswa = $this->userWithRole(Role::Siswa);

        $this->actingAs($siswa)
            ->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id])
            ->assertForbidden();
        // 403 juga untuk input tidak valid: otorisasi sebelum validasi.
        $this->actingAs($siswa)->post(route('periode-aktif.update'), ['tahun_ajaran_id' => 'x'])->assertForbidden();
        $this->actingAs($siswa)->delete(route('periode-aktif.destroy'))->assertForbidden();
        $this->assertNull(session(PeriodeAktif::SESSION_KEY));

        // Isi sesi yang "dipaksakan" pun diabaikan.
        $this->actingAs($siswa)
            ->withSession([PeriodeAktif::SESSION_KEY => $this->lama->id])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('periode.active.id', $this->default->id)
                ->where('periode.is_default', true)
                ->where('periode.can_switch', false)
                ->where('periode.can_manage', false)
                ->where('periode.options', []));
    }

    public function test_users_without_role_cannot_switch(): void
    {
        $this->actingAs($this->userWithRole(null))
            ->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id])
            ->assertForbidden();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidIds(): array
    {
        return [
            'kosong' => [''],
            'bukan uuid' => ['2025/2026'],
            'array' => [['x']],
            'uuid tidak dikenal' => ['01890a5d-ac96-774b-bcce-b302099a8057'],
        ];
    }

    #[DataProvider('invalidIds')]
    public function test_switch_validates_the_id(mixed $id): void
    {
        $this->actingAs($this->userWithRole(Role::Guru))
            ->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $id])
            ->assertSessionHasErrors('tahun_ajaran_id')
            ->assertSessionMissing(PeriodeAktif::SESSION_KEY);
    }

    public function test_cannot_switch_to_a_deleted_period(): void
    {
        $this->lama->delete();

        $this->actingAs($this->userWithRole(Role::Admin))
            ->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id])
            ->assertSessionHasErrors('tahun_ajaran_id')
            ->assertSessionMissing(PeriodeAktif::SESSION_KEY);
    }

    public function test_switch_requires_post_and_csrf(): void
    {
        $guru = $this->userWithRole(Role::Guru);

        $this->actingAs($guru)->get('/periode-aktif')->assertMethodNotAllowed();

        // Middleware CSRF aktif (test biasanya melewatinya otomatis; di sini dipaksa jalan).
        $this->app->instance('middleware.disable', false);
        $this->app['env'] = 'local';
        try {
            $this->actingAs($guru)
                ->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id])
                ->assertStatus(419);
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_falls_back_to_default_when_the_chosen_period_is_deleted(): void
    {
        $guru = $this->userWithRole(Role::Guru);
        $this->actingAs($guru)->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id]);

        app(TahunAjaranService::class)->delete($this->lama);

        $this->actingAs($guru)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('periode.active.id', $this->default->id)
                ->where('periode.is_default', true)
                ->where('periode.options', [['id' => $this->default->id, 'nama' => '2026/2027', 'is_default' => true]]))
            ->assertSessionMissing(PeriodeAktif::SESSION_KEY);

        // Dipulihkan kemudian: pilihan lama tidak muncul kembali.
        app(TahunAjaranService::class)->restore($this->lama);
        $this->actingAs($guru)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('periode.active.id', $this->default->id));
    }

    public function test_choice_follows_default_changes_only_when_not_overridden(): void
    {
        $guru = $this->userWithRole(Role::Guru);
        $baru = TahunAjaran::factory()->tahun(2027)->create();

        app(TahunAjaranService::class)->setDefault($baru);

        $this->actingAs($guru)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('periode.active.id', $baru->id));
    }

    public function test_choosing_the_default_explicitly_is_marked_as_default(): void
    {
        $guru = $this->userWithRole(Role::Guru);

        $this->actingAs($guru)->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->default->id]);

        $this->actingAs($guru)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('periode.is_default', true));
    }

    public function test_choice_is_cleared_at_logout(): void
    {
        $guru = $this->userWithRole(Role::Guru, ['password' => 'rahasia-guru-123']);

        // Login sungguhan lewat Fortify agar sesi berjalan seperti di aplikasi.
        $this->post(route('login.store'), ['login' => $guru->email, 'password' => 'rahasia-guru-123'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($guru);

        $this->post(route('periode-aktif.update'), ['tahun_ajaran_id' => $this->lama->id])
            ->assertSessionHas(PeriodeAktif::SESSION_KEY, $this->lama->id);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('periode.active.id', $this->lama->id));

        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->assertNull(session(PeriodeAktif::SESSION_KEY), 'Sesi di-invalidate saat logout.');

        $this->post(route('login.store'), ['login' => $guru->email, 'password' => 'rahasia-guru-123']);
        $this->assertAuthenticatedAs($guru);
        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('periode.active.id', $this->default->id)
                ->where('periode.is_default', true));
    }

    public function test_no_default_is_handled_gracefully(): void
    {
        DB::table('tahun_ajaran')->delete();

        $this->actingAs($this->userWithRole(Role::Admin))->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('periode.active', null)
                ->where('periode.is_default', false)
                ->where('periode.can_manage', true)
                ->where('periode.options', []));

        $this->actingAs($this->userWithRole(Role::Siswa))->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('periode.active', null)
                ->where('periode.can_manage', false));

        $this->assertNull(app(PeriodeAktif::class)->get());
        $this->assertFalse(app(PeriodeAktif::class)->isDefault());
    }

    public function test_active_period_is_resolved_once_per_request(): void
    {
        $guru = $this->userWithRole(Role::Guru);
        $this->actingAs($guru);
        request()->setLaravelSession(app('session.store'));
        session([PeriodeAktif::SESSION_KEY => $this->lama->id]);

        DB::enableQueryLog();
        $service = app(PeriodeAktif::class);
        $first = $service->get();
        $service->get();
        $service->id();
        $service->isDefault();
        $queries = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'tahun_ajaran'))->count();

        $this->assertSame($this->lama->id, $first?->id);
        $this->assertSame(1, $queries);
    }

    public function test_shared_prop_is_cheap(): void
    {
        $guru = $this->userWithRole(Role::Guru);
        TahunAjaran::factory()->count(10)->create();

        DB::enableQueryLog();
        $this->actingAs($guru)->get(route('dashboard'))->assertOk();
        // Hanya query ke tabel tahun_ajaran (bukan query modul lain yang memfilter tahun_ajaran_id).
        $queries = collect(DB::getQueryLog())->filter(fn (array $q) => preg_match('/from ["`]tahun_ajaran["`]/', $q['query']) === 1)->count();

        // Satu untuk default, satu untuk daftar pilihan.
        $this->assertLessThanOrEqual(2, $queries);
    }

    public function test_non_uuid_session_value_falls_back_to_default(): void
    {
        $this->actingAs($this->userWithRole(Role::Admin))
            ->withSession([PeriodeAktif::SESSION_KEY => Str::random(10)])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('periode.active.id', $this->default->id));
    }

    public function test_admin_has_manage_link_flag_and_guru_does_not(): void
    {
        $this->actingAs($this->userWithRole(Role::Admin))->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('periode.can_manage', true));
        $this->actingAs($this->userWithRole(Role::Guru))->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('periode.can_manage', false));
    }

    public function test_user_can_be_passed_explicitly(): void
    {
        /** @var User $guru */
        $guru = $this->userWithRole(Role::Guru);

        $this->assertTrue(app(PeriodeAktif::class)->canSwitch($guru));
        $this->assertFalse(app(PeriodeAktif::class)->canSwitch($this->userWithRole(Role::Siswa)));
        $this->assertFalse(app(PeriodeAktif::class)->canSwitch(null));
    }
}
