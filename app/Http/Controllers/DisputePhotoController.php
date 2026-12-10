<?php

namespace App\Http\Controllers;

use App\Models\Dispute;
use App\Models\DisputePhoto;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sert une photo de litige : elles sont sur le disque privé, et seuls l'acheteur, le vendeur et l'équipe
 * peuvent les voir (DisputePolicy::view). Une adresse devinée ne suffit pas.
 */
class DisputePhotoController extends Controller
{
    public function __invoke(Dispute $dispute, DisputePhoto $photo): StreamedResponse
    {
        Gate::authorize('view', $dispute);
        abort_unless($photo->dispute_id === $dispute->id, 404);

        return Storage::disk('local')->response($photo->path);
    }
}
