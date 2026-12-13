<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * Entité Utilisateur du MCD : un même utilisateur peut être acheteur et vendeur.
 * HasApiTokens : jetons d'accès personnels de l'API REST v1 (Sanctum, table personal_access_tokens).
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** Domaine des adresses de comptes supprimés : « .invalid » est réservé et n'existera jamais (RFC 2606). */
    public const ANONYMIZED_DOMAIN = 'compte-supprime.invalid';

    /**
     * Valeurs par défaut d'un nouvel utilisateur, avant même son enregistrement.
     *
     * @var array<string, string>
     */
    protected $attributes = [
        'role' => 'user',
    ];

    /**
     * Champs modifiables par l'utilisateur lui-même.
     * role, suspended_at et les champs Stripe en sont exclus volontairement :
     * ils ne doivent jamais pouvoir être remplis depuis un formulaire (élévation de privilèges).
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'first_name',
        'last_name',
        'email',
        'password',
        'address',
        'postal_code',
        'city',
        'country',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'suspended_at' => 'datetime',
            'stripe_account_active' => 'boolean',
        ];
    }

    /**
     * Initiales affichées dans l'avatar (deux premières lettres du pseudo).
     */
    public function initials(): string
    {
        return Str::upper(Str::substr($this->username, 0, 2));
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * Membre de l'équipe modérateur ou admin (accès back-office)
     */
    public function isStaff(): bool
    {
        return in_array($this->role, [UserRole::Moderator, UserRole::Admin], true);
    }

    /**
     * Compte supprimé par son propriétaire, puis anonymisé (RG-03).
     */
    public function isAnonymized(): bool
    {
        return str_ends_with($this->email, '@'.self::ANONYMIZED_DOMAIN);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * Compte actif : email vérifié et non suspendu.
     * Condition commune pour acheter, publier, commenter, écrire un message ou signaler.
     */
    public function isActive(): bool
    {
        return $this->hasVerifiedEmail() && ! $this->isSuspended();
    }

    /**
     * Peut agir sur la place de marché comme acheteur ou vendeur : compte actif, et pas membre de l'équipe
     * (un modérateur ou un admin ne vend pas, n'achète pas et n'écrit pas aux vendeurs : section 4 d'AGENT.md).
     */
    public function canTrade(): bool
    {
        return $this->isActive() && ! $this->isStaff();
    }

    /**
     * Peut modérer : membre de l'équipe et non suspendu (Gate « access-backoffice » et Policies).
     */
    public function canModerate(): bool
    {
        return $this->isStaff() && ! $this->isSuspended();
    }

    /**
     * Suspend le compte. suspended_at n'est pas dans $fillable : on passe par forceFill,
     * appelé uniquement après le contrôle de la UserPolicy.
     */
    public function suspend(): void
    {
        $this->forceFill(['suspended_at' => now()])->save();
    }

    public function unsuspend(): void
    {
        $this->forceFill(['suspended_at' => null])->save();
    }

    /**
     * Charge la note moyenne et le nombre d'avis reçus (RG-29) avec les utilisateurs, sans requête par vendeur :
     * Listing::with(['seller' => fn ($seller) => $seller->withRating()]).
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithRating(Builder $query): void
    {
        $query->addSelect([
            'rating_average' => Review::query()->receivedByColumn('users.id')->selectRaw('avg(rating)'),
            'rating_count' => Review::query()->receivedByColumn('users.id')->selectRaw('count(*)'),
        ]);
    }

    /**
     * Nombre d'avis reçus comme vendeur.
     */
    public function ratingCount(): int
    {
        return (int) $this->loadRating()->getAttribute('rating_count');
    }

    /**
     * Note moyenne au dixième, à la française : « 4,8 ». Nulle sans avis (RG-29).
     */
    public function ratingLabel(): ?string
    {
        return $this->ratingCount() === 0 ? null : number_format((float) $this->getAttribute('rating_average'), 1, ',', '');
    }

    /**
     * Relit la note si elle n'a pas été chargée par withRating().
     */
    private function loadRating(): self
    {
        if (! array_key_exists('rating_count', $this->attributes)) {
            $reviews = Review::query()->receivedBy($this);
            $this->setAttribute('rating_average', (clone $reviews)->avg('rating'));
            $this->setAttribute('rating_count', $reviews->count());
            $this->syncOriginalAttributes(['rating_average', 'rating_count']);
        }

        return $this;
    }

    /**
     * Annonces publiées (« Publier »).
     *
     * @return HasMany<Listing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'seller_id');
    }

    /**
     * Commandes passées en tant qu'acheteur (« PASSER »).
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id');
    }

    /**
     * Commentaires écrits (« Ecrire »).
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Conversations ouvertes en tant qu'acheteur potentiel (« Initier »).
     *
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'buyer_id');
    }

    /**
     * Messages envoyés (« Envoyer »).
     *
     * @return HasMany<Message, $this>
     */
    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /**
     * Signalements rédigés (« Rediger »).
     *
     * @return HasMany<Report, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    /**
     * Litiges tranchés en tant que modérateur (« Trancher »).
     *
     * @return HasMany<Dispute, $this>
     */
    public function resolvedDisputes(): HasMany
    {
        return $this->hasMany(Dispute::class, 'moderator_id');
    }
}
