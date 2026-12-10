<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milk_contact_farmer_matches', function (Blueprint $table) {
            $table->foreignId('contact_id')->primary()->constrained('agricultural_contacts')->cascadeOnDelete();
            $table->string('original_role', 24);
            $table->foreignId('farmer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('private_farmer_id')->nullable()->constrained('agricultural_contacts')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milk_contact_farmer_matches');
    }
};
