<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(function () {
            $rule = Password::min(8)->letters()->mixedCase()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        // Back office : réservé à l'équipe, et pas à un membre suspendu
        Gate::define('access-backoffice', fn (User $user) => $user->canModerate());

        // Activer son compte vendeur Stripe (RG-02) : compte actif (email vérifié, non suspendu) et hors équipe
        Gate::define('become-seller', fn (User $user) => $user->canTrade());
    }
}
