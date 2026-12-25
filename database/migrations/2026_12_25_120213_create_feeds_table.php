<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feeds', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 50)->unique();
            $table->boolean('is_main')->default(false);
            $table->unsignedBigInteger('seen_post_id')->default(0);
            $table->timestamps();
        });

        $bookmark = DB::table('settings')->where('key', 'feed.bookmark_post_id')->value('value');

        DB::table('feeds')->insert([
            'name' => 'Main',
            'is_main' => true,
            'seen_post_id' => is_string($bookmark) ? (int) json_decode($bookmark) : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('settings')->where('key', 'feed.bookmark_post_id')->delete();
    }
};
