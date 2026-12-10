<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestampTz('synced_through')->nullable();
            $table->timestampTz('pending_synced_through')->nullable();
            $table->string('pending_page_marker')->nullable();
            $table->timestampTz('chargebacks_synced_at')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_states');
    }
};
