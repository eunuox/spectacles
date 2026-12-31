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
        Schema::create('clarification_questions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('analysis_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('requirement_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->text('question');
            $table->text('rationale')->nullable();
            $table->unsignedSmallInteger('priority')->default(0);
            $table->string('status')->default('open');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clarification_questions');
    }
};
