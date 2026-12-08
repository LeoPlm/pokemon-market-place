<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tâches planifiées, lancées par le scheduler (service « php artisan schedule:work » du compose.yml).
 */

// RG-19 : libérer les annonces réservées dont le paiement n'a pas abouti dans les 30 minutes
Schedule::command('checkouts:release-expired')->everyMinute()->withoutOverlapping();
