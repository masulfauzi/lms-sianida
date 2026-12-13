<?php

namespace Tests\Fixtures\Cascade;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel contoh untuk test soft delete berantai, mengikuti konvensi tabel domain.
 */
class CascadeSchema
{
    public static function create(): void
    {
        Schema::create('cascade_parents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes(precision: 6);
        });

        Schema::create('cascade_children', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->constrained('cascade_parents')->restrictOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes(precision: 6);
        });

        Schema::create('cascade_grandchildren', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('child_id')->constrained('cascade_children')->restrictOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes(precision: 6);
        });

        Schema::create('cascade_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->constrained('cascade_parents')->restrictOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes(precision: 6);
        });
    }
}
