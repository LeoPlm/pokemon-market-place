<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tâches planifiées, lancées par le scheduler (service « php artisan schedule:work » du compose.yml).
 */

// RG-19 : libérer les annonces réservées dont le paiement n'a pas abouti dans les 30 minutes
Schedule::command('checkouts:release-expired')->everyMinute()->withoutOverlapping();

// RG-21 : annuler et rembourser les commandes non expédiées dans les 5 jours
Schedule::command('orders:cancel-unshipped')->hourly()->withoutOverlapping();

// RG-23 : confirmer la réception 7 jours après l'expédition, sans litige, et payer le vendeur (RG-24)
Schedule::command('orders:auto-confirm')->hourly()->withoutOverlapping();
