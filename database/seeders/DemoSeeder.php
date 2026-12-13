<?php

namespace Database\Seeders;

use App\Enums\CardCondition;
use App\Enums\DisputeDecision;
use App\Enums\DisputeReason;
use App\Enums\DisputeStatus;
use App\Enums\Edition;
use App\Enums\GradingCompany;
use App\Enums\Language;
use App\Enums\ListingStatus;
use App\Enums\ModerationAction;
use App\Enums\OrderStatus;
use App\Enums\ShippingMethod;
use App\Enums\UserRole;
use App\Models\Card;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Dispute;
use App\Models\DisputeMessage;
use App\Models\Listing;
use App\Models\Message;
use App\Models\ModerationLog;
use App\Models\Order;
use App\Models\OrderStatusChange;
use App\Models\Report;
use App\Models\Review;
use App\Models\SupportRequest;
use App\Models\User;
use App\Notifications\CardsSold;
use App\Notifications\OrderShipped;
use App\Services\DemoPhotos;
use App\Services\OrderPricing;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Stripe\StripeClient;

/**
 * Données de démo de la soutenance (tâche n° 38) : membres, annonces et commandes à tous les stades.
 *
 * - Sans factory ni Faker : Faker est un paquet de dev, absent de l'image de production.
 * - Sans dépendance à Internet : si les images officielles sont injoignables, DemoPhotos en dessine.
 * - Ne s'exécute qu'une fois : relancer db:seed sur une base déjà remplie ne crée pas de doublon.
 * - Aucun email envoyé : les modèles sont écrits directement, sans passer par les Actions qui notifient.
 *
 * Pas d'annonce « réservée » : une réservation expire en 30 minutes, elle se montre en lançant un vrai paiement.
 */
class DemoSeeder extends Seeder
{
    /** Vendeur principal : toutes les commandes en cours sont les siennes (voir DEMO_STRIPE_ACCOUNT). */
    public const MAIN_SELLER = 'sacha_92';

    /** @var array<string, User> */
    private array $users = [];

    private ?StripeClient $stripe = null;

    public function __construct(private OrderPricing $pricing, private DemoPhotos $photos) {}

    public function run(): void
    {
        if (User::query()->where('username', self::MAIN_SELLER)->exists()) {
            $this->command->warn('Données de démo déjà présentes : rien à faire.');

            return;
        }

        $account = config('marketplace.demo.stripe_account');
        $secret = (string) config('services.stripe.secret');

        // Un paiement de démo n'est créé qu'avec une clé de TEST : jamais d'argent réel
        if ($account && str_starts_with($secret, 'sk_test_')) {
            $this->stripe = new StripeClient($secret);
        }

        $password = config('marketplace.demo.password') ?: (app()->isProduction() ? Str::password(16, symbols: false) : 'password');

        DB::transaction(function () use ($password, $account) {
            $this->seedUsers($password, $account);
            $this->seedListings();
            $this->seedOrders();
            $this->seedConversations();
            $this->seedModeration();
        });

        $this->command->info('Démo : '.User::query()->count().' membres, '.Listing::query()->count().' annonces, '.Order::query()->count().' commandes.');

        if (! config('marketplace.demo.password')) {
            $this->command->warn("Mot de passe de tous les comptes de démo : {$password}");
        }
    }

