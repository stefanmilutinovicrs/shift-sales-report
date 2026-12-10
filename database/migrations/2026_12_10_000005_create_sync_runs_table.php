<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creator_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('status');
            $table->integer('api_requests')->default(0);
            $table->integer('credits_used')->default(0);
            $table->integer('records_saved')->default(0);
            $table->text('error')->nullable();
            $table->timestampTz('started_at')->index();
            $table->timestampTz('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_runs');
    }
};
