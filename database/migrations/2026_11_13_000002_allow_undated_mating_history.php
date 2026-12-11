<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mating_records', function (Blueprint $table) {
            $table->date('mating_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! DB::table('mating_records')->whereNull('mating_date')->exists()) {
            Schema::table('mating_records', function (Blueprint $table) {
                $table->date('mating_date')->change();
            });
        }
    }
};