    private function seedUsers(string $password, ?string $mainStripeAccount): void
    {
        // pseudo, prénom, nom, adresse, code postal, ville, vendeur, rôle, inscrit il y a (jours)
        $rows = [
            [self::MAIN_SELLER, 'Sacha', 'Martin', '12 rue de la Paix', '92100', 'Boulogne-Billancourt', true, UserRole::User, 420],
            ['ondine_75', 'Ondine', 'Bernard', '8 avenue Parmentier', '75011', 'Paris', true, UserRole::User, 310],
            ['pierre_13', 'Pierre', 'Roche', '3 cours Julien', '13006', 'Marseille', true, UserRole::User, 265],
            ['red_01', 'Red', 'Dubois', '27 rue des Lilas', '01000', 'Bourg-en-Bresse', true, UserRole::User, 190],
            ['erika_69', 'Erika', 'Fleury', '5 quai Rambaud', '69002', 'Lyon', true, UserRole::User, 150],
            ['peter_31', 'Peter', 'Garnier', '14 rue Saint-Rome', '31000', 'Toulouse', false, UserRole::User, 60],
            ['aurore_59', 'Aurore', 'Lefebvre', '2 place du Concert', '59800', 'Lille', false, UserRole::User, 45],
            ['giovanni_06', 'Giovanni', 'Sakaki', '1 promenade du Paillon', '06000', 'Nice', true, UserRole::User, 50],
            ['moderateur', null, null, null, null, null, false, UserRole::Moderator, 430],
            ['admin', null, null, null, null, null, false, UserRole::Admin, 430],
        ];

        $hash = Hash::make($password);

        foreach ($rows as [$username, $first, $last, $address, $postcode, $city, $seller, $role, $days]) {
            $joined = now()->subDays($days);
            $main = $username === self::MAIN_SELLER;

            $this->users[$username] = $this->persist(new User, [
                'username' => $username,
                'first_name' => $first,
                'last_name' => $last,
                // example.com est réservé aux exemples : un email de démo n'arrive chez personne
                'email' => $username.'@example.com',
                'email_verified_at' => $joined,
                'password' => $hash,
                'address' => $address,
                'postal_code' => $postcode,
                'city' => $city,
                'country' => $address ? 'FR' : null,
                'role' => $role,
                'stripe_account_id' => $seller ? ($main && $mainStripeAccount ? $mainStripeAccount : 'acct_demo_'.$username) : null,
                'stripe_account_active' => $seller,
            ], $joined);
        }
    }

