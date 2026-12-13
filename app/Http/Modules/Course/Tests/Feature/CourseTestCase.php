<?php

namespace App\Http\Modules\Course\Tests\Feature;

use App\Enums\Role;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Periode\Services\PeriodeAktif;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Dasar test modul Course: periode default 2026/2027 dan periode lama 2025/2026.
 */
abstract class CourseTestCase extends TestCase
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function guru(array $attributes = []): User
    {
        return $this->userWithRole(Role::Guru, $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function siswa(array $attributes = []): User
    {
        return $this->userWithRole(Role::Siswa, $attributes);
    }

    protected function admin(): User
    {
        return $this->userWithRole(Role::Admin);
    }

    /**
     * Course di $periode (bawaan: default) dengan guru dan siswa (opsional) sebagai anggota.
     *
     * @param  list<User>  $siswa
     * @param  array<string, mixed>  $attributes
     */
    protected function course(?User $guru = null, array $siswa = [], ?TahunAjaran $periode = null, CourseStatus $status = CourseStatus::Terbit, array $attributes = []): Course
    {
        $factory = Course::factory()->inPeriode($periode ?? $this->default)->status($status)->state($attributes);

        if ($guru) {
            $factory = $factory->withMember($guru, MemberRole::Guru);
        }

        foreach ($siswa as $s) {
            $factory = $factory->withMember($s, MemberRole::Siswa);
        }

        return $factory->create();
    }

    /**
     * Bertindak sebagai $user dengan periode aktif sesi $periode (guru/admin bisa pindah; siswa diabaikan).
     */
    protected function actingInPeriode(User $user, TahunAjaran $periode): static
    {
        return $this->actingAs($user)->withSession([PeriodeAktif::SESSION_KEY => $periode->id]);
    }
}
