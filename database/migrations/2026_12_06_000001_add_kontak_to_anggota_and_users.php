<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anggota', function (Blueprint $t) {
            $t->string('no_wa', 20)->nullable()->unique();
            $t->text('alamat')->nullable();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('no_wa', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('no_wa');
        });

        Schema::table('anggota', function (Blueprint $t) {
            $t->dropUnique(['no_wa']);
            $t->dropColumn(['no_wa', 'alamat']);
        });
    }
};
