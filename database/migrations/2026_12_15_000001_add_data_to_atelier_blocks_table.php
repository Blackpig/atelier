<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('atelier.table_prefix', 'atelier_') . 'blocks', function (Blueprint $table) {
            $table->json('data')->nullable()->after('is_published');
        });
    }

    public function down(): void
    {
        Schema::table(config('atelier.table_prefix', 'atelier_') . 'blocks', function (Blueprint $table) {
            $table->dropColumn('data');
        });
    }
};