    private function seedListings(): void
    {
        $fr = Language::French;
        $en = Language::English;
        $letter = ShippingMethod::TrackedLetter;
        $parcel = ShippingMethod::InsuredParcel;
        $first = Edition::FirstEdition;
        $unlimited = Edition::Unlimited;

        // vendeur, carte (id TCGdex), prix en centimes, état ou [organisme, note], édition, langue, envoi, il y a (heures), description
        $rows = [
            [self::MAIN_SELLER, 'base1-4', 18900, CardCondition::VeryGood, $unlimited, $fr, $parcel, 3, 'Dracaufeu holo conservé sous sleeve depuis l\'enfance. Très légères traces de blanc au verso, holo sans rayure.'],
            [self::MAIN_SELLER, 'base1-58', 450, CardCondition::LikeNew, $unlimited, $fr, $letter, 9, 'Sortie de booster, directement en sleeve.'],
            ['ondine_75', 'base3-10', 2400, CardCondition::VeryGood, $first, $fr, $letter, 14, 'Lokhlass holo première édition, bords propres.'],
            ['red_01', 'base1-2', 32000, [GradingCompany::Psa, 8], $unlimited, $en, $parcel, 20, 'Tortank holo gradé PSA 8, boîtier sans rayure.'],
            ['pierre_13', 'base1-15', 4900, CardCondition::Good, $unlimited, $fr, $letter, 26, 'Florizarre holo, petites traces de jeu visibles sur les photos.'],
            ['erika_69', 'gym1-4', 1500, CardCondition::LikeNew, $first, $en, $letter, 30, null],
            ['ondine_75', 'base1-6', 1990, CardCondition::VeryGood, $unlimited, $fr, $letter, 41, 'Léviator holo, légère usure des coins.'],
            [self::MAIN_SELLER, 'base2-4', 2800, CardCondition::LikeNew, $first, $fr, $letter, 50, 'Voltali holo Jungle, première édition.'],
            [self::MAIN_SELLER, 'base2-3', 2600, CardCondition::VeryGood, $unlimited, $fr, $letter, 51, 'Pyroli holo Jungle. Envoi groupé possible avec Voltali et Aquali.'],
            [self::MAIN_SELLER, 'base2-12', 2700, CardCondition::VeryGood, $unlimited, $fr, $letter, 52, 'Aquali holo Jungle.'],
            ['red_01', 'base1-10', 3500, CardCondition::VeryGood, $unlimited, $en, $letter, 60, 'Mewtwo holo en anglais.'],
            ['red_01', 'base5-4', 15000, [GradingCompany::Pca, 9.5], $first, $fr, $parcel, 72, 'Dracaufeu obscur holo première édition, gradé PCA 9,5.'],
            ['pierre_13', 'base3-5', 5200, CardCondition::VeryGood, $first, $fr, $letter, 80, 'Ectoplasma holo Fossile.'],
            ['pierre_13', 'base3-2', 2900, CardCondition::Good, $unlimited, $fr, $letter, 95, null],
            ['erika_69', 'gym2-4', 2200, CardCondition::VeryGood, $unlimited, $en, $letter, 110, 'Florizarre d\'Erika.'],
            ['ondine_75', 'gym1-9', 1750, CardCondition::LikeNew, $first, $en, $letter, 130, 'Hypocéan d\'Ondine : la carte de mon pseudo !'],
            ['ondine_75', 'base1-16', 1600, CardCondition::Good, $unlimited, $fr, $letter, 150, null],
            ['pierre_13', 'basep-8', 900, CardCondition::VeryGood, $unlimited, $en, $letter, 170, 'Mew promo Wizards.'],
            ['red_01', 'base4-4', 9900, CardCondition::Good, $unlimited, $en, $parcel, 190, 'Dracaufeu du Base Set 2, traces de jeu.'],
            ['erika_69', 'base2-11', 2100, CardCondition::Damaged, $unlimited, $fr, $letter, 210, 'Ronflex holo avec un pli en haut à droite, vendu pour compléter une collection.'],
            ['pierre_13', 'base1-14', 1300, CardCondition::VeryGood, $unlimited, $fr, $letter, 230, null],
            ['erika_69', 'basep-1', 700, CardCondition::LikeNew, $unlimited, $en, $letter, 260, 'Pikachu promo.'],
            ['red_01', 'gym2-2', 21000, [GradingCompany::Psa, 9], $first, $en, $parcel, 300, 'Dracaufeu d\'Auguste gradé PSA 9.'],
            [self::MAIN_SELLER, 'base3-4', 3300, CardCondition::VeryGood, $unlimited, $fr, $letter, 340, 'Dracolosse holo Fossile.'],
        ];

        foreach ($rows as $row) {
            $this->listing(...$row);
        }

        $withdrawn = $this->listing(self::MAIN_SELLER, 'base1-7', 800, CardCondition::Good, $unlimited, $fr, $letter, 400, 'Tygnon holo.');
        $withdrawn->forceFill(['status' => ListingStatus::Withdrawn])->save();

        // Questions sous l'annonce la plus en vue
        $star = Listing::query()->whereRelation('card', 'external_id', 'base1-4')->firstOrFail();
        $question = $this->comment($star, 'peter_31', 'Bonjour, y a-t-il des rayures sur la partie holo ?', 2.5);
        $this->comment($star, self::MAIN_SELLER, 'Bonjour, aucune rayure : elle a toujours été sous sleeve.', 2, $question);
        $this->comment($star, 'red_01', 'Superbe exemplaire, bonne vente !', 1);
    }

