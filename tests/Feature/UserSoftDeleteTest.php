<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Support\Database\UniqueActive;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Tahap 1 docs/RENCANA-LMS.md: users memakai UUID v7 dan soft delete.
 */
class UserSoftDeleteTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    public function test_users_have_uuid_v7_keys_used_by_role_pivot(): void
    {
        $this->syncRolesAndPermissions();
        $user = $this->userWithRole(Role::Guru);

        $this->assertIsString($user->id);
        $this->assertTrue(Str::isUuid($user->id, 7));
        $this->assertFalse($user->getIncrementing());
        $this->assertSame($user->id, DB::table('model_has_roles')->value('model_id'));
        $this->assertTrue(User::findOrFail($user->id)->hasRole('guru'));
    }

    public function test_deleted_at_has_microsecond_precision(): void
    {
        $user = User::factory()->create();

        Carbon::setTestNow('2026-12-01 08:00:00.654321');
        $user->delete();
        Carbon::setTestNow();

        $this->assertSame('2026-12-01 08:00:00.654321', DB::table('users')->where('id', $user->id)->value('deleted_at'));
        $this->assertSame(654321, User::withTrashed()->findOrFail($user->id)->deleted_at?->micro);
    }

    public function test_delete_is_soft_and_restore_brings_back_the_account(): void
    {
        $user = User::factory()->create();

        $user->delete();

        $this->assertSoftDeleted($user);
        $this->assertNull(User::find($user->id));
        $this->assertNotNull(User::withTrashed()->find($user->id));

        $user->restore();

        $this->assertNotSoftDeleted($user);
        $this->assertNotNull(User::find($user->id));
    }

    public function test_marker_column_is_not_exposed(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertNotNull($user);
        $this->assertArrayNotHasKey(UniqueActive::COLUMN, $user->toArray());
    }

    public function test_email_is_unique_only_among_non_deleted_users(): void
    {
        $old = User::factory()->create(['email' => 'sama@example.test']);

        try {
            User::factory()->create(['email' => 'sama@example.test']);
            $this->fail('Dua akun aktif tidak boleh memakai email yang sama.');
        } catch (QueryException) {
            $this->assertSame(1, User::withTrashed()->count());
        }

        $old->delete();
        $new = User::factory()->create(['email' => 'sama@example.test']);

        // Beberapa akun terhapus boleh memakai email yang sama.
        $new->delete();
        User::factory()->create(['email' => 'sama@example.test']);
        $this->assertSame(3, User::withTrashed()->where('email', 'sama@example.test')->count());
        $this->assertSame(1, User::where('email', 'sama@example.test')->count());

        // Memulihkan akun lama ketika email-nya dipakai akun aktif ditolak database.
        $this->expectException(QueryException::class);
        $old->restore();
    }

    public function test_deleted_user_cannot_log_in_with_password(): void
    {
        $user = User::factory()->create();
        $user->delete();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_deleted_user_is_not_resolved_from_session_or_remember_cookie(): void
    {
        $user = User::factory()->create(['remember_token' => Str::random(60)]);
        $guard = Auth::guard('web');
        $recaller = $user->id.'|'.$user->getRememberToken().'|'.$user->getAuthPassword();

        // Kontrol positif: cookie "ingat saya" yang sama berhasil sebelum akun dihapus.
        $this->withCookie($guard->getRecallerName(), $recaller)->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($user);

        $user->delete();
        Auth::forgetGuards();

        $this->assertNull(Auth::guard('web')->getProvider()->retrieveById($user->id));
        $this->withCookie(Auth::guard('web')->getRecallerName(), $recaller)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_remember_token_is_rotated_so_old_cookie_fails_even_after_restore(): void
    {
        $user = User::factory()->create(['remember_token' => Str::random(60)]);
        $oldToken = $user->getRememberToken();

        $user->delete();
        $user->restore();

        $this->assertNotSame($oldToken, $user->fresh()?->getRememberToken());
        $this->assertNull(Auth::guard('web')->getProvider()->retrieveByToken($user->id, (string) $oldToken));
    }

    public function test_running_session_of_deleted_user_is_logged_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->delete();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_database_sessions_of_deleted_user_are_removed(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $other = User::factory()->create();

        foreach ([$user, $other] as $i => $owner) {
            DB::table('sessions')->insert([
                'id' => 'sesi-'.$i,
                'user_id' => $owner->id,
                'payload' => '',
                'last_activity' => time(),
            ]);
        }

        $user->delete();

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
    }

    public function test_passkey_login_is_refused_for_deleted_or_deactivated_users(): void
    {
        $user = User::factory()->create();
        $passkey = (new Passkey)->forceFill(['user_id' => $user->id]);

        $this->assertTrue(Passkeys::allowsLogin(Request::create('/'), $passkey));

        $user->delete();
        $this->assertFalse(Passkeys::allowsLogin(Request::create('/'), $passkey->unsetRelation('user')));

        $user->restore();
        $user->forceFill(['deactivated_at' => now()])->save();
        $this->assertFalse(Passkeys::allowsLogin(Request::create('/'), $passkey->unsetRelation('user')));
    }
}
