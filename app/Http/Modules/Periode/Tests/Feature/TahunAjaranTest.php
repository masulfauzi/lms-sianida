<?php

namespace App\Http\Modules\Periode\Tests\Feature;

use App\Enums\Role;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * docs/RENCANA-LMS.md "Periode (tahun ajaran)": pengelolaan tahun ajaran oleh admin.
 */
class TahunAjaranTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();
        $this->admin = $this->userWithRole(Role::Admin);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return [
            'nama' => '2026/2027',
            'mulai' => '2026-07-01',
            'selesai' => '2027-06-30',
            ...$overrides,
        ];
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('periode.index'))->assertRedirect(route('login'));
        $this->post(route('periode.store'), $this->payload())->assertRedirect(route('login'));
    }

    public function test_guru_siswa_and_users_without_role_are_forbidden_from_every_admin_action(): void
    {
        $tahunAjaran = TahunAjaran::factory()->tahun(2025)->create();
        $deleted = TahunAjaran::factory()->tahun(2024)->create();
        $deleted->delete();

        foreach ([Role::Guru, Role::Siswa, null] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('periode.index'))->assertForbidden();
            $this->actingAs($user)->get(route('periode.create'))->assertForbidden();
            $this->actingAs($user)->post(route('periode.store'), $this->payload())->assertForbidden();
            $this->actingAs($user)->get(route('periode.edit', $tahunAjaran))->assertForbidden();
            $this->actingAs($user)->put(route('periode.update', $tahunAjaran), $this->payload())->assertForbidden();
            $this->actingAs($user)->patch(route('periode.default', $tahunAjaran))->assertForbidden();
            $this->actingAs($user)->delete(route('periode.destroy', $tahunAjaran))->assertForbidden();
            $this->actingAs($user)->patch(route('periode.restore', $deleted))->assertForbidden();
        }

        $this->assertSame(0, TahunAjaran::query()->where('nama', '2026/2027')->count());
        $this->assertFalse($tahunAjaran->refresh()->is_default);
        $this->assertNotSoftDeleted($tahunAjaran);
        $this->assertSoftDeleted($deleted);
    }

    public function test_menu_is_shown_to_admin_only(): void
    {
        $this->assertContains('periode.index', $this->menuRoutes($this->admin));
        $this->assertNotContains('periode.index', $this->menuRoutes($this->userWithRole(Role::Guru)));
        $this->assertNotContains('periode.index', $this->menuRoutes($this->userWithRole(Role::Siswa)));
    }

    /**
     * Route menu sidebar yang dibagikan ke halaman untuk pengguna ini.
     *
     * @return list<string>
     */
    protected function menuRoutes(User $user): array
    {
        $routes = [];

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(function (Assert $page) use (&$routes) {
                /** @var list<array{items: list<array{route: string}>}> $menu */
                $menu = $page->toArray()['props']['menu'];

                foreach ($menu as $group) {
                    foreach ($group['items'] as $item) {
                        $routes[] = $item['route'];
                    }
                }
            });

        return $routes;
    }

    public function test_admin_can_list_without_n_plus_one(): void
    {
        TahunAjaran::factory()->count(5)->create();
        // Pemanasan: cache permission dll. tidak ikut dihitung.
        $this->actingAs($this->admin)->get(route('periode.index'))->assertOk();

        DB::enableQueryLog();
        $this->actingAs($this->admin)
            ->get(route('periode.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Periode::Index')
                ->has('items.data', 5)
                ->where('can.create', true));
        $queries = count(DB::getQueryLog());

        TahunAjaran::factory()->count(10)->create();
        DB::flushQueryLog();
        $this->actingAs($this->admin)->get(route('periode.index'))->assertOk();

        $this->assertSame($queries, count(DB::getQueryLog()), 'Jumlah query tidak boleh bertambah seiring jumlah baris.');
    }

    public function test_admin_can_create_edit_and_view_forms(): void
    {
        $this->actingAs($this->admin)->get(route('periode.create'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Periode::Create')->where('hasDefault', false));

        $this->actingAs($this->admin)
            ->post(route('periode.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('periode.index'));

        $tahunAjaran = TahunAjaran::query()->sole();
        $this->assertTrue(Str::isUuid($tahunAjaran->id, 7));
        $this->assertSame('2026-07-01', $tahunAjaran->mulai->toDateString());
        $this->assertTrue($tahunAjaran->is_default, 'Tahun ajaran pertama otomatis menjadi default.');

        $this->actingAs($this->admin)->get(route('periode.edit', $tahunAjaran))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Periode::Edit')->where('tahunAjaran.nama', '2026/2027'));

        $this->actingAs($this->admin)
            ->put(route('periode.update', $tahunAjaran), $this->payload(['nama' => '2027/2028', 'mulai' => '2027-07-15', 'selesai' => '2028-06-15']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('periode.index'));

        $tahunAjaran->refresh();
        $this->assertSame('2027/2028', $tahunAjaran->nama);
        $this->assertSame('2028-06-15', $tahunAjaran->selesai->toDateString());
        $this->assertTrue($tahunAjaran->is_default, 'Mengubah data tidak melepas default.');
    }

    public function test_second_period_is_not_default_unless_requested(): void
    {
        $this->actingAs($this->admin)->post(route('periode.store'), $this->payload());
        $this->actingAs($this->admin)->post(route('periode.store'), $this->payload(['nama' => '2025/2026', 'mulai' => '2025-07-01', 'selesai' => '2026-06-30']));

        $this->assertFalse(TahunAjaran::query()->where('nama', '2025/2026')->sole()->is_default);

        $this->actingAs($this->admin)->post(route('periode.store'), $this->payload(['nama' => '2027/2028', 'mulai' => '2027-07-01', 'selesai' => '2028-06-30', 'is_default' => true]));

        $this->assertSame('2027/2028', TahunAjaran::query()->default()->sole()->nama);
    }

    public function test_update_ignores_is_default(): void
    {
        $default = TahunAjaran::factory()->tahun(2026)->default()->create();
        $other = TahunAjaran::factory()->tahun(2025)->create();

        $this->actingAs($this->admin)
            ->put(route('periode.update', $other), ['nama' => '2025/2026', 'mulai' => '2025-07-01', 'selesai' => '2026-06-30', 'is_default' => true])
            ->assertSessionHasNoErrors();

        $this->assertFalse($other->refresh()->is_default);
        $this->assertTrue($default->refresh()->is_default);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'nama kosong' => [['nama' => ''], 'nama'],
            'format salah' => [['nama' => '2026-2027'], 'nama'],
            'tahun dua digit' => [['nama' => '26/27'], 'nama'],
            'tahun kedua bukan +1' => [['nama' => '2026/2028'], 'nama'],
            'tahun kedua sama' => [['nama' => '2026/2026'], 'nama'],
            'tahun kedua mundur' => [['nama' => '2026/2025'], 'nama'],
            'mulai kosong' => [['mulai' => ''], 'mulai'],
            'mulai bukan tanggal' => [['mulai' => 'besok'], 'mulai'],
            'selesai sama dengan mulai' => [['selesai' => '2026-07-01'], 'selesai'],
            'selesai sebelum mulai' => [['selesai' => '2026-06-30'], 'selesai'],
            'is_default bukan boolean' => [['is_default' => 'ya'], 'is_default'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_validation(array $overrides, string $field): void
    {
        $this->actingAs($this->admin)
            ->post(route('periode.store'), $this->payload($overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, TahunAjaran::withTrashed()->count());
    }

    public function test_validation_on_update(): void
    {
        $tahunAjaran = TahunAjaran::factory()->tahun(2026)->create();

        $this->actingAs($this->admin)
            ->put(route('periode.update', $tahunAjaran), $this->payload(['nama' => '2026/2028']))
            ->assertSessionHasErrors('nama');
        $this->actingAs($this->admin)
            ->put(route('periode.update', $tahunAjaran), $this->payload(['selesai' => '2026-01-01']))
            ->assertSessionHasErrors('selesai');

        // Menyimpan nama yang sama untuk dirinya sendiri boleh.
        $this->actingAs($this->admin)
            ->put(route('periode.update', $tahunAjaran), $this->payload())
            ->assertSessionHasNoErrors();
    }

    public function test_nama_is_unique_among_active_rows_only(): void
    {
        $lama = TahunAjaran::factory()->tahun(2026)->default()->create();
        $other = TahunAjaran::factory()->tahun(2025)->create();

        $this->actingAs($this->admin)->post(route('periode.store'), $this->payload())->assertSessionHasErrors('nama');
        $this->actingAs($this->admin)->put(route('periode.update', $other), $this->payload())->assertSessionHasErrors('nama');

        // Database juga menolak duplikat aktif.
        try {
            TahunAjaran::factory()->tahun(2026)->create();
            $this->fail('Index unik-aktif seharusnya menolak nama ganda.');
        } catch (QueryException) {
            // diharapkan
        }

        $this->actingAs($this->admin)->patch(route('periode.default', $other))->assertSessionHasNoErrors();
        $lama->refresh()->delete();

        $this->actingAs($this->admin)->post(route('periode.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, TahunAjaran::query()->where('nama', '2026/2027')->count());
        $this->assertSame(2, TahunAjaran::withTrashed()->where('nama', '2026/2027')->count());
    }

    public function test_set_default_moves_the_flag_and_keeps_exactly_one(): void
    {
        $a = TahunAjaran::factory()->tahun(2026)->default()->create();
        $b = TahunAjaran::factory()->tahun(2025)->create();

        $this->actingAs($this->admin)
            ->patch(route('periode.default', $b))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertFalse($a->refresh()->is_default);
        $this->assertTrue($b->refresh()->is_default);
        $this->assertSame(1, TahunAjaran::query()->default()->count());

        // Idempoten.
        $this->actingAs($this->admin)->patch(route('periode.default', $b))->assertSessionHasNoErrors();
        $this->assertSame(1, TahunAjaran::query()->default()->count());
    }

    public function test_database_refuses_a_second_active_default(): void
    {
        TahunAjaran::factory()->tahun(2026)->default()->create();

        $this->expectException(QueryException::class);
        TahunAjaran::factory()->tahun(2025)->default()->create();
    }

    public function test_soft_deleted_rows_do_not_count_for_the_default_index(): void
    {
        $old = TahunAjaran::factory()->tahun(2020)->default()->create();
        // Simulasikan baris terhapus yang masih bertanda default (mis. data lama): tidak memblokir.
        DB::table('tahun_ajaran')->where('id', $old->id)->update(['deleted_at' => now()]);

        $new = TahunAjaran::factory()->tahun(2026)->default()->create();

        $this->assertTrue($new->refresh()->is_default);
    }

    public function test_service_rejects_setting_a_deleted_period_as_default(): void
    {
        TahunAjaran::factory()->tahun(2026)->default()->create();
        $deleted = TahunAjaran::factory()->tahun(2025)->create();
        $deleted->delete();

        $this->expectException(ValidationException::class);
        app(TahunAjaranService::class)->setDefault($deleted);
    }

    public function test_set_default_on_deleted_period_returns_404(): void
    {
        TahunAjaran::factory()->tahun(2026)->default()->create();
        $deleted = TahunAjaran::factory()->tahun(2025)->create();
        $deleted->delete();

        $this->actingAs($this->admin)->patch(route('periode.default', $deleted))->assertNotFound();
        $this->assertFalse($deleted->refresh()->is_default);
    }

    public function test_default_cannot_be_deleted_until_another_is_default(): void
    {
        $default = TahunAjaran::factory()->tahun(2026)->default()->create();
        $other = TahunAjaran::factory()->tahun(2025)->create();

        $this->actingAs($this->admin)
            ->from(route('periode.index'))
            ->delete(route('periode.destroy', $default))
            ->assertSessionHasErrors('tahun_ajaran');
        $this->assertNotSoftDeleted($default);

        $this->actingAs($this->admin)->get(route('periode.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.data.0.id', $default->id)
                ->where('items.data.0.can.delete', false)
                ->where('items.data.0.can.setDefault', false)
                ->where('items.data.1.can.delete', true)
                ->where('items.data.1.can.setDefault', true));

        $this->actingAs($this->admin)->patch(route('periode.default', $other));
        $this->actingAs($this->admin)
            ->delete(route('periode.destroy', $default))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('periode.index'));

        $this->assertSoftDeleted($default);
        $this->assertTrue($other->refresh()->is_default);
    }

    public function test_admin_can_list_and_restore_deleted_periods(): void
    {
        TahunAjaran::factory()->tahun(2026)->default()->create();
        $deleted = TahunAjaran::factory()->tahun(2025)->create();
        $this->actingAs($this->admin)->delete(route('periode.destroy', $deleted))->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('periode.index'))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1));

        $this->actingAs($this->admin)->get(route('periode.index', ['status' => 'deleted']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'deleted')
                ->has('items.data', 1)
                ->where('items.data.0.id', $deleted->id)
                ->where('items.data.0.can.restore', true)
                ->where('items.data.0.can.update', false));

        $this->actingAs($this->admin)->patch(route('periode.restore', $deleted))->assertSessionHasNoErrors();

        $this->assertNotSoftDeleted($deleted);
        $this->assertFalse($deleted->refresh()->is_default, 'Dipulihkan bukan sebagai default.');
        $this->assertSame(1, TahunAjaran::query()->default()->count());
    }

    public function test_restore_is_refused_when_nama_is_taken_by_an_active_period(): void
    {
        TahunAjaran::factory()->tahun(2026)->default()->create();
        $old = TahunAjaran::factory()->tahun(2025)->create();
        $old->delete();
        TahunAjaran::factory()->tahun(2025)->create();

        $this->actingAs($this->admin)
            ->patch(route('periode.restore', $old))
            ->assertSessionHasErrors('tahun_ajaran');

        $this->assertSoftDeleted($old);
    }

    public function test_restore_of_active_period_and_edit_of_deleted_period_are_not_allowed(): void
    {
        $active = TahunAjaran::factory()->tahun(2026)->default()->create();
        $deleted = TahunAjaran::factory()->tahun(2025)->create();
        $deleted->delete();

        $this->actingAs($this->admin)->patch(route('periode.restore', $active))->assertForbidden();
        $this->actingAs($this->admin)->get(route('periode.edit', $deleted))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('periode.destroy', $deleted))->assertNotFound();
    }

    public function test_invalid_ids_return_404(): void
    {
        $this->actingAs($this->admin)->get(route('periode.edit', 'bukan-uuid'))->assertNotFound();
        $this->actingAs($this->admin)->patch(route('periode.default', (string) Str::uuid7()))->assertNotFound();
    }

    public function test_cascade_hook_is_ready_and_delete_is_soft(): void
    {
        $tahunAjaran = TahunAjaran::factory()->tahun(2025)->create();

        $this->assertSame([], $tahunAjaran->cascadeSoftDeletes());

        app(TahunAjaranService::class)->delete($tahunAjaran);

        $this->assertSoftDeleted($tahunAjaran);
        $this->assertNotNull(TahunAjaran::withTrashed()->find($tahunAjaran->id));
    }
}
