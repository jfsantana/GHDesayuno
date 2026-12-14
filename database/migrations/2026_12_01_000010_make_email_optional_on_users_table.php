<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** El staff entra con `usuario`; muchos voluntarios no tienen correo. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        foreach (DB::table('users')->whereNull('email')->get(['id', 'usuario']) as $user) {
            DB::table('users')->where('id', $user->id)->update(['email' => "{$user->usuario}@sin-correo.invalid"]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });
    }
};
