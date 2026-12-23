<?php

use Illuminate\Support\Facades\Schedule;

// Requiere "php artisan schedule:work" o una tarea programada de Windows.
Schedule::command('comedor:sincronizar')->everyMinute()->withoutOverlapping(10);
