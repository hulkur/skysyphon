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
        Schema::create('feed_post', static function (Blueprint $table): void {
            $table->foreignId('feed_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();

            $table->primary(['feed_id', 'post_id']);
            $table->index('post_id');
        });

        $mainFeedId = DB::table('feeds')->where('is_main', true)->value('id');

        DB::table('feed_post')->insertUsing(
            ['feed_id', 'post_id'],
            DB::table('posts')->selectRaw('?, id', [$mainFeedId]),
        );
    }
};
