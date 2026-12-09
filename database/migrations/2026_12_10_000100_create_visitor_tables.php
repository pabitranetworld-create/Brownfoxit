<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** First-party visitor statistics (Admin → ভিজিটর পরিসংখ্যান). No full IP addresses are stored. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('visitor_sessions')) {
            Schema::create('visitor_sessions', function (Blueprint $t) {
                $t->id();
                $t->char('token', 32)->unique();
                $t->char('visitor_id', 32)->index();
                $t->boolean('is_new')->default(true);
                $t->string('ip_anon', 45)->nullable();
                $t->char('country', 2)->nullable()->index();
                $t->string('browser', 40)->nullable();
                $t->string('os', 40)->nullable();
                $t->string('device', 10)->nullable();
                $t->string('source', 12)->default('direct')->index();
                $t->string('referrer_host', 120)->nullable();
                $t->string('search_engine', 30)->nullable();
                $t->string('campaign', 120)->nullable();
                $t->string('landing_path', 255)->nullable();
                $t->unsignedInteger('pageviews')->default(0);
                $t->unsignedInteger('duration')->default(0);
                $t->timestamp('started_at')->index();
                $t->timestamp('last_seen_at')->index();
            });
        }
        if (! Schema::hasTable('visitor_pageviews')) {
            Schema::create('visitor_pageviews', function (Blueprint $t) {
                $t->id();
                $t->foreignId('session_id')->constrained('visitor_sessions')->cascadeOnDelete();
                $t->char('token', 16)->index();
                $t->string('path', 255)->index();
                $t->string('title', 255)->nullable();
                $t->string('search_term', 120)->nullable();
                $t->unsignedInteger('seconds')->default(0);
                $t->timestamp('created_at')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_pageviews');
        Schema::dropIfExists('visitor_sessions');
    }
};
