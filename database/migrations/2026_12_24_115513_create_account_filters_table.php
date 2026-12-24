<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_filters', static function (Blueprint $table): void {
            $table->id();
            $table->string('author_did')->unique();
            $table->string('type');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('author_did')->references('did')->on('authors')->cascadeOnDelete();
            $table->index(['type', 'is_active']);
        });
    }
};
