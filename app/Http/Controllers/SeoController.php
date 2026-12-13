<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Set;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Référencement : plan du site et robots.txt. Les pages privées ne sont ni listées ni indexées.
 */
class SeoController extends Controller
{
    /**
     * GET /sitemap.xml : pages publiques, extensions, cartes et annonces en vente. Gardé une heure en cache.
     */
    public function sitemap(): Response
    {
        $xml = Cache::remember('sitemap', 3600, function () {
            $urls = collect(['home', 'search', 'catalog.sets', 'how-it-works', 'faq', 'contact', 'legal.terms', 'legal.sales', 'legal.notice', 'legal.privacy'])
                ->map(fn (string $name) => ['loc' => route($name), 'lastmod' => null])
                ->concat(Set::query()->get()->map(fn (Set $set) => ['loc' => $set->url(), 'lastmod' => null]))
                ->concat(Card::query()->with('set')->get()->map(fn (Card $card) => ['loc' => $card->url(), 'lastmod' => null]))
                ->concat(Listing::query()->where('status', ListingStatus::Available)->with('card.set')->get()
                    ->map(fn (Listing $listing) => ['loc' => $listing->url(), 'lastmod' => $listing->updated_at?->toDateString()]));

            // La déclaration XML est ajoutée ici : « <? » dans une vue serait pris pour du PHP
            return '<?xml version="1.0" encoding="UTF-8"?>'."\n".view('sitemap', ['urls' => $urls])->render();
        });

        return response($xml)->header('Content-Type', 'application/xml');
    }

    /**
     * GET /robots.txt : généré plutôt que statique, pour donner l'adresse absolue du plan du site.
     */
    public function robots(): Response
    {
        $lines = ['User-agent: *', 'Disallow: /admin', 'Disallow: /settings', 'Disallow: /dashboard', 'Disallow: /messages',
            'Disallow: /panier', 'Disallow: /commandes', 'Disallow: /signaler', 'Disallow: /api/', '', 'Sitemap: '.route('sitemap')];

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain');
    }
}
