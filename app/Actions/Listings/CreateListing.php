<?php

namespace App\Actions\Listings;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use App\Services\ListingPhotoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Publie une annonce et ses photos (RG-04 à RG-11).
 * Appelée après la validation (ListingForm) et l'autorisation (ListingPolicy::create).
 */
class CreateListing
{
    public function __construct(private ListingPhotoStorage $photoStorage) {}

    /**
     * @param  array<string, mixed>  $data  données validées du formulaire
     * @param  array<int, UploadedFile>  $photos  dans l'ordre choisi : la 1re est le recto
     */
    public function handle(User $seller, array $data, array $photos): Listing
    {
        return DB::transaction(function () use ($seller, $data, $photos) {
            $listing = new Listing([
                'card_id' => $data['card_id'],
                'is_graded' => $data['is_graded'],
                'card_condition' => $data['card_condition'],
                'grading_company' => $data['grading_company'],
                'grade' => $data['grade'],
                'edition' => $data['edition'],
                'language' => $data['language'],
                'shipping_method' => $data['shipping_method'],
                'description' => $data['description'],
                // RG-09 : le prix saisi en euros est stocké en centimes
                'price' => (int) round((float) $data['price'] * 100),
            ]);

            // Hors $fillable : fixés par le code, jamais par le formulaire
            $listing->seller()->associate($seller);
            $listing->status = ListingStatus::Available; // RG-11 : publiée dès sa création

            $listing->save();

            foreach (array_values($photos) as $index => $photo) {
                $listing->photos()->create([
                    'path' => $this->photoStorage->store($photo, $listing),
                    'position' => $index + 1,
                ]);
            }

            return $listing;
        });
    }
}
