<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Follows belong to a feed; blocks keep a null feed and apply everywhere. Existing follows move to the main feed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hashtags', static function (Blueprint $table): void {
            $table->dropUnique(['tag']);
            $table->foreignId('feed_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->unique(['tag', 'feed_id']);
        });

        Schema::table('account_filters', static function (Blueprint $table): void {
            $table->dropUnique(['author_did']);
            $table->foreignId('feed_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->unique(['author_did', 'feed_id']);
        });

        $mainFeedId = DB::table('feeds')->where('is_main', true)->value('id');

        DB::table('hashtags')->where('type', 'follow')->update(['feed_id' => $mainFeedId]);
        DB::table('account_filters')->where('type', 'follow')->update(['feed_id' => $mainFeedId]);
    }
};
