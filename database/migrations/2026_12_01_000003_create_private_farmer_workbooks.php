<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('private_farmer_workbooks', function (Blueprint $table) {
            $table->foreignId('contact_id')->constrained('agricultural_contacts')->cascadeOnDelete();
            $table->string('tab', 24);
            $table->json('sheets');
            $table->primary(['contact_id', 'tab']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('private_farmer_workbooks');
    }
};
