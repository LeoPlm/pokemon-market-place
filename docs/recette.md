# Recette (tâche 43)

Vérifier, sur le **site en production**, que chaque parcours du cahier des charges fonctionnel marche comme prévu, avant la soutenance.

| | |
|---|---|
| **URL** | https://pokemon-market-place.duckdns.org |
| **Version testée** | `dev` au commit `e9e5def` (mise en production du 14/12/2026) |
| **Comptes** | voir [demo.md](demo.md) : `sacha_92` (vendeur), `peter_31` (acheteur), `ondine_75`, `giovanni_06`, `moderateur`, `admin` |
| **Paiement** | carte de test Stripe `4242 4242 4242 4242`, date future, CVC quelconque |
| **Testeur / date** | à remplir |

Statut : ✅ conforme · ❌ bug (reporter dans [Anomalies](#anomalies)) · ⏸️ bloqué (dépendance manquante) · ➖ non testé

⚠️ **Prérequis encore manquants en production** (AGENT.md §12) : clés Stripe de test et SMTP. Sans eux, les tests marqués 💳 (paiement, versements, remboursements) et ✉️ (emails) sont **bloqués** : les noter ⏸️ et les refaire une fois les clés en place.

---

## A. Vérifications automatiques (faites le 14/12/2026)

Lancées avec `curl` et `openssl` depuis l'extérieur du serveur, sans compte.

| ID | Vérification | Attendu | Statut |
|---|---|---|---|
| A-01 | Pages publiques : accueil, recherche, extensions, page extension, page carte, profil vendeur, comment ça marche, FAQ, CGU, CGV, mentions légales, confidentialité, contact, connexion, inscription, mot de passe oublié | 200 | ✅ |
| A-02 | Pages privées en visiteur : `/panier`, `/mes-achats`, `/admin` | 302 vers `/login` | ✅ |
| A-03 | Page inconnue | 404 personnalisée « Page introuvable » | ✅ |
| A-04 | `http://` | 308 vers `https://` | ✅ |
| A-05 | Certificat | Let's Encrypt valide (jusqu'au 14/03/2027), renouvelé automatiquement | ✅ |
| A-06 | En-têtes de sécurité | HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Content-Security-Policy`, `Permissions-Policy` | ✅ |
| A-07 | Fichiers sensibles : `/.env`, `/.git/config`, `/composer.json`, `/vendor/…`, `/storage/logs/laravel.log`, `/phpinfo.php` | 404 | ✅ |
| A-08 | XSS : `/recherche?q=<script>alert(1)</script>` | texte échappé, script jamais exécuté | ✅ |
| A-09 | Webhook Stripe sans signature (`POST /api/webhooks/stripe`) | 400 | ✅ |
| A-10 | API : `GET /api/v1/sets`, `GET /api/v1/sets/inconnu` | 200 JSON, 404 JSON | ✅ |
| A-11 | SEO : `/sitemap.xml`, `/robots.txt` | 200 | ✅ |

---

## B. Recette manuelle

Faire chaque test sur **ordinateur**, et ceux marqués 📱 aussi sur **téléphone** (ou en vue mobile du navigateur, 360 px de large).

### B1. Visiteur (sans compte)

| ID | US / RG | Scénario | Résultat attendu | Statut | Remarque |
|---|---|---|---|---|---|
| R-01 📱 | US-01 | Accueil → « Extensions » → Set de Base → Dracaufeu | Les 8 extensions avec compteurs ; grille triée par numéro ; page carte avec ses annonces de la moins chère à la plus chère | ➖ | |
| R-02 | US-01 | Page d'une extension, cocher « En vente uniquement » | Seules les cartes avec une annonce restent ; l'adresse contient `?en-vente=1` | ➖ | |
| R-03 📱 | US-02 | Chercher « dracaufeu » puis « charizard » | Mêmes résultats (français et anglais) | ➖ | |
| R-04 📱 | US-02 | Filtrer par extension, rareté, état, édition, langue, prix ; trier par prix | Résultats mis à jour sans recharger ; filtres visibles dans l'adresse ; « Réinitialiser » vide les filtres | ➖ | |
| R-05 📱 | US-03 | Ouvrir une fiche annonce | Photos (zoom au clic), état, édition, langue, rareté, prix, port et protection acheteur, encart vendeur | ➖ | |
| R-06 | US-03 | Fiche annonce : cliquer « Voir le profil du vendeur » | Profil public : note moyenne, nombre de ventes, avis, annonces en cours | ➖ | |
| R-07 | — | Pied de page : chaque lien (Comment ça marche, FAQ, Contact, CGU, CGV, mentions légales, confidentialité) | Toutes les pages s'ouvrent, contenu en français | ➖ | |
| R-08 | US-05 | En visiteur, cliquer « Ajouter au panier » | Redirection vers la connexion | ➖ | |

### B2. Compte

| ID | US / RG | Scénario | Résultat attendu | Statut | Remarque |
|---|---|---|---|---|---|
| R-10 | US-04, RG-01 | S'inscrire avec un pseudo déjà pris, puis de 2 caractères | Refusé avec un message clair | ➖ | |
| R-11 ✉️ | US-04, RG-01 | S'inscrire, puis essayer d'acheter ou de vendre sans vérifier l'email | Bloqué ; l'email de vérification arrive ; après le clic, accès débloqué | ➖ | |
| R-12 ✉️ | US-04 | « Mot de passe oublié » | Email reçu, nouveau mot de passe accepté | ➖ | |
| R-13 | — | 6 mauvais mots de passe de suite | Connexion temporairement bloquée (limite de tentatives) | ➖ | |
| R-14 | US-27, RG-03 | Supprimer un compte qui a une commande en cours | Refusé ; possible une fois la commande terminée (compte anonymisé) | ➖ | |

### B3. Vendeur

| ID | US / RG | Scénario | Résultat attendu | Statut | Remarque |
|---|---|---|---|---|---|
| R-20 💳 | US-13, RG-02 | Nouveau compte : « Vendre une carte » | Renvoie vers l'activation du compte vendeur Stripe ; une fois activé, le formulaire d'annonce s'ouvre | ➖ | |
| R-21 📱 | US-14, RG-04 | Créer une annonce : carte via l'autocomplétion, état, édition, langue, prix, mode d'envoi, photos | Annonce publiée **immédiatement** (RG-11) et visible dans la recherche | ➖ | |
| R-22 | RG-08 | Envoyer 1 photo, puis 9, puis un PDF, puis une image de plus de 5 Mo | Chaque cas refusé avec un message clair | ➖ | |
| R-23 | RG-09 | Prix de 0,50 € puis de 10 001 € | Refusé | ➖ | |
| R-24 | RG-07 | Carte gradée PSA 9,5 | L'état est remplacé par « PSA 9,5 » sur la fiche | ➖ | |
| R-25 | US-15, RG-10 | Modifier puis retirer une annonce disponible ; la remettre en vente | Modifications visibles ; retirée = invisible du public (404) ; remise en vente OK | ➖ | |
| R-26 | RG-10 | Essayer de modifier une annonce vendue ou réservée | Impossible | ➖ | |
| R-27 | US-16, RG-21 | `sacha_92` : marquer une commande « expédiée » avec un numéro de suivi | Statut « expédiée », numéro visible côté acheteur | ➖ | |
| R-28 💳 | US-17, RG-22 | Annuler une vente avant expédition | Commande annulée, acheteur remboursé intégralement, annonces remises en vente | ➖ | |
| R-29 | US-18 | « Mes ventes » | Liste des ventes, statut, montants, solde en attente / versé | ➖ | |
| R-30 | US-19, RG-29 | Répondre à un avis, puis essayer de répondre une 2ᵉ fois | 1ʳᵉ réponse affichée ; 2ᵉ impossible | ➖ | |

### B4. Acheteur

| ID | US / RG | Scénario | Résultat attendu | Statut | Remarque |
|---|---|---|---|---|---|
| R-40 | US-05, RG-18 | Ajouter au panier sa propre annonce | Impossible | ➖ | |
| R-41 | US-05, RG-18 | Panier avec des cartes de 2 vendeurs | 2 commandes séparées, une par vendeur | ➖ | |
| R-42 | RG-14, RG-15, RG-16 | Récapitulatif d'une carte à 20,00 € en lettre suivie | Port 2,00 € ; protection 0,70 + 5 % = 1,70 € ; **total 23,70 €** | ➖ | |
| R-43 | RG-15 | Récapitulatif d'un lot à 150,00 € | Colis assuré imposé : port 6,00 € ; protection 8,20 € ; **total 164,20 €** | ➖ | |
| R-44 💳 | RG-19, RG-20 | Payer avec `4242 4242 4242 4242` | Annonce « réservée » pendant le paiement ; commande confirmée **par le webhook** (la page passe seule à « Commande confirmée ») ; annonce « vendue » | ➖ | |
| R-45 💳 | RG-19 | Lancer un paiement puis l'abandonner (annuler sur Stripe) | L'annonce redevient disponible (au plus tard après 30 min) | ➖ | |
| R-46 | — | Deux comptes paient la même annonce en même temps (deux navigateurs) | Un seul achat aboutit, pas de double vente | ➖ | |
| R-47 | US-06 | « Mes achats », détail d'une commande | Historique des statuts (timeline), montants figés, numéro de suivi | ➖ | |
| R-48 💳 | US-07, RG-24 | `peter_31` : « J'ai bien reçu ma carte » | Commande terminée ; vendeur payé (prix + port, RG-17) | ➖ | |
| R-49 | US-08, RG-25 | Ouvrir un litige (motif + photos) sur une commande expédiée | Litige ouvert ; fonds gelés ; plus de confirmation automatique | ➖ | |
| R-50 | US-09, RG-28 | Noter le vendeur (1 à 5) après une commande terminée ; réessayer | Avis visible sur le profil et les annonces ; 2ᵉ note refusée | ➖ | |
| R-51 | RG-28 | Essayer de noter avant la fin de la commande | Impossible | ➖ | |
| R-52 📱 | US-10, RG-31 | « Contacter le vendeur », échanger quelques messages | Une seule conversation par annonce ; nouveaux messages qui apparaissent sans recharger (~5 s) ; badge de non lus | ➖ | |
| R-53 | US-11, RG-30 | Commenter une annonce, supprimer son commentaire ; tester 501 caractères | Commentaire affiché puis supprimé ; 501 caractères refusés | ➖ | |
| R-54 | US-12, RG-13 | Signaler une annonce, puis la même une 2ᵉ fois | 1ᵉʳ signalement enregistré ; doublon refusé | ➖ | |
| R-55 | RG-13 | 3 comptes différents signalent la même annonce | Annonce masquée automatiquement en attendant un modérateur | ➖ | |

### B5. Modération et administration

| ID | US / RG | Scénario | Résultat attendu | Statut | Remarque |
|---|---|---|---|---|---|
| R-60 | — | Un compte acheteur ouvre `/admin` | Accès refusé (403) | ➖ | |
| R-61 | US-20 | `moderateur` : traiter les signalements de `giovanni_06` | Signalement classé ou suivi d'une sanction ; tracé dans le journal | ➖ | |
| R-62 ✉️ | US-21, RG-12 | Masquer une annonce puis un commentaire avec un motif | Contenus invisibles du public ; l'auteur est notifié du motif | ➖ | |
| R-63 💳 | US-22, RG-26 | Trancher le litige : rembourser l'acheteur, puis (sur un autre litige) verser au vendeur | Remboursement intégral (protection comprise) ou versement ; décision tracée | ➖ | |
| R-64 | US-23 | Suspendre un utilisateur, se connecter avec ce compte | Il voit ses commandes, mais ne peut plus publier, acheter, commenter ni écrire | ➖ | |
| R-65 | US-24 | `admin` : changer le rôle d'un utilisateur ; `moderateur` essaie la même chose | Admin : OK ; modérateur : refusé | ➖ | |
| R-66 | US-25 | Tableau de bord admin | Chiffres cohérents avec les données (ventes, commissions, signalements, litiges) | ➖ | |
| R-67 | US-26, RG-27 | Formulaire de contact SAV, rattaché à une commande ; le traiter côté back-office | Réclamation reçue et visible dans « SAV » | ➖ | |

### B6. Sécurité (à la main)

| ID | Scénario | Résultat attendu | Statut | Remarque |
|---|---|---|---|---|
| R-70 | Connecté en `peter_31`, ouvrir l'adresse d'une commande ou d'une conversation d'un autre membre (changer l'id dans l'URL) | 403 ou 404, jamais les données d'autrui | ➖ | |
| R-71 | Ouvrir `/annonces/{id}/modifier` d'une annonce d'un autre vendeur | Refusé | ➖ | |
| R-72 | Écrire `<script>alert(1)</script>` dans un commentaire, un message, une description d'annonce, un avis | Affiché tel quel en texte, jamais exécuté | ➖ | |
| R-73 | Modifier le prix dans le HTML du panier (outils de développement) avant de payer | Le montant payé reste celui calculé par le serveur | ➖ | |
| R-74 | Provoquer une erreur (adresse incohérente) | Page d'erreur personnalisée, aucune trace technique (`APP_DEBUG=false`) | ➖ | |

### B7. Exploitation

| ID | Scénario | Résultat attendu | Statut | Remarque |
|---|---|---|---|---|
| R-80 | Vérifier sur le serveur la sauvegarde de la nuit | Fichier du jour présent et non vide | ➖ | |
| R-81 | Restaurer une sauvegarde sur une base de test | Données récupérées | ➖ | |
| R-82 | Redémarrer le serveur | Le site revient seul (conteneurs `restart: unless-stopped`) | ➖ | |
| R-83 | Surveillance de disponibilité | Alerte reçue si le site tombe | ➖ | |
| R-84 | Disponibilité exigée | Hébergement et nom de domaine payés/valides jusqu'à **une semaine après** la soutenance | ➖ | |

---

## Anomalies

Une ligne par bug. Ouvrir une branche `fix/…` par correction (Gitflow), puis repasser le test concerné.

| N° | Test | Description (étapes, résultat obtenu) | Gravité (bloquant / majeur / mineur) | Correction (PR) | Revérifié |
|---|---|---|---|---|---|
| | | | | | |

## Bilan

À remplir en fin de recette : nombre de tests ✅ / ❌ / ⏸️, anomalies bloquantes restantes, décision « prêt pour la soutenance » oui / non.
