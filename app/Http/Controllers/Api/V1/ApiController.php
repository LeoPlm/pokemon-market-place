<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Base des contrôleurs de l'API REST v1 (tâche n° 36).
 * Les contrôleurs orchestrent : les règles métier restent dans les Actions, les Policies et les Enums.
 */
abstract class ApiController extends Controller
{
    /**
     * Taille de page demandée (?per_page=), bornée entre 1 et le maximum de config/marketplace.php.
     */
    protected function perPage(Request $request): int
    {
        $max = (int) config('marketplace.api.max_per_page');
        $perPage = $request->integer('per_page', (int) config('marketplace.api.per_page'));

        return max(1, min($perPage, $max));
    }
}
