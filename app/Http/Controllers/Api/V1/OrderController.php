<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\ConfirmReception;
use App\Actions\Orders\ShipOrder;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Http\Resources\V1\OrderResource;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Stripe\Exception\ApiErrorException;

/**
 * Commandes de l'utilisateur connecté (US-06, US-16, US-07, US-18). Jeton obligatoire.
 * Mêmes droits et mêmes actions que les pages web : OrderPolicy et App\Actions\Orders.
 */
class OrderController extends ApiController
{
    /**
     * GET /api/v1/orders?as=buyer|seller&status= : mes achats (par défaut) ou mes ventes, les plus récents d'abord.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $orders = Order::query()
            ->when(
                $request->query('as') === 'seller',
                fn (Builder $query) => $query->soldBy($user),
                fn (Builder $query) => $query->where('buyer_id', $user->id),
            )
            ->when(OrderStatus::tryFrom((string) $request->query('status')), fn (Builder $query, OrderStatus $status) => $query->where('status', $status))
            ->with(['buyer', 'listings.card.set', 'listings.seller', 'listings.photos' => fn ($photos) => $photos->where('position', 1)])
            ->latest('paid_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    /**
     * GET /api/v1/orders/{id} : acheteur, vendeur ou équipe (OrderPolicy::view). Sinon 404 : on ne révèle pas
     * l'existence d'une commande à un tiers.
     */
    public function show(Request $request, Order $order): OrderResource
    {
        abort_unless($request->user()->can('view', $order), 404);

        return new OrderResource($order->load(['buyer', 'listings.card.set', 'listings.seller', 'listings.photos']));
    }

    /**
     * POST /api/v1/orders/{id}/ship {tracking_number} : le vendeur expédie (RG-21), payée → expédiée.
     */
    public function ship(Request $request, Order $order, ShipOrder $ship): OrderResource|JsonResponse
    {
        abort_unless($request->user()->can('view', $order), 404);
        Gate::authorize('ship', $order);

        $validated = $request->validate([
            'tracking_number' => ['required', 'string', 'min:6', 'max:40', 'regex:/^[A-Za-z0-9 -]+$/'],
        ]);

        return $this->run($order, fn () => $ship->handle($order, $request->user(), strtoupper(trim($validated['tracking_number']))));
    }

    /**
     * POST /api/v1/orders/{id}/confirm-reception : l'acheteur confirme la réception (RG-23) ; les fonds
     * sont versés au vendeur (RG-24) et la commande est terminée.
     */
    public function confirmReception(Request $request, Order $order, ConfirmReception $confirm): OrderResource|JsonResponse
    {
        abort_unless($request->user()->can('view', $order), 404);
        Gate::authorize('confirmReception', $order);

        return $this->run($order, fn () => $confirm->handle($order, $request->user()));
    }

    /**
     * Exécute une action sur la commande et renvoie la commande à jour.
     * 409 Conflict si la commande a changé de statut entre-temps, 503 si Stripe ne répond pas (rien n'est modifié).
     */
    private function run(Order $order, callable $action): OrderResource|JsonResponse
    {
        try {
            $done = $action();
        } catch (InvalidOrderTransition) {
            $done = false;
        } catch (ApiErrorException $e) {
            report($e);

            return response()->json(['message' => 'Le service de paiement ne répond pas : rien n\'a été modifié, réessayez dans un instant.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if ($done === false) {
            return response()->json(['message' => 'Cette commande a changé de statut entre-temps : action annulée.'], Response::HTTP_CONFLICT);
        }

        return new OrderResource($order->refresh()->load(['buyer', 'listings.card.set', 'listings.seller', 'listings.photos']));
    }
}
