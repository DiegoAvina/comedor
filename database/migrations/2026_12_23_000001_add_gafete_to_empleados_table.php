<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empleados', function (Blueprint $table) {
            $table->string('gafete', 20)->nullable()->after('nombre'); // Como viene en la lista de RR. HH.
        });
    }

    public function down(): void
    {
        Schema::table('empleados', fn (Blueprint $table) => $table->dropColumn('gafete'));
    }
};
