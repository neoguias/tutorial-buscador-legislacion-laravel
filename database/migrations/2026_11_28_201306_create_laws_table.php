<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('laws', function (Blueprint $table) {
            $table->id();
            $table->string('boe_id', 30)->unique();
            $table->string('short_name', 20);
            $table->string('title');
            $table->string('rank', 60);
            $table->string('eli_url')->nullable();
            $table->timestamp('consolidated_at')->nullable();
            $table->unsignedInteger('articles_count')->default(0);
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('laws');
    }
};
