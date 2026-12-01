<?php

namespace App\Services;

use App\Models\Listing;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Enregistre les photos d'annonce (RG-08) : chaque fichier envoyé est relu, réduit et réencodé en WebP.
 *
 * Réencoder plutôt que copier le fichier tel quel :
 * - supprime les métadonnées EXIF (position GPS de l'appareil photo du vendeur, modèle de téléphone…) ;
 * - neutralise un fichier piégé : on ne stocke que les pixels décodés, jamais le fichier d'origine ;
 * - allège les pages : une photo de 5 Mo devient quelques centaines de Ko.
 */
class ListingPhotoStorage
{
    private ImageManager $images;

    public function __construct()
    {
        $this->images = new ImageManager(new Driver);
    }

    /**
     * Stocke la photo et sa miniature, et renvoie le chemin de la photo (enregistré dans listing_photos.path).
     */
    public function store(UploadedFile $photo, Listing $listing): string
    {
        $config = config('marketplace.listing_photos');

        // Nom de fichier généré : le nom d'origine (choisi par l'utilisateur) n'est jamais réutilisé
        $path = "listings/{$listing->id}/".Str::uuid().'.webp';

        $image = $this->images->read($photo->getRealPath());

        // scaleDown : réduit sans jamais agrandir, en gardant les proportions de la carte
        $image->scaleDown($config['max_size'], $config['max_size']);
        $this->disk()->put($path, (string) $image->toWebp($config['quality']));

        $image->scaleDown($config['thumbnail_size'], $config['thumbnail_size']);
        $this->disk()->put(self::thumbnailPath($path), (string) $image->toWebp($config['quality']));

        return $path;
    }

    /**
     * Supprime une photo et sa miniature (retrait d'une photo, suppression d'annonce).
     */
    public function delete(string $path): void
    {
        $this->disk()->delete([$path, self::thumbnailPath($path)]);
    }

    /**
     * La miniature est rangée à côté de la photo : « abc.webp » → « abc-thumb.webp ».
     */
    public static function thumbnailPath(string $path): string
    {
        return Str::replaceLast('.webp', '-thumb.webp', $path);
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('marketplace.listing_photos.disk'));
    }
}
