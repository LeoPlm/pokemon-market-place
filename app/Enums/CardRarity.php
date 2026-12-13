<?php

namespace App\Enums;

/**
 * Rareté d'une carte du catalogue (filtre de recherche US-02).
 * Les valeurs restent en anglais : ce sont les termes des collectionneurs et de l'API.
 */
enum CardRarity: string
{
    case Common = 'Common';
    case Uncommon = 'Uncommon';
    case Rare = 'Rare';
    case RareHolo = 'Rare Holo';
    case Promo = 'Promo';

    public function label(): string
    {
        return match ($this) {
            self::Common => 'Commune',
            self::Uncommon => 'Peu commune',
            self::Rare => 'Rare',
            self::RareHolo => 'Rare holographique',
            self::Promo => 'Promo',
        };
    }

    /**
     * Normalise la rareté renvoyée par TCGdex, qui n'est pas homogène d'une extension à l'autre :
     * le Base Set écrit « Rare » pour une carte holographique, Gym Heroes « Holo Rare »,
     * et les promos sont toutes marquées « Common ».
     *
     * @param  bool  $holoOnly  la carte n'existe qu'en version holographique (variantes TCGdex)
     */
    public static function fromTcgdex(?string $rarity, bool $holoOnly, bool $isPromoSet): ?self
    {
        if ($isPromoSet) {
            return self::Promo;
        }

        return match ($rarity) {
            'Common' => self::Common,
            'Uncommon' => self::Uncommon,
            'Rare' => $holoOnly ? self::RareHolo : self::Rare,
            'Holo Rare', 'Rare Holo' => self::RareHolo,
            default => null,
        };
    }
}
