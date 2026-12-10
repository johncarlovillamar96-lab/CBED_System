<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milk_cbed_import_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('review_key', 64)->unique();
            $table->string('record_key', 64)->nullable()->index();
            $table->string('workbook');
            $table->string('worksheet');
            $table->unsignedInteger('source_row');
            $table->json('entry');
            $table->json('correction')->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('milk_record_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milk_cbed_import_reviews');
    }
};
