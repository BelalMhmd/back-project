<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->longText('code_content')->nullable()->after('content');
            $table->foreignId('file_id')->nullable()->constrained('files')->onDelete('set null')->after('code_content');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropForeign(['file_id']);
            $table->dropColumn(['code_content', 'file_id']);
        });
    }
};