    private function seedOrders(): void
    {
        $main = self::MAIN_SELLER;

        // En cours : une à expédier, une à réceptionner, une en litige
        $toShip = $this->order('ondine_75', $main, [['base1-9', 1200], ['base1-12', 1800]], paidDaysAgo: 1);
        $inTransit = $this->order('peter_31', $main, [['base1-8', 1400]], paidDaysAgo: 3, shippedDaysAgo: 2);
        $disputed = $this->order('ondine_75', $main, [['base3-12', 2600]], paidDaysAgo: 6, shippedDaysAgo: 4);
        $this->dispute($disputed, DisputeReason::NotAsDescribed, 'La carte est annoncée en très bon état, mais elle a un pli marqué dans le coin inférieur gauche.', 1);

        // Terminée sans avis : l'acheteur peut encore noter (14 jours)
        $this->order('peter_31', $main, [['base2-2', 900]], paidDaysAgo: 10, shippedDaysAgo: 9, closedDaysAgo: 3);

        // Terminées et notées : acheteur, vendeur, carte, prix, payée il y a (jours), note, avis, réponse
        $reviewed = [
            ['ondine_75', $main, 'base1-11', 1900, 40, 5, 'Carte conforme, envoi très soigné. Merci !', 'Merci à vous, à bientôt !'],
            ['red_01', $main, 'base2-9', 1500, 33, 5, 'Rapide et bien protégée.', null],
            ['aurore_59', $main, 'base1-13', 1100, 18, 4, 'Carte conforme, livraison un peu longue.', null],
            ['peter_31', 'ondine_75', 'base1-5', 1300, 28, 5, 'Parfait, je recommande.', null],
            [$main, 'ondine_75', 'base3-7', 1000, 22, 4, null, null],
            ['ondine_75', 'pierre_13', 'base3-1', 2300, 36, 5, 'Ptéra magnifique, encore plus beau en vrai.', 'Ravi qu\'il vous plaise !'],
            ['aurore_59', 'pierre_13', 'base3-9', 1200, 15, 3, 'État un peu moins bon que sur les photos.', 'Désolé, je ferai des photos plus nettes.'],
            [$main, 'red_01', 'base1-1', 5500, 48, 5, 'Vendeur sérieux, colis assuré impeccable.', null],
            ['erika_69', 'red_01', 'base5-8', 2100, 26, 5, null, null],
            ['peter_31', 'erika_69', 'gym1-5', 1600, 20, 5, 'Très bon contact.', null],
        ];

        foreach ($reviewed as [$buyer, $seller, $card, $price, $days, $rating, $comment, $reply]) {
            $order = $this->order($buyer, $seller, [[$card, $price]], paidDaysAgo: $days, shippedDaysAgo: $days - 2, closedDaysAgo: $days - 6);
            $at = now()->subDays($days - 7);

            $this->persist(new Review, [
                'order_id' => $order->id,
                'rating' => $rating,
                'comment' => $comment,
                'seller_reply' => $reply,
                'seller_replied_at' => $reply ? $at->copy()->addHours(5) : null,
            ], $at);
        }

        // Remboursées : annulation par le vendeur (RG-22), et litige tranché pour l'acheteur (RG-26)
        $this->order('aurore_59', 'erika_69', [['gym2-1', 1400]], paidDaysAgo: 12, closedDaysAgo: 11, refundNote: 'Annulée par le vendeur : carte abîmée avant l\'envoi.');

        $lost = $this->order('peter_31', 'giovanni_06', [['base5-5', 6500]], paidDaysAgo: 30, shippedDaysAgo: 27, closedDaysAgo: 18, refundNote: 'Litige : acheteur remboursé.', throughDispute: true);
        $this->dispute($lost, DisputeReason::NotReceived, 'Le suivi n\'a jamais évolué et le vendeur ne répond plus.', 21, resolvedDaysAgo: 18);

        // Version courte des emails, sur le site seulement
        Notification::sendNow($this->users[$main], new CardsSold($toShip), ['database']);
        Notification::sendNow($this->users['peter_31'], new OrderShipped($inTransit), ['database']);

        $this->persist(new SupportRequest, [
            'user_id' => $this->users['ondine_75']->id,
            'order_id' => $disputed->id,
            'name' => 'Ondine Bernard',
            'email' => 'ondine_75@example.com',
            'subject' => 'Délai de traitement de mon litige',
            'message' => 'Bonjour, sous combien de temps mon litige sera-t-il examiné ? Merci.',
        ], now()->subHours(6));
    }

