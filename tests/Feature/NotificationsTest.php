<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\Channels\DigestDatabaseChannel;
use App\Notifications\Contracts\DigestNotification;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Infrastruktur notifikasi core: lonceng (prop bersama), daftar, tandai dibaca, buka, kepemilikan,
 * pengaturan per jenis, dan saluran ringkasan.
 */
class NotificationsTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();
        NotificationService::registerType('uji.contoh', 'Contoh uji', 'Hanya untuk test.', ['siswa']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function notifyRow(User $user, array $data = [], ?string $readAt = null, string $type = 'uji.contoh'): DatabaseNotification
    {
        /** @var DatabaseNotification */
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => $type,
            'data' => ['judul' => 'Judul', 'pesan' => 'Pesan', 'url' => '/dashboard', ...$data],
            'read_at' => $readAt,
        ]);
    }

    public function test_guest_is_redirected(): void
    {
        $this->get(route('notifikasi.index'))->assertRedirect(route('login'));
        $this->get(route('notifikasi.terbaru'))->assertRedirect(route('login'));
        $this->get(route('notifikasi-pengaturan.edit'))->assertRedirect(route('login'));
    }

    public function test_bell_count_is_shared_and_only_counts_own_unread(): void
    {
        $user = $this->userWithRole(Role::Siswa);
        $other = $this->userWithRole(Role::Siswa);
        $this->notifyRow($user);
        $this->notifyRow($user);
        $this->notifyRow($user, readAt: now()->toDateTimeString());
        $this->notifyRow($other);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('notifikasi.belum_dibaca', 2));
    }

    public function test_latest_returns_ten_newest_own_items(): void
    {
        $user = $this->userWithRole(Role::Siswa);
        $other = $this->userWithRole(Role::Siswa);
        foreach (range(1, 12) as $i) {
            $this->travel(1)->minutes();
            $this->notifyRow($user, ['judul' => "N{$i}"]);
        }
        $this->notifyRow($other, ['judul' => 'Rahasia']);

        $response = $this->actingAs($user)->getJson(route('notifikasi.terbaru'))->assertOk();

        $response->assertJsonCount(10, 'items')
            ->assertJsonPath('items.0.judul', 'N12')
            ->assertJsonPath('items.0.label', 'Contoh uji')
            ->assertJsonPath('belum_dibaca', 12)
            ->assertJsonMissing(['judul' => 'Rahasia'])
            ->assertJsonMissingPath('items.0.url');
    }

    public function test_index_paginates_own_notifications(): void
    {
        $user = $this->userWithRole(Role::Siswa);
        $other = $this->userWithRole(Role::Siswa);
        foreach (range(1, 25) as $i) {
            $this->notifyRow($user);
        }
        $this->notifyRow($other, ['judul' => 'Rahasia']);

        $this->actingAs($user)->get(route('notifikasi.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('notifikasi/Index')
                ->has('notifikasi.data', 20)
                ->where('notifikasi.total', 25));

        $this->actingAs($user)->get(route('notifikasi.index', ['page' => 2]))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('notifikasi.data', 5));
    }

    public function test_open_marks_read_and_redirects_to_safe_target_only(): void
    {
        $user = $this->userWithRole(Role::Siswa);
        $ok = $this->notifyRow($user, ['url' => '/tugas/abc']);
        $evil = $this->notifyRow($user, ['url' => '//evil.example/x']);
        $absolute = $this->notifyRow($user, ['url' => 'https://evil.example']);

        $this->actingAs($user)->get(route('notifikasi.buka', $ok->id))->assertRedirect('/tugas/abc');
        $this->assertNotNull($ok->fresh()?->read_at);

        foreach ([$evil, $absolute] as $n) {
            $this->actingAs($user)->get(route('notifikasi.buka', $n->id))->assertRedirect(route('notifikasi.index', absolute: false));
            $this->assertNotNull($n->fresh()?->read_at);
        }
    }

    public function test_cannot_open_or_mark_someone_elses_notification(): void
    {
        $user = $this->userWithRole(Role::Siswa);
        $other = $this->userWithRole(Role::Siswa);
        $theirs = $this->notifyRow($other);

        $this->actingAs($user)->get(route('notifikasi.buka', $theirs->id))->assertNotFound();
        $this->actingAs($user)->patch(route('notifikasi.baca', $theirs->id))->assertNotFound();
        $this->assertNull($theirs->fresh()?->read_at);
    }

    public function test_mark_one_and_all_as_read_only_affects_own(): void
    {
        $user = $this->userWithRole(Role::Siswa);
        $other = $this->userWithRole(Role::Siswa);
        $a = $this->notifyRow($user);
        $b = $this->notifyRow($user);
        $theirs = $this->notifyRow($other);

        $this->actingAs($user)->patch(route('notifikasi.baca', $a->id))->assertRedirect();
        $this->assertNotNull($a->fresh()?->read_at);
        $this->assertNull($b->fresh()?->read_at);

        $this->actingAs($user)->patch(route('notifikasi.baca-semua'))->assertRedirect();
        $this->assertNotNull($b->fresh()?->read_at);
        $this->assertNull($theirs->fresh()?->read_at);
    }

    public function test_preferences_page_lists_types_for_role(): void
    {
        $siswa = $this->userWithRole(Role::Siswa);
        $guru = $this->userWithRole(Role::Guru);

        $this->actingAs($siswa)->get(route('notifikasi-pengaturan.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('settings/Notifications')
                ->where('preferensi', fn ($items) => collect($items)->pluck('jenis')->contains('tugas.baru')
                    && collect($items)->pluck('jenis')->contains('materi.baru')
                    && ! collect($items)->pluck('jenis')->contains('tugas.jawaban_masuk')
                    && collect($items)->every(fn ($i) => $i['aktif'] === true)));

        $this->actingAs($guru)->get(route('notifikasi-pengaturan.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('preferensi', fn ($items) => collect($items)->pluck('jenis')->sort()->values()->all() === ['course.salinan', 'tugas.jawaban_masuk']));
    }

    public function test_preferences_are_saved_and_validated(): void
    {
        $siswa = $this->userWithRole(Role::Siswa);
        $url = route('notifikasi-pengaturan.update');

        $this->actingAs($siswa)->put($url, ['nonaktif' => ['tugas.baru']])
            ->assertSessionHasNoErrors()->assertRedirect(route('notifikasi-pengaturan.edit'));
        $this->assertSame(['tugas.baru' => false], $siswa->fresh()?->notification_preferences);

        // Jenis milik peran lain / tak dikenal ditolak, pengaturan tidak berubah.
        $this->actingAs($siswa)->put($url, ['nonaktif' => ['tugas.jawaban_masuk']])->assertSessionHasErrors('nonaktif.0');
        $this->actingAs($siswa)->put($url, ['nonaktif' => ['tidak.ada']])->assertSessionHasErrors('nonaktif.0');
        $this->actingAs($siswa)->put($url, ['nonaktif' => 'tugas.baru'])->assertSessionHasErrors('nonaktif');
        $this->assertSame(['tugas.baru' => false], $siswa->fresh()?->notification_preferences);

        $this->actingAs($siswa)->put($url, ['nonaktif' => []])->assertSessionHasNoErrors();
        $this->assertNull($siswa->fresh()?->notification_preferences);

        // Jenis milik peran lain yang pernah tersimpan dipertahankan.
        $siswa->forceFill(['notification_preferences' => ['tugas.jawaban_masuk' => false]])->save();
        $this->actingAs($siswa)->put($url, ['nonaktif' => ['materi.baru']])->assertSessionHasNoErrors();
        $this->assertEquals(['tugas.jawaban_masuk' => false, 'materi.baru' => false], $siswa->fresh()?->notification_preferences);
    }

    public function test_disabled_type_and_inactive_users_receive_nothing(): void
    {
        $on = $this->userWithRole(Role::Siswa);
        $off = $this->userWithRole(Role::Siswa, ['notification_preferences' => ['uji.contoh' => false]]);
        $inactive = $this->userWithRole(Role::Siswa, ['deactivated_at' => now()]);

        foreach ([$on, $off, $inactive] as $user) {
            $user->notify(new UjiNotification);
        }

        $this->assertSame(1, $on->notifications()->count());
        $this->assertSame(0, $off->notifications()->count());
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame('uji.contoh', $on->notifications()->firstOrFail()->type);
    }

    public function test_digest_channel_merges_until_read(): void
    {
        $user = $this->userWithRole(Role::Siswa);

        $user->notify(new UjiDigestNotification('k1'));
        $user->notify(new UjiDigestNotification('k1'));
        $user->notify(new UjiDigestNotification('k2'));

        $this->assertSame(2, $user->notifications()->count());
        $this->assertSame(2, $user->notifications()->where('data->kunci', 'k1')->firstOrFail()->data['jumlah']);

        $user->unreadNotifications()->update(['read_at' => now()]);
        $user->notify(new UjiDigestNotification('k1'));
        $this->assertSame(3, $user->notifications()->count());
        $this->assertSame(1, $user->unreadNotifications()->firstOrFail()->data['jumlah']);
        $this->assertSame(DigestDatabaseChannel::class, (new UjiDigestNotification('x'))->via($user)[0]);
    }
}

class UjiNotification extends AppNotification
{
    public static function type(): string
    {
        return 'uji.contoh';
    }

    protected function payload(): array
    {
        return ['judul' => 'Uji', 'pesan' => 'Uji', 'url' => '/dashboard'];
    }
}

class UjiDigestNotification extends UjiNotification implements DigestNotification
{
    public function __construct(public string $key) {}

    public function digestKey(): string
    {
        return $this->key;
    }

    protected function payload(): array
    {
        return [...parent::payload(), 'jumlah' => 1];
    }

    public function mergeDigest(array $current): array
    {
        return [...$this->payload(), 'jumlah' => (int) $current['jumlah'] + 1];
    }
}
