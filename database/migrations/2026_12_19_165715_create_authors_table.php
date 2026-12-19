<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authors', static function (Blueprint $table): void {
            $table->string('did')->primary();
            $table->string('handle')->nullable();
            $table->string('display_name')->nullable();
            $table->string('avatar_url', 2048)->nullable();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamps();
        });
    }
};