    private function seedConversations(): void
    {
        // carte de l'annonce, acheteur potentiel, messages [auteur, texte, il y a (heures)]
        $threads = [
            ['base1-4', 'peter_31', [
                ['peter_31', 'Bonjour, accepteriez-vous d\'envoyer une photo du verso en plein jour ?', 2.8],
                [self::MAIN_SELLER, 'Bonjour ! Bien sûr, je l\'ajoute à l\'annonce ce soir.', 2],
                ['peter_31', 'Merci, je la regarde et je me décide.', 1],
            ]],
            ['base2-4', 'ondine_75', [
                ['ondine_75', 'Bonjour, si je prends Voltali, Pyroli et Aquali, un seul envoi suffit ?', 30],
                [self::MAIN_SELLER, 'Oui : mettez les trois au panier, les frais de port ne sont comptés qu\'une fois.', 28],
            ]],
            ['base1-2', 'aurore_59', [
                ['aurore_59', 'Bonjour, le boîtier PSA a-t-il des rayures ?', 10],
            ]],
        ];

        foreach ($threads as [$card, $buyer, $messages]) {
            $listing = Listing::query()->where('status', ListingStatus::Available)->whereRelation('card', 'external_id', $card)->firstOrFail();
            $conversation = $this->persist(new Conversation, [
                'listing_id' => $listing->id,
                'buyer_id' => $this->users[$buyer]->id,
            ], $this->hoursAgo($messages[0][2]));

            foreach ($messages as $index => [$sender, $content, $hours]) {
                // Lu au moment de la réponse ; le dernier message reste non lu
                $next = $messages[$index + 1] ?? null;
                $this->persist(new Message, [
                    'conversation_id' => $conversation->id,
                    'sender_id' => $this->users[$sender]->id,
                    'content' => $content,
                    'read_at' => $next ? $this->hoursAgo($next[2]) : null,
                ], $this->hoursAgo($hours));
            }
        }
    }

    private function seedModeration(): void
    {
        $fr = Language::French;
        $letter = ShippingMethod::TrackedLetter;

        // À traiter : une annonce et un commentaire signalés
        $suspicious = $this->listing('giovanni_06', 'base1-4', 4500, CardCondition::LikeNew, Edition::FirstEdition, $fr, $letter, 60, 'Dracaufeu première édition NEUF, prix cassé, vente rapide !!!');
        $this->report($suspicious, 'pierre_13', 'Contrefaçon', 'La police de caractères des points de vie n\'est pas la bonne.', 8);
        $this->report($suspicious, 'red_01', 'Arnaque suspectée', 'Une première édition à ce prix, c\'est très suspect.', 6);

        $graded = Listing::query()->whereRelation('card', 'external_id', 'base1-2')->firstOrFail();
        $spam = $this->comment($graded, 'giovanni_06', 'J\'ai la même moins chère, écrivez-moi en dehors du site.', 15);
        $this->report($spam, 'red_01', 'Contenu inapproprié ou hors sujet', null, 14);

        // Déjà traité : une annonce masquée, avec son motif dans le journal
        $hidden = $this->listing('giovanni_06', 'base5-2', 3000, CardCondition::LikeNew, Edition::Unlimited, $fr, $letter, 96, 'Arbok obscur.');
        $hidden->forceFill(['status' => ListingStatus::Hidden])->save();
        $this->log(ModerationAction::ListingHidden, $hidden, 'Photos reprises d\'un autre site : publiez des photos de votre carte.', 90);
    }

    /**
     * @param  CardCondition|array{GradingCompany, int|float}  $condition
     */
    private function listing(string $seller, string $card, int $price, CardCondition|array $condition, Edition $edition, Language $language, ShippingMethod $shipping, float $hoursAgo, ?string $description): Listing
    {
        $graded = is_array($condition) ? $condition : null;
        $reference = Card::query()->where('external_id', $card)->firstOrFail();

        $listing = $this->persist(new Listing, [
            'seller_id' => $this->users[$seller]->id,
            'card_id' => $reference->id,
            'description' => $description,
            'price' => $price,
            'card_condition' => $graded ? null : $condition,
            'is_graded' => $graded !== null,
            'grading_company' => $graded[0] ?? null,
            'grade' => $graded[1] ?? null,
            'edition' => $edition,
            'language' => $language,
            'shipping_method' => $shipping,
            'status' => ListingStatus::Available,
        ], $this->hoursAgo($hoursAgo));

        foreach ($this->photos->store($listing, $reference) as $index => $path) {
            $listing->photos()->create(['path' => $path, 'position' => $index + 1]);
        }

        return $listing;
    }

