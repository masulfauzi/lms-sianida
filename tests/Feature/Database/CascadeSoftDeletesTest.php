<?php

namespace Tests\Feature\Database;

use App\Models\Concerns\CascadesSoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;
use Tests\Fixtures\Cascade\CascadeChild;
use Tests\Fixtures\Cascade\CascadeGrandchild;
use Tests\Fixtures\Cascade\CascadeNote;
use Tests\Fixtures\Cascade\CascadeParent;
use Tests\Fixtures\Cascade\CascadeSchema;
use Tests\TestCase;

class CascadeSoftDeletesTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as beginRefreshDatabaseTransaction;
    }

    protected function setUp(): void
    {
        parent::setUp();

        CascadeChild::$refuseDelete = false;
    }

    /**
     * Tabel contoh dibuat sebelum transaksi test dimulai: di MySQL, DDL (CREATE TABLE) melakukan
     * commit implisit sehingga membuatnya di dalam transaksi akan mengakhiri transaksi test dan
     * merusak savepoint (mis. transaksi bersarang milik cascade). Data tetap di-rollback per test.
     */
    public function beginDatabaseTransaction(): void
    {
        CascadeSchema::ensure();

        $this->beginRefreshDatabaseTransaction();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CascadeChild::$refuseDelete = false;

        parent::tearDown();
    }

    /**
     * @return array{CascadeParent, CascadeChild, CascadeChild, CascadeGrandchild, CascadeNote}
     */
    protected function tree(): array
    {
        $parent = CascadeParent::create(['name' => 'induk']);
        $a = $parent->children()->create(['name' => 'anak a']);
        $b = $parent->children()->create(['name' => 'anak b']);
        $grandchild = $a->grandchildren()->create(['name' => 'cucu']);
        $note = $parent->note()->create(['name' => 'catatan']);

        return [$parent, $a, $b, $grandchild, $note];
    }

    protected function deletedAt(Model $model): ?string
    {
        // Nilai mentah dari database (bukan atribut model yang di-cast).
        return $model->newQueryWithoutScopes()->toBase()->where($model->getKeyName(), $model->getKey())->value('deleted_at');
    }

    public function test_domain_models_get_uuid_v7_keys(): void
    {
        [$parent, $a] = $this->tree();

        $this->assertTrue(Str::isUuid($parent->id, 7));
        $this->assertTrue(Str::isUuid($a->id, 7));
    }

    public function test_soft_delete_cascades_to_all_descendants_with_the_same_timestamp(): void
    {
        [$parent, $a, $b, $grandchild, $note] = $this->tree();

        Carbon::setTestNow('2026-12-01 08:00:00');
        $parent->delete();

        foreach ([$parent, $a, $b, $grandchild, $note] as $model) {
            $this->assertSoftDeleted($model);
            $this->assertSame('2026-12-01 08:00:00.000000', $this->deletedAt($model));
        }
    }

    public function test_restore_only_brings_back_children_deleted_together_with_the_parent(): void
    {
        [$parent, $a, $b, $grandchild, $note] = $this->tree();

        // Anak b sudah dihapus lebih dulu, sendiri.
        Carbon::setTestNow('2026-12-01 07:00:00');
        $b->delete();

        Carbon::setTestNow('2026-12-01 08:00:00');
        $parent->delete();
        $this->assertSame('2026-12-01 07:00:00.000000', $this->deletedAt($b), 'Turunan yang sudah terhapus tidak diubah timestamp-nya.');

        Carbon::setTestNow('2026-12-02 09:00:00');
        CascadeParent::withTrashed()->findOrFail($parent->id)->restore();

        $this->assertNotSoftDeleted($parent);
        $this->assertNotSoftDeleted($a);
        $this->assertNotSoftDeleted($grandchild);
        $this->assertNotSoftDeleted($note);
        $this->assertSoftDeleted($b);
        $this->assertSame('2026-12-01 07:00:00.000000', $this->deletedAt($b));
    }

    public function test_deleted_at_is_stored_with_microsecond_precision(): void
    {
        [$parent, $a, $b, $grandchild, $note] = $this->tree();

        Carbon::setTestNow('2026-12-01 08:00:00.123456');
        $parent->delete();

        foreach ([$parent, $a, $b, $grandchild, $note] as $model) {
            $this->assertSame('2026-12-01 08:00:00.123456', $this->deletedAt($model), $model::class);
        }

        $this->assertSame(123456, CascadeParent::withTrashed()->findOrFail($parent->id)->deleted_at?->micro);
        $this->assertSame(123456, $parent->deleted_at?->micro, 'Atribut di memori sama persis dengan database.');
    }

    public function test_child_deleted_alone_in_the_same_second_as_the_parent_stays_deleted(): void
    {
        [$parent, $a, $b, $grandchild, $note] = $this->tree();

        Carbon::setTestNow('2026-12-01 08:00:00.100000');
        $b->delete();

        Carbon::setTestNow('2026-12-01 08:00:00.900000');
        $parent->delete();

        // Dipulihkan dari instance di memori maupun hasil query ulang: hasilnya harus sama.
        $parent->restore();

        $this->assertNotSoftDeleted($parent);
        $this->assertNotSoftDeleted($a);
        $this->assertNotSoftDeleted($grandchild);
        $this->assertNotSoftDeleted($note);
        $this->assertSoftDeleted($b);
        $this->assertSame('2026-12-01 08:00:00.100000', $this->deletedAt($b));
    }

    public function test_restore_from_a_fresh_query_compares_exact_microseconds(): void
    {
        [$parent, $a, $b] = $this->tree();

        Carbon::setTestNow('2026-12-01 08:00:00.100000');
        $b->delete();
        Carbon::setTestNow('2026-12-01 08:00:00.100001');
        $parent->delete();

        CascadeParent::withTrashed()->findOrFail($parent->id)->restore();

        $this->assertNotSoftDeleted($a);
        $this->assertSoftDeleted($b);
    }

    public function test_restoring_a_child_restores_its_own_descendants_only(): void
    {
        [$parent, $a, $b, $grandchild] = $this->tree();

        Carbon::setTestNow('2026-12-01 08:00:00');
        $a->delete();

        $this->assertSoftDeleted($grandchild);
        $this->assertNotSoftDeleted($parent);
        $this->assertNotSoftDeleted($b);

        $a->restore();

        $this->assertNotSoftDeleted($a);
        $this->assertNotSoftDeleted($grandchild);
    }

    public function test_cascade_is_atomic_when_a_descendant_refuses_deletion(): void
    {
        [$parent, $a, $b, $grandchild, $note] = $this->tree();
        CascadeChild::$refuseDelete = true;

        try {
            $parent->delete();
            $this->fail('Soft delete berantai seharusnya gagal.');
        } catch (LogicException) {
            // diharapkan
        }

        foreach ([$parent, $a, $b, $grandchild, $note] as $model) {
            $this->assertNull($this->deletedAt($model), $model::class.' seharusnya batal dihapus (rollback).');
        }
    }

    public function test_force_delete_of_parent_with_children_is_restricted(): void
    {
        [$parent] = $this->tree();

        $this->expectException(QueryException::class);
        $parent->forceDelete();
    }

    public function test_force_delete_works_without_children(): void
    {
        $parent = CascadeParent::create(['name' => 'sendiri']);

        $parent->forceDelete();

        $this->assertModelMissing($parent);
    }

    public function test_trait_includes_soft_deletes(): void
    {
        $this->assertContains(CascadesSoftDeletes::class, class_uses_recursive(CascadeParent::class));
        $this->assertTrue(method_exists(CascadeParent::class, 'trashed'));
    }
}
