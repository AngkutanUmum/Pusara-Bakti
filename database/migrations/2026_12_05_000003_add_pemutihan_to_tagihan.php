<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tagihan', function (Blueprint $t) {
            $t->timestamp('diputihkan_pada')->nullable();
            $t->foreignId('diputihkan_kasus_id')->nullable()->constrained('kasus');
        });
    }

    public function down(): void
    {
        Schema::table('tagihan', function (Blueprint $t) {
            $t->dropForeign(['diputihkan_kasus_id']);
            $t->dropColumn(['diputihkan_pada', 'diputihkan_kasus_id']);
        });
    }
};
