<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('type');
            $table->string('raw_type');
            $table->bigInteger('gross_cents');
            $table->bigInteger('net_cents');
            $table->bigInteger('fee_cents');
            $table->char('currency', 3);
            $table->string('status')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('charged_back_at')->nullable();
            $table->unsignedTinyInteger('shift');
            $table->date('shift_date');
            $table->timestampsTz();

            $table->unique(['creator_id', 'external_id']);
            $table->index('occurred_at');
            $table->index(['shift_date', 'shift', 'creator_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('earnings');
    }
};