    /**
     * Crée une commande et ses annonces vendues, avec les montants de OrderPricing et un historique daté.
     *
     * @param  list<array{string, int}>  $cards  id TCGdex et prix en centimes
     */
    private function order(string $buyer, string $seller, array $cards, int $paidDaysAgo, ?int $shippedDaysAgo = null, ?int $closedDaysAgo = null, ?string $refundNote = null, bool $throughDispute = false): Order
    {
        $listings = array_map(fn (array $card) => $this->listing($seller, $card[0], $card[1], CardCondition::VeryGood, Edition::Unlimited, Language::French, ShippingMethod::TrackedLetter, ($paidDaysAgo + 3) * 24, null), $cards);

        $quote = $this->pricing->quote($listings);
        $buyerUser = $this->users[$buyer];
        $sellerUser = $this->users[$seller];
        $paidAt = now()->subDays($paidDaysAgo)->subHours(2);
        $shippedAt = $shippedDaysAgo === null ? null : now()->subDays($shippedDaysAgo);
        $closedAt = $closedDaysAgo === null ? null : now()->subDays($closedDaysAgo);
        $status = match (true) {
            $closedAt !== null => $refundNote ? OrderStatus::Refunded : OrderStatus::Completed,
            $shippedAt !== null => OrderStatus::Shipped,
            default => OrderStatus::Paid,
        };

        $order = $this->persist(new Order, [
            'buyer_id' => $buyerUser->id,
            'subtotal' => $quote->subtotal,
            'shipping_fee' => $quote->shippingFee,
            'protection_fee' => $quote->protectionFee,
            'total' => $quote->total(),
            'status' => $status,
            'tracking_number' => $shippedAt ? '8R'.(40012345678 + $paidDaysAgo * 7919) : null,
            'stripe_payment_intent_id' => $closedAt ? 'pi_demo_'.Str::random(16) : $this->payment($quote->total()),
            'stripe_transfer_id' => $status === OrderStatus::Completed ? 'tr_demo_'.Str::random(16) : null,
            'stripe_refund_id' => $status === OrderStatus::Refunded ? 're_demo_'.Str::random(16) : null,
            'paid_at' => $paidAt,
            'shipped_at' => $shippedAt,
            'received_at' => $status === OrderStatus::Completed ? $closedAt : null,
            'closed_at' => $closedAt,
            'shipping_first_name' => $buyerUser->first_name,
            'shipping_last_name' => $buyerUser->last_name,
            'shipping_address' => $buyerUser->address,
            'shipping_postal_code' => $buyerUser->postal_code,
            'shipping_city' => $buyerUser->city,
            'shipping_country' => 'FR',
        ], $paidAt);

        foreach ($listings as $listing) {
            $listing->forceFill(['status' => ListingStatus::Sold, 'order_id' => $order->id])->save();
        }

        $this->history($order, null, OrderStatus::Paid, null, $paidAt);

        if ($shippedAt) {
            $this->history($order, OrderStatus::Paid, OrderStatus::Shipped, $sellerUser, $shippedAt);
        }

        if ($closedAt && $throughDispute) {
            $this->history($order, OrderStatus::Shipped, OrderStatus::Disputed, $buyerUser, $closedAt->copy()->subDays(3));
            $this->history($order, OrderStatus::Disputed, $status, $this->users['moderateur'], $closedAt, $refundNote);
        } elseif ($closedAt) {
            // Remboursée : c'est le vendeur qui annule. Terminée : c'est l'acheteur qui confirme
            $this->history($order, $shippedAt ? OrderStatus::Shipped : OrderStatus::Paid, $status, $refundNote ? $sellerUser : $buyerUser, $closedAt, $refundNote);
        }

        return $order->load(['buyer', 'listings.card.set', 'listings.seller']);
    }

