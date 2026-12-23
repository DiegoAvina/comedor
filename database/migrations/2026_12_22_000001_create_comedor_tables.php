<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comedores', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80)->unique();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('turnos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60)->unique();
            $table->time('inicio');
            $table->time('fin'); // Si es menor que "inicio", el turno cruza la medianoche.
            $table->boolean('predeterminado')->default(false);
            $table->timestamps();
        });

        Schema::create('empleados', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 32)->unique(); // employeeNoString del terminal.
            $table->string('nombre', 128);
            $table->foreignId('turno_id')->constrained('turnos')->restrictOnDelete();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('equipos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comedor_id')->constrained('comedores')->restrictOnDelete();
            $table->string('nombre', 80);
            $table->string('host', 100);
            $table->string('serie', 100)->unique();
            $table->string('modelo', 80)->nullable();
            $table->string('firmware', 80)->nullable();
            $table->string('usuario', 64);
            $table->text('clave'); // Cifrada.
            $table->boolean('activo')->default(true);
            $table->dateTime('contar_desde'); // Lo anterior a esta fecha no cuenta como consumo.
            $table->dateTime('sincronizado_en')->nullable();
            $table->string('error')->nullable();
            $table->string('aviso')->nullable();
            $table->timestamps();
        });

        // Copia de cada identificación correcta del terminal. No se modifica después.
        Schema::create('eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->foreignId('comedor_id')->constrained('comedores')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->unsignedBigInteger('serial_no');
            $table->dateTime('ocurrido_en');
            $table->unsignedSmallInteger('minor');
            $table->string('resultado', 20);
            $table->timestamps();

            $table->unique(['equipo_id', 'serial_no', 'ocurrido_en']);
            $table->index(['empleado_id', 'ocurrido_en']);
            $table->index(['ocurrido_en', 'resultado']);
        });

        // Una comida extra autorizada por una persona responsable.
        Schema::create('autorizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->foreignId('turno_id')->constrained('turnos')->restrictOnDelete();
            $table->date('jornada');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo');
            $table->timestamps();

            $table->index(['empleado_id', 'turno_id', 'jornada']);
        });

        Schema::create('consumos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evento_id')->unique()->constrained('eventos')->restrictOnDelete();
            $table->foreignId('empleado_id')->constrained('empleados')->restrictOnDelete();
            $table->foreignId('turno_id')->constrained('turnos')->restrictOnDelete();
            $table->foreignId('comedor_id')->constrained('comedores')->restrictOnDelete();
            $table->date('jornada'); // Día en que empezó el turno, no el día del reloj.
            $table->unsignedTinyInteger('numero')->default(1); // Mayor que 1 solo con autorización.
            $table->dateTime('consumido_en');
            $table->boolean('fuera_de_horario')->default(false);
            $table->timestamps();

            // Garantía de la regla: una comida por empleado y turno, en todos los comedores.
            $table->unique(['empleado_id', 'turno_id', 'jornada', 'numero'], 'consumos_una_comida_por_turno');
            $table->index(['consumido_en', 'comedor_id']);
        });
    }

    public function down(): void
    {
        foreach (['consumos', 'autorizaciones', 'eventos', 'equipos', 'empleados', 'turnos', 'comedores'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
