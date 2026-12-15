<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('account_type', ['business', 'participant'])->default('participant');
        });

        // Preserve organization access for existing members and platform admins.
        DB::table('users')
            ->where('platform_role', 'admin')
            ->orWhereIn('id', DB::table('organization_members')->select('user_id'))
            ->update(['account_type' => 'business']);

        // Only legacy accounts need a fallback. New accounts require an explicit choice.
        DB::statement('ALTER TABLE users ALTER COLUMN account_type DROP DEFAULT');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('account_type');
        });
    }
};
