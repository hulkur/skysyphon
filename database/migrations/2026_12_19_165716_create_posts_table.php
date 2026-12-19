<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', static function (Blueprint $table): void {
            $table->id();
            $table->string('uri')->unique();
            $table->string('author_did')->index();
            $table->text('text');
            $table->json('facets')->nullable();
            $table->json('images')->nullable();
            $table->timestamp('posted_at')->index();
            $table->timestamps();

            $table->foreign('author_did')->references('did')->on('authors')->cascadeOnUpdate();
        });
    }
};
