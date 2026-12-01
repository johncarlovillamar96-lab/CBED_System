<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('agricultural_contacts', function (Blueprint $table) {
            $table->string('herd_code', 60)->nullable();
            $table->string('barangay', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agricultural_contacts', function (Blueprint $table) {
            $table->dropColumn(['herd_code', 'barangay']);
        });
    }
};
