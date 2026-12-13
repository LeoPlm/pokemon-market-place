<?php

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DisputePhotoController;
use App\Http\Controllers\SellerOnboardingController;
use App\Http\Controllers\SeoController;
use App\Models\Listing;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Volt::route('/', 'home')->name('home');

// Référencement (tâche n° 48)
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');

// Pages d'information et pages légales (tâche n° 35), liées dans le footer
Route::view('comment-ca-marche', 'pages.how-it-works')->name('how-it-works');
Route::view('faq', 'pages.faq')->name('faq');
Route::view('cgu', 'pages.terms')->name('legal.terms');
Route::view('cgv', 'pages.sales')->name('legal.sales');
Route::view('mentions-legales', 'pages.notice')->name('legal.notice');
Route::view('confidentialite', 'pages.privacy')->name('legal.privacy');

// Profil public d'un vendeur (tâche n° 14) : /membres/sacha_92
Volt::route('membres/{user:username}', 'users.show')->name('users.show');

// Recherche d'annonces : publique, visiteurs compris (US-02). Les filtres sont dans l'URL (?q=…&etats[]=…).
Volt::route('recherche', 'listings.search')->name('search');

// Fiche annonce : publique (US-03). /annonces/12-dracaufeu-set-de-base-4 : l'id retrouve l'annonce, le slug
// est lisible. Les contraintes (chiffres pour l'id) évitent toute confusion avec /annonces/creer.
Volt::route('annonces/{listing}-{slug}', 'listings.show')
    ->where(['listing' => '[0-9]+', 'slug' => '[a-z0-9-]+'])
    ->name('listings.show');

// Contact et SAV (RG-27, US-26) : ouvert à tous, visiteurs compris (lien « Contact SAV » du footer)
Volt::route('contact', 'support.contact')->name('contact');

// Catalogue de référence : publics, visiteurs compris (US-01).
// /extensions → /extensions/base-set → /extensions/base-set/dracaufeu-4 : le slug retrouve l'extension,
// le numéro en fin d'adresse retrouve la carte (unique dans l'extension), le nom n'est là que pour la lisibilité.
Volt::route('extensions', 'catalog.sets')->name('catalog.sets');
Volt::route('extensions/{set}', 'catalog.set')->name('catalog.set');
Volt::route('extensions/{set}/{slug}', 'catalog.card')
    ->where('slug', '[a-z0-9-]*[0-9]+')
    ->name('catalog.card');

Volt::route('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    // Détail d'une commande (tâche n° 23) : acheteur, vendeur ou équipe (OrderPolicy::view, contrôlé dans mount()).
    // Sans « verified » : l'équipe et un compte suspendu doivent pouvoir suivre une commande en cours.
    Volt::route('commandes/{order}', 'orders.show')->name('orders.show');

    // Litiges (tâche n° 33, RG-25, RG-26) : ouverture par l'acheteur, détail pour l'acheteur, le vendeur et
    // l'équipe (DisputePolicy, contrôlée dans mount()). Les photos sont privées : servies après contrôle.
    Volt::route('commandes/{order}/litige', 'disputes.create')->name('disputes.create');
    Volt::route('litiges/{dispute}', 'disputes.show')->name('disputes.show');
    Route::get('litiges/{dispute}/photos/{photo}', DisputePhotoController::class)->name('disputes.photo');

    // Notifications du site (tâche n° 34) : seulement celles de l'utilisateur connecté
    Volt::route('notifications', 'notifications.index')->name('notifications.index');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

// Vendre une carte : email vérifié (RG-01) et droit de publier (ListingPolicy::create : RG-02)
Volt::route('annonces/creer', 'listings.create')
    ->middleware(['auth', 'verified', 'can:create,'.Listing::class])
    ->name('listings.create');

Route::middleware(['auth', 'verified'])->group(function () {
    // Mes annonces : la page ne montre que les annonces du vendeur connecté, chaque action passe par la policy
    Volt::route('mes-annonces', 'listings.mine')->name('listings.mine');

    // Modifier : son annonce, tant qu'elle est disponible (RG-10). Le contrôle ListingPolicy::update est
    // dans mount() du composant : avec Volt::route, l'annonce n'est chargée qu'à ce moment-là. Un middleware
    // can:update,listing recevrait encore l'id brut (« 12 ») au lieu de l'annonce, et refuserait tout.
    Volt::route('annonces/{listing}/modifier', 'listings.edit')->name('listings.edit');

    // Compte vendeur Stripe Connect (RG-02, tâche n° 20) : page d'activation, puis les deux adresses
    // où Stripe renvoie le vendeur après son inscription (return_url) ou quand le lien a expiré (refresh_url)
    // Panier et paiement (tâche n° 21, US-05) : email vérifié pour acheter (RG-01).
    // Le panier est en session ; chaque groupe de cartes d'un même vendeur se paie séparément (RG-18).
    Volt::route('panier', 'cart.show')->name('cart');
    // Retours de la page de paiement Stripe : success_url (suivi du paiement) et cancel_url (annulation)
    Volt::route('paiements/{checkout}', 'checkout.show')->name('checkout.success');
    Route::get('paiements/{checkout}/annulation', [CheckoutController::class, 'cancel'])->name('checkout.cancel');

    // Commandes (tâche n° 23) : mes achats et mes ventes. Un compte suspendu y garde accès (il reste vérifié).
    Volt::route('mes-achats', 'orders.purchases')->name('orders.purchases');
    Volt::route('mes-ventes', 'orders.sales')->name('orders.sales');

    // Signalements (tâche n° 32, RG-13) : droit contrôlé dans mount() (ReportPolicy::create)
    Volt::route('signaler/annonce/{listing}', 'reports.create')->name('reports.create');
    Volt::route('signaler/commentaire/{comment}', 'reports.create')->name('reports.comment');

    // Messagerie privée (tâche n° 28, RG-31) : email vérifié pour écrire (RG-01), contrôles dans le composant.
    // « Contacter le vendeur » (conversations.start) n'écrit rien en base : la conversation naît au premier message.
    Volt::route('messages/annonce/{listing}', 'messages.index')->name('conversations.start');
    Volt::route('messages/{conversation?}', 'messages.index')->where('conversation', '[0-9]+')->name('messages.index');

    Volt::route('settings/seller', 'settings.seller')->name('settings.seller');
    Route::get('settings/seller/return', [SellerOnboardingController::class, 'returned'])->name('seller.onboarding.return');
    Route::get('settings/seller/refresh', [SellerOnboardingController::class, 'refresh'])->name('seller.onboarding.refresh');
});

// Back-office de modération (tâche n° 31) : réservé à l'équipe non suspendue (Gate « access-backoffice »).
// Chaque action repasse en plus par la Policy de l'élément visé.
Route::middleware(['auth', 'can:access-backoffice'])->prefix('admin')->name('backoffice.')->group(function () {
    Volt::route('/', 'backoffice.dashboard')->name('dashboard');
    Volt::route('signalements', 'backoffice.reports')->name('reports');
    Volt::route('contenus-masques', 'backoffice.hidden')->name('hidden');
    Volt::route('utilisateurs', 'backoffice.users')->name('users');
    Volt::route('journal', 'backoffice.logs')->name('logs');
    Volt::route('litiges', 'backoffice.disputes')->name('disputes');
    Volt::route('sav', 'backoffice.support')->name('support');
});

require __DIR__.'/auth.php';
