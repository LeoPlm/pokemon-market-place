<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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

        // Production : liens toujours en HTTPS, et commandes destructrices interdites (migrate:fresh, db:wipe…)
        // pour qu'une erreur de manipulation sur le serveur ne vide pas la base
        URL::forceHttps($this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Back office : réservé à l'équipe, et pas à un membre suspendu
        Gate::define('access-backoffice', fn (User $user) => $user->canModerate());

        // Activer son compte vendeur Stripe (RG-02) : compte actif (email vérifié, non suspendu) et hors équipe
        Gate::define('become-seller', fn (User $user) => $user->canTrade());

        // API REST v1 : quota par utilisateur connecté (jeton), sinon par adresse IP. Réponse 429 au-delà.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('marketplace.api.per_minute'))
            ->by($request->user('sanctum')?->getAuthIdentifier() ?? $request->ip()));

        // Création de jeton (email + mot de passe) : quota strict par adresse IP, contre la force brute
        RateLimiter::for('api-login', fn (Request $request) => Limit::perMinute((int) config('marketplace.api.login_per_minute'))
            ->by($request->ip()));
    }
}
