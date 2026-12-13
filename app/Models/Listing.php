<?php

namespace App\Models;

use App\Enums\CardCondition;
use App\Enums\Edition;
use App\Enums\GradingCompany;
use App\Enums\Language;
use App\Enums\ListingStatus;
use App\Enums\ShippingMethod;
use App\Exceptions\InvalidListingTransition;
use App\Support\Money;
use Database\Factories\ListingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Entité Annonce du MCD : un exemplaire physique mis en vente (table listings).
 */
class Listing extends Model
{
    /** @use HasFactory<ListingFactory> */
    use HasFactory;

    /**
     * seller_id, order_id et status sont exclus : ils sont fixés par le code métier
     * (vendeur connecté, achat, machine à états), jamais par un formulaire.
     *
     * @var list<string>
     */
    protected $fillable = [
        'card_id',
        'description',
        'price',
        'card_condition',
        'edition',
        'language',
        'is_graded',
        'grading_company',
        'grade',
        'shipping_method',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'card_condition' => CardCondition::class,
            'edition' => Edition::class,
            'language' => Language::class,
            'is_graded' => 'boolean',
            'grading_company' => GradingCompany::class,
            'grade' => 'decimal:1',
            'shipping_method' => ShippingMethod::class,
            'status' => ListingStatus::class,
        ];
    }

    /**
     * Prix affiché à la française : 1999 centimes → « 19,99 € ».
     */
    public function formattedPrice(): string
    {
        return Money::format($this->price);
    }

    /**
     * Partie lisible de l'adresse : « dracaufeu-set-de-base-4 ». Seul l'id sert à retrouver l'annonce :
     * le slug n'est là que pour les humains et les moteurs de recherche.
     */
    public function slug(): string
    {
        return Str::slug($this->card->title());
    }

    /**
     * Adresse publique de la fiche annonce : /annonces/12-dracaufeu-set-de-base-4.
     */
    public function url(): string
    {
        return route('listings.show', ['listing' => $this->id, 'slug' => $this->slug()]);
    }

    /**
     * L'état affiché de l'exemplaire : la note remplace l'état pour une carte gradée (RG-07).
     * « Très bon état », ou « PSA 9 », « BGS 9,5 ».
     */
    public function conditionLabel(): string
    {
        if (! $this->is_graded) {
            return $this->card_condition?->label() ?? '';
        }

        // « 9.0 » → « 9 », « 9.5 » → « 9,5 ». number_format garantit le point décimal avant de retirer
        // les zéros de fin : sans lui, rtrim transformerait une note « 10 » en « 1 ».
        $grade = str_replace('.', ',', rtrim(rtrim(number_format((float) $this->grade, 1, '.', ''), '0'), '.'));

        return trim($this->grading_company?->label().' '.$grade);
    }

    /**
     * Vendeur (« Publier »).
     *
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * Seule porte d'entrée pour changer le statut d'une annonce (machine à états).
     *
     * @throws InvalidListingTransition
     */
    public function transitionTo(ListingStatus $status): void
    {
        $from = $this->status;

        if (! $from->canTransitionTo($status)) {
            throw InvalidListingTransition::between($from, $status);
        }

        // Mise à jour conditionnelle : « passe à $status SEULEMENT SI le statut en base est encore $from ».
        // Si quelqu'un l'a changé entre-temps (un acheteur vient de réserver), aucune ligne n'est modifiée
        $updated = static::query()
            ->whereKey($this->id)
            ->where('status', $from->value)
            ->update(['status' => $status->value]);

        if ($updated === 0) {
            throw InvalidListingTransition::between($from, $status);
        }

        // On aligne l'objet PHP sur la base, sans toucher à ses autres attributs
        $this->status = $status;
        $this->syncOriginalAttribute('status');
    }

    /**
     * Carte de référence du catalogue (« Vendre »).
     *
     * @return BelongsTo<Card, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /**
     * Commande qui a acheté l'annonce, nulle tant qu'elle n'est pas vendue (« DONNER LIEU »).
     *
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Paiement en cours qui réserve l'annonce, nul quand elle n'est pas réservée (« Réserver », RG-19).
     *
     * @return BelongsTo<Checkout, $this>
     */
    public function checkout(): BelongsTo
    {
        return $this->belongsTo(Checkout::class);
    }

    /**
     * Photos, de 2 à 8, triées par position (« Illustrer »).
     *
     * @return HasMany<ListingPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ListingPhoto::class)->orderBy('position');
    }

    /**
     * Commentaires publics (« Recevoir »).
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Conversations privées ouvertes sur l'annonce (« OUVRIR »).
     *
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * Signalements visant l'annonce (« Viser »).
     *
     * @return HasMany<Report, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }
}
