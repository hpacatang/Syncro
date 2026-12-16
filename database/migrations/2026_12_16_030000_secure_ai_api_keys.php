<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_api_keys')
            ->where('api_key', 'like', '$2%')
            ->orWhere('api_key', 'like', '$argon2%')
            ->delete();

        DB::table('ai_api_keys')
            ->whereNotIn('id', DB::table('ai_api_keys')
                ->selectRaw('MAX(id)')
                ->groupBy('user_id', 'provider'))
            ->delete();

        Schema::table('ai_api_keys', function (Blueprint $table): void {
            $table->text('api_key')->change();
            $table->unique(['user_id', 'provider'], 'ai_api_keys_user_provider_unique');
        });
    }

    public function down(): void
    {
        Schema::table('ai_api_keys', function (Blueprint $table): void {
            $table->dropUnique('ai_api_keys_user_provider_unique');
        });
    }
};