    /**
     * Identifiant du paiement d'une commande en cours. Avec DEMO_STRIPE_ACCOUNT, un VRAI paiement est créé en mode
     * test : le versement au vendeur et le remboursement fonctionnent alors en direct pendant la démo.
     * « pm_card_bypassPending » rend les fonds disponibles tout de suite.
     */
    private function payment(int $amount): string
    {
        if ($this->stripe === null) {
            return 'pi_demo_'.Str::random(16);
        }

        return $this->stripe->paymentIntents->create([
            'amount' => $amount,
            'currency' => (string) config('marketplace.checkout.currency'),
            'payment_method' => 'pm_card_bypassPending',
            'payment_method_types' => ['card'],
            'confirm' => true,
            'transfer_group' => 'demo-'.Str::random(12),
            'description' => 'Commande de démo',
        ])->id;
    }

    private function dispute(Order $order, DisputeReason $reason, string $description, int $openedDaysAgo, ?int $resolvedDaysAgo = null): void
    {
        $openedAt = now()->subDays($openedDaysAgo);
        $resolvedAt = $resolvedDaysAgo === null ? null : now()->subDays($resolvedDaysAgo);
        $justification = 'Aucune preuve d\'expédition fournie par le vendeur : remboursement intégral.';

        $dispute = $this->persist(new Dispute, [
            'order_id' => $order->id,
            'moderator_id' => $resolvedAt ? $this->users['moderateur']->id : null,
            'reason' => $reason,
            'description' => $description,
            'status' => $resolvedAt ? DisputeStatus::Resolved : DisputeStatus::Open,
            'decision' => $resolvedAt ? DisputeDecision::RefundBuyer : null,
            'justification' => $resolvedAt ? $justification : null,
            'resolved_at' => $resolvedAt,
        ], $openedAt);

        if ($resolvedAt) {
            $this->log(ModerationAction::DisputeResolved, $dispute, $justification, $resolvedDaysAgo * 24);

            return;
        }

        $order->forceFill(['status' => OrderStatus::Disputed])->save();
        $this->history($order, OrderStatus::Shipped, OrderStatus::Disputed, $order->buyer, $openedAt);

        $message = new DisputeMessage;
        $message->forceFill([
            'dispute_id' => $dispute->id,
            'user_id' => $order->seller()?->id,
            'content' => 'Bonjour, la carte est partie sans pli : il a pu apparaître pendant le transport. Pouvez-vous montrer l\'état de l\'enveloppe ?',
            'created_at' => $openedAt->copy()->addHours(4),
        ])->save();
    }

    private function history(Order $order, ?OrderStatus $from, OrderStatus $to, ?User $by, CarbonInterface $at, ?string $note = null): void
    {
        $change = new OrderStatusChange;
        $change->forceFill([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $by?->id,
            'note' => $note,
            'created_at' => $at,
        ])->save();
    }

    private function comment(Listing $listing, string $author, string $content, float $hoursAgo, ?Comment $parent = null): Comment
    {
        return $this->persist(new Comment, [
            'listing_id' => $listing->id,
            'user_id' => $this->users[$author]->id,
            'parent_id' => $parent?->id,
            'content' => $content,
        ], $this->hoursAgo($hoursAgo));
    }

    private function report(Listing|Comment $target, string $reporter, string $reason, ?string $description, int $hoursAgo): void
    {
        $this->persist(new Report, [
            'reporter_id' => $this->users[$reporter]->id,
            'listing_id' => $target instanceof Listing ? $target->id : null,
            'comment_id' => $target instanceof Comment ? $target->id : null,
            'reason' => $reason,
            'description' => $description,
        ], $this->hoursAgo($hoursAgo));
    }

    private function log(ModerationAction $action, Model $subject, string $reason, int $hoursAgo): void
    {
        ModerationLog::record($this->users['moderateur'], $action, $subject, $reason)
            ->forceFill(['created_at' => $this->hoursAgo($hoursAgo)])
            ->save();
    }

    private function hoursAgo(float $hours): CarbonInterface
    {
        return now()->subMinutes((int) round($hours * 60));
    }

    /**
     * Enregistre un modèle à une date passée (forceFill : les statuts et les clés ne sont pas dans $fillable).
     *
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function persist(Model $model, array $attributes, CarbonInterface $at): Model
    {
        $model->forceFill([...$attributes, 'created_at' => $at, 'updated_at' => $at])->save();

        return $model;
    }
}
