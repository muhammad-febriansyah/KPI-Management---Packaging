<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Record the cost center on the realization itself; null falls back to the product's.
     */
    public function up(): void
    {
        Schema::table('work_realizations', function (Blueprint $table): void {
            $table->foreignId('cost_center_id')->nullable()->after('product_id');
            $table->foreign(['client_id', 'cost_center_id'], 'realizations_client_cost_center_foreign')
                ->references(['client_id', 'id'])
                ->on('cost_centers')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_realizations', function (Blueprint $table): void {
            $table->dropForeign('realizations_client_cost_center_foreign');
            $table->dropColumn('cost_center_id');
        });
    }
};
