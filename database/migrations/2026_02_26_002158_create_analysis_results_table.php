<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analysis_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('code_submission_id')->constrained('code_submissions')->onDelete('cascade');
            $table->json('issues_found')->nullable();          
            $table->json('suggestions')->nullable();          
            $table->decimal('efficiency_score', 5, 2)->nullable(); 
            $table->mediumText('raw_output')->nullable();      
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analysis_results');
    }
};