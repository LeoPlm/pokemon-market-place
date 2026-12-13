<?php

namespace App\Services;

use App\Models\Card;
use App\Models\Listing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Photos des annonces de démo (tâche n° 38) : recto = image officielle de la carte, verso = dos dessiné ici.
 * Elles passent par ListingPhotoStorage, comme une photo envoyée par un vendeur (WebP + miniature).
 * Sans Internet, le recto est dessiné aussi : la démo ne dépend d'aucun service extérieur.
 */
class DemoPhotos
{
    private const WIDTH = 600;

    private const HEIGHT = 825;

    /** Après un premier échec réseau, on ne retente plus : sinon chaque annonce attendrait le délai maximum. */
    private bool $online = true;

    public function __construct(private ListingPhotoStorage $storage) {}

    /**
     * @return list<string> chemins du recto et du verso
     */
    public function store(Listing $listing, Card $card): array
    {
        return [
            $this->put($listing, $this->download($card->imageUrl('high')) ?? $this->draw([$card->name, 'No. '.$card->number])),
            $this->put($listing, $this->draw(['VERSO'])),
        ];
    }

    private function put(Listing $listing, string $bytes): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($file, $bytes);

        try {
            return $this->storage->store(new UploadedFile($file, 'photo.png', test: true), $listing);
        } finally {
            unlink($file);
        }
    }

    private function download(?string $url): ?string
    {
        if ($url === null || ! $this->online) {
            return null;
        }

        try {
            $response = Http::timeout(8)->get($url);

            // Une image absente (404) ne dit rien du réseau : seule une exception coupe les suivantes
            return $response->successful() ? $response->body() : null;
        } catch (Throwable) {
            $this->online = false;

            return null;
        }
    }

    /**
     * Carte dessinée avec GD, aux couleurs du site.
     *
     * @param  list<string>  $lines
     */
    private function draw(array $lines): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $brand = (int) imagecolorallocate($image, 15, 118, 110);
        $highlight = (int) imagecolorallocate($image, 245, 158, 11);
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        [$centerX, $centerY] = [intdiv(self::WIDTH, 2), intdiv(self::HEIGHT, 2)];

        imagefill($image, 0, 0, $highlight);
        imagefilledrectangle($image, 24, 24, self::WIDTH - 25, self::HEIGHT - 25, $brand);
        imagefilledellipse($image, $centerX, $centerY, 340, 340, $white);

        foreach ($lines as $index => $line) {
            // Les polices intégrées de GD ne connaissent que l'ASCII
            $text = (string) iconv('UTF-8', 'ASCII//TRANSLIT', $line);
            imagestring($image, 5, $centerX - intdiv(strlen($text) * imagefontwidth(5), 2), $centerY - 18 + $index * 24, $text, $brand);
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
