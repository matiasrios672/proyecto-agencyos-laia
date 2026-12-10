<?php

use Illuminate\Support\Facades\Schedule;

// Finanzas: se corren todos los días en horario argentino (el servicio `worker` ejecuta schedule:work).
Schedule::command('finance:generate-invoices')
    ->dailyAt('07:30')->timezone('America/Argentina/Buenos_Aires')->withoutOverlapping();

Schedule::command('finance:send-reminders')
    ->dailyAt('09:00')->timezone('America/Argentina/Buenos_Aires')->withoutOverlapping();


// Leads: avisa los seguimientos que toca hacer hoy.
Schedule::command('leads:follow-ups')
    ->dailyAt('09:30')->timezone('America/Argentina/Buenos_Aires')->withoutOverlapping();
