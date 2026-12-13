<?php

namespace Tests\Feature\Database;

use App\Support\Database\UniqueActive;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UniqueActiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('contoh_anggota', function (Blueprint $table) {
            $table->id();
            $table->string('course');
            $table->string('user');
            $table->string('kode');
            $table->softDeletes();

            $table->uniqueActive(['course', 'user']);
            $table->uniqueActive('kode');
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function insert(array $attributes): int
    {
        return (int) DB::table('contoh_anggota')->insertGetId([
            'course' => 'c1', 'user' => 'u1', 'kode' => 'k1', 'deleted_at' => null, ...$attributes,
        ]);
    }

    public function test_marker_column_is_generated_and_shared_by_indexes(): void
    {
        $this->assertTrue(Schema::hasColumn('contoh_anggota', UniqueActive::COLUMN));

        $active = $this->insert([]);
        $deleted = $this->insert(['user' => 'u2', 'kode' => 'k2', 'deleted_at' => now()]);

        $this->assertSame(1, (int) DB::table('contoh_anggota')->where('id', $active)->value(UniqueActive::COLUMN));
        $this->assertNull(DB::table('contoh_anggota')->where('id', $deleted)->value(UniqueActive::COLUMN));
    }

    public function test_active_rows_must_be_unique(): void
    {
        $this->insert([]);

        $this->expectException(QueryException::class);
        $this->insert(['kode' => 'k9']);
    }

    public function test_second_index_on_the_same_table_is_enforced(): void
    {
        $this->insert([]);

        $this->expectException(QueryException::class);
        $this->insert(['user' => 'u9']);
    }

    public function test_deleted_rows_do_not_block_the_same_values(): void
    {
        $this->insert(['deleted_at' => now()]);
        $this->insert(['deleted_at' => now()]);
        $this->insert([]);

        $this->assertSame(3, DB::table('contoh_anggota')->count());
    }

    public function test_soft_deleting_frees_the_value_and_restoring_conflicts(): void
    {
        $first = $this->insert([]);
        DB::table('contoh_anggota')->where('id', $first)->update(['deleted_at' => now()]);
        $this->insert([]);

        $this->expectException(QueryException::class);
        DB::table('contoh_anggota')->where('id', $first)->update(['deleted_at' => null]);
    }

    public function test_it_can_be_added_to_an_existing_table(): void
    {
        Schema::create('contoh_lama', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->softDeletes();
        });
        DB::table('contoh_lama')->insert([['nama' => 'a', 'deleted_at' => now()], ['nama' => 'a', 'deleted_at' => null]]);

        Schema::table('contoh_lama', fn (Blueprint $table) => $table->uniqueActive('nama'));
        // Index kedua memakai kolom bantu yang sudah ada.
        Schema::table('contoh_lama', fn (Blueprint $table) => $table->uniqueActive(['id', 'nama']));

        $this->expectException(QueryException::class);
        DB::table('contoh_lama')->insert(['nama' => 'a', 'deleted_at' => null]);
    }
}
