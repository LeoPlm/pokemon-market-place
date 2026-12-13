<?php

namespace App\Actions\Listings;

use App\Models\Listing;
use App\Models\User;
use App\Services\ListingPhotoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Modifie une annonce disponible (RG-10) : ses informations, et ses photos (retraits et ajouts, RG-08).
 * La carte de référence, le vendeur et le statut ne changent jamais ici.
 */
class UpdateListing
{
    public function __construct(private ListingPhotoStorage $photoStorage) {}

    /**
     * @param  array<string, mixed>  $data  données validées du formulaire
     * @param  array<int, UploadedFile>  $newPhotos  ajoutées après les photos gardées
     * @param  list<int>  $removedPhotoIds  photos de l'annonce à supprimer
     */
    public function handle(User $seller, Listing $listing, array $data, array $newPhotos, array $removedPhotoIds): Listing
    {
        $removedPaths = DB::transaction(function () use ($seller, $listing, $data, $newPhotos, $removedPhotoIds) {
            // On relit l'annonce en base en verrouillant sa ligne (SELECT … FOR UPDATE) : un acheteur a pu
            // la réserver depuis l'ouverture du formulaire. Le verrou empêche ce changement jusqu'à la fin
            // de la transaction, et la policy est revérifiée sur l'état réel, pas sur celui de la page.
            $listing = Listing::query()->lockForUpdate()->findOrFail($listing->id);
            Gate::forUser($seller)->authorize('update', $listing);

            $listing->update([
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

            // whereIn sur les photos DE CETTE annonce : un id de photo d'une autre annonce est ignoré
            $removed = $listing->photos()->whereIn('id', $removedPhotoIds)->get();
            $listing->photos()->whereIn('id', $removed->modelKeys())->delete();

            // Renumérotation 1, 2, 3… dans l'ordre d'origine. En montant dans l'ordre, la place visée est
            // toujours libre : la contrainte unique (listing_id, position) n'est jamais violée en chemin.
            $kept = $listing->photos()->get();
            foreach ($kept->values() as $index => $photo) {
                $photo->update(['position' => $index + 1]);
            }

            foreach (array_values($newPhotos) as $index => $photo) {
                $listing->photos()->create([
                    'path' => $this->photoStorage->store($photo, $listing),
                    'position' => $kept->count() + $index + 1,
                ]);
            }

            return $removed->pluck('path')->all();
        });

        // Les fichiers ne sont effacés qu'une fois la transaction validée : si elle avait échoué,
        // les lignes des photos seraient revenues et devraient encore pointer vers des fichiers existants.
        foreach ($removedPaths as $path) {
            $this->photoStorage->delete($path);
        }

        return $listing->refresh();
    }
}
