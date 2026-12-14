<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_states', function (Blueprint $table) {
            $table->text('chargebacks_last_error')->nullable()->after('chargebacks_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('sync_states', function (Blueprint $table) {
            $table->dropColumn('chargebacks_last_error');
        });
    }
};
