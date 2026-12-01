<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('agricultural_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('role', 24);
            $table->string('name', 160);
            $table->string('municipality', 120)->nullable();
            $table->string('province', 120)->nullable();
            $table->string('phone', 32)->nullable();
            $table->timestamps();
            $table->index(['role', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agricultural_contacts');
    }
};
