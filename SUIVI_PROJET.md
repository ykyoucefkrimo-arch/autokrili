# Autokrili — suivi du projet

Ce fichier est le point d'entrée pour reprendre le projet. Il dit où on en est,
ce qui a été décidé et pourquoi, et ce qui reste à faire.

- **Spécification** : [CAHIER_DES_CHARGES.md](CAHIER_DES_CHARGES.md)
- **Installation** : [README.md](README.md)
- **Dernière mise à jour** : 20 août 2026

---

## Avancement

| Phase | État | Contenu |
|---|---|---|
| 1 · Fondations | ✅ **Terminée** | Laravel 12, Breeze Vue/Inertia/Tailwind, schéma complet, 69 wilayas et 1541 communes |
| 2 · Comptes | ✅ **Terminée** | Inscription client et agence, modération admin, écran d'attente |
| 3 · Annonces | ✅ **Terminée** | CRUD véhicules, photos et quotas, file de modération |
| 4 · Recherche publique | 🟡 **Quasi terminée** | Accueil, recherche, fiches véhicule et agence, SEO, sitemap, pages statiques ; carte des résultats restante |
| 5 · Réservations | ✅ **Terminée** | Moteur de disponibilité, tunnel, calendrier agence, bon PDF |
| 6 · Formules | ✅ **Terminée** | Écran admin de la matrice, attribution, demandes, rétrogradation |
| 7 · Statistiques et avis | ✅ **Terminée** | Agrégats journaliers, graphiques Chart.js, avis modérés |
| 8 · Finition | 🟡 **En cours** | Canaux, rappel J-1, i18n arabe complète, cache, budget de requêtes |

**Tests : 230 verts** (`php artisan test`), plus un parcours navigateur complet
sur les phases 2 et 3.

---

## Environnement

Trois particularités de ce poste, à connaître avant toute commande :

**PHP 8.4.15 obligatoire.** Le PHP du PATH est en 8.2, et le PHP 8.3 livré avec
WAMP est un binaire de 0 octet, inutilisable. Les dépendances installées exigent
8.4 :

```powershell
$env:PATH = "D:\wamp64\bin\php\php8.4.15;" + $env:PATH
```

**MySQL forcé en InnoDB.** Le serveur WAMP est configuré sur MyISAM par défaut,
qui plafonne les index à 1000 octets *et ignore les clés étrangères sans rien
dire*. `config/database.php` force InnoDB — la correction voyage avec le projet
plutôt que de dépendre du serveur. Vérifié : 29 tables InnoDB, 32 clés
étrangères réelles.

**`APP_URL` sans sous-dossier.** Un préfixe de chemin y est interprété comme
faisant partie de la route et fait répondre 404 à toutes les pages. Pour servir
sous WAMP, créer un virtual host pointant sur `public/`.

---

## Découpage administratif — 69 wilayas, 1541 communes

Le cahier des charges parle de 58 wilayas ; la base en porte désormais **69**,
importées du fichier client `database/data/cities.json` (réforme 2025), avec
les **1541 communes** du pays et leur nom arabe.

**L'import ne reconstruit jamais les tables.** Les agences et les annonces
pointent sur des identifiants de commune : un import qui les renumérote
déplacerait en silence toutes les agences du pays. `AlgeriaDivisionsSeeder`
apparie, met à jour, puis complète.

**Les communes qui changent de wilaya sont suivies.** La réforme déplace des
communes (Barika quitte Batna, Aflou quitte Laghouat). Le seeder repointe les
références vers la commune d'accueil, puis réaligne la wilaya de l'agence ou de
l'annonce : sans cela le formulaire refuserait à une agence sa propre adresse,
puisqu'il vérifie que la commune appartient bien à la wilaya.

**Une commune référencée n'est jamais supprimée sans remplaçante.** Si le
fichier ne la connaît pas et que rien ne lui correspond, elle est conservée et
signalée en fin d'import. Perdre l'adresse d'une agence pour une table de
référence plus propre serait un mauvais échange.

**`WilayaSeeder` reste l'autorité sur les 58 wilayas historiques** : le fichier
écrit « Bejaia » et « Setif », et un slug public qui perd ses accents est une
URL qui change sous les pieds du visiteur. Il garde aussi les coordonnées des
chefs-lieux, absentes du fichier. Les onze nouvelles wilayas reçoivent leur
nom français accentué, leur nom arabe et des coordonnées approximatives,
écrits à la main dans `AlgeriaDivisionsSeeder`.

**Trois erreurs de l'ancienne liste écrite à la main ont été corrigées** au
passage : Réghaïa était rattachée à Boumerdès au lieu d'Alger, Barika à Batna
et Ouled Djellal à Biskra. Les orthographes du seeder sont maintenant alignées
sur celles du fichier — un écart y crée un doublon de la même commune.

**Les communes ne voyagent plus avec les pages.** 1541 communes livrées avec
chaque page ajoutaient environ 90 Ko au premier affichage, pour une liste dont
le visiteur ne déroule qu'une wilaya — inacceptable sous la contrainte
« mobile-first strict » du §7.2. Elles se chargent à la wilaya choisie, par
`GET /communes/{wilaya}`, mises en cache un jour côté serveur comme côté
navigateur. La charge utile de l'accueil est retombée à ~12 Ko.

**L'arabe du fichier est repris tel quel**, avec un filet : un nom arrivé en
mojibake (`Ø£Ø¯Ø±Ø§Ø±` au lieu de `أدرار`, séquelle d'un aller-retour tableur)
est réparé, mais uniquement si la conversion produit réellement des lettres
arabes — appliquée à une chaîne correcte, elle la détruirait.

### Commandes

```powershell
php artisan db:seed --class=AlgeriaDivisionsSeeder   # réimport sans rien casser
```

---

## Décisions prises

Les questions du §15 du cahier des charges ont été tranchées avec le client :

| Question | Décision |
|---|---|
| Acompte en ligne | **Non** — tout se règle à l'agence en v1 |
| Points de retrait multiples | **Portés par l'annonce** (`pickup_wilaya_id`, `pickup_commune_id`), pas de table de sites |
| Tarifs saisonniers | **Non en v1** — seulement les tarifs dégressifs par durée |
| Location avec chauffeur | **Option payante sur l'annonce** (`with_driver_available`, `driver_price_per_day`) |
| Réservation sans compte | **Compte créé automatiquement** au tunnel de réservation |

Décisions techniques prises en construisant :

**`plans.max_listings` vaut `NULL` pour l'illimité**, jamais un grand nombre :
une sentinelle finit toujours par s'afficher quelque part, ou par plafonner
quelqu'un en silence.

**La suppression de compte est réelle**, pas un archivage. La loi 18-07 accorde
un droit de suppression et une ligne masquée conserverait les données qu'elle
promet d'effacer. Les réservations survivent parce qu'elles portent leur propre
copie du nom et du téléphone du client.

**La vérification d'email ne concerne que les agences.** Elle est implémentée en
surchargeant `hasVerifiedEmail()` et non par une méthode séparée : le middleware
`verified` et l'écouteur d'inscription appellent tous deux cette méthode, un
prédicat à côté aurait été ignoré et tous les clients auraient reçu une demande
de confirmation.

**Une réservation survit à son véhicule** (`vehicle_id` passe à `NULL`) : c'est
une pièce comptable, pas une vue sur le catalogue.

**Le registre de commerce vit sur le disque `local`**, hors de tout dossier
servi par le serveur web, et transite par une route protégée par policy.

**Le back office répond 404, pas 403**, à qui n'est pas administrateur :
l'existence d'une administration n'a pas à être confirmée à un inconnu.

**Une agence approuvée reçoit toujours une formule.** Sans abonnement actif elle
retombe sur Silver : chaque contrôle de quota pose une question et doit obtenir
une réponse.

---

## Phase 1 — Fondations

**Socle** : Laravel 12.66, Breeze (Vue 3 + Inertia + Tailwind), Pest,
`spatie/laravel-permission`, `intervention/image`, `dompdf`, `debugbar`.

**Schéma** : 12 migrations, 29 tables. Utilisateurs, wilayas, communes,
formules, agences et comptes multi-utilisateurs, abonnements et demandes de
changement, véhicules, photos, règles tarifaires, blocages de disponibilité,
réservations, avis, statistiques journalières, journal d'audit.

**Données de référence** : 58 wilayas (dont les 10 créées en 2019) avec noms
arabes et coordonnées, 146 communes, 3 formules, rôles et permissions, compte
administrateur.

---

## Phase 2 — Comptes

### Ce qui existe

**Inscription client** — `/register`. Rôle `client`, téléphone au format
algérien facultatif, aucune vérification d'email.

**Inscription agence** — `/inscription-agence`. Formulaire complet, wilaya et
commune liées (la commune est vérifiée comme appartenant à la wilaya, côté
serveur comme côté navigateur), upload du registre de commerce obligatoire,
logo facultatif. Le compte part en statut `pending`. Limité à 6 tentatives par
minute : ce formulaire crée un compte et écrit deux fichiers.

**Écran d'attente** — `/agence/en-attente`. Trois états : en vérification,
rejetée avec le motif affiché, suspendue. Une agence non approuvée y est
renvoyée si elle tente d'atteindre son tableau de bord.

**Dashboard administrateur** — `/admin`. File d'attente mise en avant,
répartition par formule, dernières inscriptions.

**Gestion des agences** — `/admin/agences`. Liste filtrable (statut, wilaya,
recherche sur nom, gérant et registre de commerce), les agences en attente
remontent en premier. Approuver, rejeter, suspendre, réactiver, marquer de
confiance. Le motif est obligatoire pour rejeter et suspendre, côté serveur
comme dans la fenêtre de confirmation.

**Fiche agence** — informations légales, contact, consultation du registre de
commerce par route protégée.

### Structure du code

```
app/Services/
  AgencyRegistrationService   création compte + agence en une transaction
  AgencyModerationService     approuver / rejeter / suspendre / réactiver
  SubscriptionService         attribution des formules — point de branchement
                              d'un futur module de paiement
  AuditLogger                 journal des décisions administratives

app/Http/Middleware/
  EnsureUserIsAdmin           404 pour les non-administrateurs
  EnsureAgencyIsApproved      redirige vers l'écran d'attente ; laisse la
                              lecture seule aux agences suspendues

app/Policies/AgencyPolicy     isolation entre agences, accès au registre
app/Notifications/            inscription, approbation, rejet, suspension
```

### Comptes de démonstration

Tous avec le mot de passe `password`.

| Rôle | Email | État |
|---|---|---|
| Administrateur | `admin@autokrili.dz` | — |
| Agence Platinium | `alger.prestige.cars@demo.dz` | Approuvée, de confiance |
| Agence Gold | `oran.auto.location@demo.dz` | Approuvée |
| Agence Gold | `constantine.rent@demo.dz` | Approuvée |
| Agence Silver | `setif.drive@demo.dz` | Approuvée |
| Agence Silver | `annaba.wheels@demo.dz` | Approuvée |
| Agence | `bejaia.car.services@demo.dz` | **En attente** |
| Agence | `tlemcen.location.express@demo.dz` | **Rejetée** |

Les deux dernières existent pour que les écrans de modération aient quelque
chose à montrer sur une installation neuve.

### Ce qui a été vérifié

**20 tests Pest** sur la phase, dont : le registre de commerce n'atterrit jamais
sur le disque public, une commune d'une autre wilaya est refusée, une validation
qui échoue ne laisse ni utilisateur ni agence orphelins, une agence ne peut pas
lire le registre d'une concurrente, chaque décision est inscrite au journal
d'audit, une agence suspendue garde l'accès en lecture.

**Parcours navigateur complet** : inscription réelle avec upload, redirection
vers l'écran d'attente, tentative de forcer le tableau de bord, back office
invisible, connexion administrateur, rejet sans motif refusé, rejet avec motif,
approbation, fiche agence. Zéro erreur JavaScript.

---

## Phase 3 — Annonces

### Ce qui existe

**Mes véhicules** — `/agence/vehicules`. Grille filtrable par statut et par
marque, avec la jauge de quota en permanence à l'écran. Les annonces refusées
puis les brouillons remontent en premier : ce sont elles qui attendent une
action de l'agence.

**Formulaire d'annonce** — `/agence/vehicules/nouveau` puis `.../modifier`, en
quatre étapes : le véhicule, le retrait et les options, les tarifs, les photos.
Une étape qui porte une erreur de validation se colore en rouge dans la barre
d'étapes, sinon l'agence chercherait dans le formulaire ce que le serveur a
déjà pointé du doigt.

**Photos** — envoi multiple, choix de la couverture, suppression. Trois dérivés
WebP sont écrits à l'envoi (1600 / 800 / 240 px) : la page de recherche affiche
des dizaines de cartes à la fois, et une connexion algérienne n'est pas
l'endroit où envoyer la photo brute d'un téléphone.

**File de modération** — `/admin/annonces`. Les plus anciennes d'abord, filtres
par statut, wilaya et agence, sélection multiple pour le traitement par lot.

**Prévisualisation** — `/admin/annonces/{id}` montre la galerie, les
caractéristiques et les tarifs comme les verra le visiteur. Approuver sur un
tableau récapitulatif, c'est approuver sans avoir regardé.

### Structure du code

```
app/Services/
  ListingQuotaService        les quotas de formule posés en questions,
                             plus la phrase de refus à afficher
  VehicleService             création, édition, soumission, archivage
  VehiclePhotoService        dérivés WebP, couverture, ordre, nettoyage
  VehicleModerationService   approuver / rejeter / par lot + audit + emails

app/Http/Requests/Agency/VehicleRequest   création et édition partagent
                                          les mêmes règles
app/Policies/VehiclePolicy                cloisonnement entre agences
app/Notifications/                        VehicleApproved, VehicleRejected
```

### Décisions prises en construisant

**Une annonce occupe une place de quota sauf si elle est archivée.** Une
annonce refusée compte donc : c'est un travail que l'agence est censée corriger
et resoumettre. L'archivage est la sortie réversible, et il est toujours
disponible.

**Toute création part en brouillon.** Une agence remplit un formulaire en
plusieurs fois ; une annonce à moitié écrite n'a rien à faire dans la file de
modération.

**Deux conditions pour soumettre** : au moins une photo, au moins un tarif
journalier. Elles sont vérifiées au moment de soumettre et non dans le
formulaire, parce qu'une édition peut avoir supprimé la dernière photo.

**Modifier une annonce publiée la repasse en modération, sauf agence de
confiance** — mais elle reste visible pendant l'attente. Retirer du site une
annonce qui marche parce que son numéro de téléphone a changé punirait l'agence
d'avoir tenu sa page à jour.

**Un lot de photos est refusé en entier** s'il dépasse le quota. En accepter la
première et jeter les trois autres serait pire qu'un refus franc.

**Le message de quota est calculé côté serveur**, et il nomme la formule qui
lève réellement la limite. Proposer une formule qui accorde la même chose
serait un argument commercial, pas une information.

**Le tri « rejeté d'abord » est écrit en `CASE`, pas en `FIELD()`.** MySQL a
`FIELD()`, SQLite — la base des tests — ne l'a pas.

**Intervention Image 4.2** a renommé `read()`/`create()` en
`decodeSplFileInfo()`/`createImage()`, et l'encodage passe par
`encode(new WebpEncoder(...))`. Les exemples en ligne de la v4.0 ne compilent
plus.

### Données de démonstration

`VehicleSeeder` crée 24 annonces réparties sur les cinq agences approuvées :
12 publiées, 6 en attente de modération, 6 refusées avec motif. Les photos sont
des aplats de couleur générés — contrairement à un faux registre de commerce,
un rectangle uni ne peut pas être pris pour une photo de voiture, et sans image
la prévisualisation afficherait chaque annonce comme impubliable.

### Ce qui a été vérifié

**30 tests Pest** sur la phase, dont : le quota d'annonces bloque et
l'archivage libère une place, la formule illimitée ne bute sur rien, un tarif
hebdomadaire sans remise est refusé, une commune d'une autre wilaya est
refusée, une annonce sans photo ne se soumet pas, une agence de confiance
publie sans passer par la file, une agence ne touche pas aux annonces d'une
concurrente, une agence suspendue lit sans écrire, un lot de photos hors quota
est refusé entièrement, les trois dérivés sont écrits et effacés avec
l'annonce, la couverture se transmet à la photo suivante, un rejet sans motif
est refusé, un lot n'approuve que les annonces réellement en attente, chaque
décision est inscrite au journal d'audit.

**Parcours HTTP complet** sur les trois rôles : back office invisible aux
agences, prévisualisation admin, édition d'une annonce d'une concurrente
refusée en 403, quota Platinium sans plafond.

---

## Phase 4 — Site public (en cours)

### Ce qui existe

**Accueil** — `/`. Barre de recherche wilaya/commune, véhicules mis en avant
(Platinium uniquement), dernières annonces, catégories et wilayas cliquables
avec leurs compteurs réels. Si rien n'est publié, la page le dit au lieu
d'afficher une grille vide.

**Résultats** — `/location-voiture`, `/location-voiture/{wilaya}` et
`/location-voiture/{wilaya}/{commune}`. Filtres latéraux (catégorie, boîte,
carburant, places, prix maximum, climatisation, chauffeur), tri manuel,
pagination, fil d'Ariane.

**Fiche véhicule** — `/vehicule/{id}-{slug}`. Galerie, caractéristiques,
tarifs dégressifs avec leur équivalent journalier, conditions de location,
encart agence avec téléphone et lien WhatsApp, véhicules similaires.

### Décisions prises en construisant

**Le lieu vit dans le chemin, les filtres dans la requête.** Une wilaya et une
commune décrivent une page qu'un moteur de recherche doit indexer ; un filtre
carburant décrit un état passager de cette page.

**Le tri de la §4.2 est écrit une seule fois**, dans `PublicListingService` :
priorité wilaya Platinium, puis priorité commune Gold et Platinium, puis le
reste. Un classement commercial recopié dans trois contrôleurs finirait par
diverger dans l'un des trois.

**La rotation équitable est de l'arithmétique, pas `RAND(seed)`.** Elle doit
tourner sur SQLite comme sur MySQL, et surtout rester identique d'une page de
résultats à la suivante : un tirage réellement aléatoire ferait apparaître une
annonce deux fois et une autre jamais.

**La mention « Sponsorisé » est calculée côté serveur**, dans la carte, et non
dans la page Vue. Une annonce remontée par la formule de son agence doit le
dire quel que soit l'écran qui l'affiche.

**Le tri manuel écrase les priorités de formule** — c'est le choix de
transparence assumé au cahier des charges : qui demande le moins cher obtient
le moins cher.

**Les colonnes de formule passent par des sous-requêtes, pas par une
jointure** : une agence portant deux lignes dans `subscriptions` dupliquerait
sinon chacune de ses annonces dans les résultats.

**Le prix se filtre par `EXISTS` sur la règle journalière**, pas par `HAVING`
sur l'alias : SQLite refuse un `HAVING` sans `GROUP BY`, et c'est la base des
tests.

### Ce qui a été vérifié

**12 tests Pest**, dont : ni brouillon ni annonce en modération ou refusée
n'atteint le public, les annonces d'une agence suspendue disparaissent du
catalogue, la fiche d'une annonce non publiée répond 404 même à qui détient
l'URL, une commune étrangère à la wilaya de l'URL répond 404, le Platinium
passe devant sur sa wilaya avec la mention « Sponsorisé », le tri manuel ignore
cette priorité, et seul le Platinium occupe l'emplacement d'accueil.

### Complété ensuite

**Fiche agence publique** — `/agence-de-location/{slug}` : présentation,
horaires, conditions, carte, et tous ses véhicules en ligne. Invisible pour une
agence suspendue, en attente ou rejetée : ses annonces sont masquées, une page
qui les annoncerait encore contredirait la suspension.

**Paramètres de l'agence** — `/agence/parametres`. C'était un manque réel :
les conditions de location, la caution et l'âge minimum s'affichaient déjà au
client dans le tunnel de réservation et sur le bon PDF, mais **seul un seeder
pouvait les remplir**. L'écran couvre aussi le logo, la présentation, les
horaires des sept jours et la position sur la carte. Le registre de commerce et
le NIF y sont affichés mais non modifiables : ils ont servi à valider l'agence,
les changer sans nouvelle vérification viderait la modération de son sens.

**Carte Leaflet** sur fond OpenStreetMap, sans clé d'API (§7.1). Elle
n'apparaît sur la fiche publique **que si l'agence a posé son point** : centrer
sur le chef-lieu de la wilaya afficherait une adresse qui n'est pas la sienne.
Le composant est chargé à part par Vite — 44 Ko compressés que ne paient que
les deux pages qui l'utilisent.

**Données structurées Schema.org** — `Car` avec son offre sur la fiche
véhicule, `AutoRental` avec `PostalAddress` et `GeoCoordinates` sur la fiche
agence. `aggregateRating` n'est émis que s'il existe des avis : une note
agrégée sans avis est une étoile inventée, que Google sanctionne et que le
client découvre en cliquant.

**Sitemap XML** — `/sitemap.xml`, reconstruit chaque heure. Il ne liste que des
pages qui répondent : une wilaya sans une seule annonce publiée en est exclue,
parce qu'un sitemap qui pointe vers des pages vides apprend au robot à se
méfier du fichier entier.

**Cinq pages statiques** — à propos, CGU, confidentialité, FAQ, contact. Leur
texte vit dans `PageController` et non dans les gabarits Vue : c'est de la
prose juridique et éditoriale qu'un juriste peut avoir à amender, et la
chercher dans un template n'est pas la bonne façon.

### Recherche simplifiée, dans le style de la publicité (2026-11-11)

Demande du propriétaire : que le site suive le parcours de la publicité vidéo —
la wilaya, les dates, « Rechercher », et les voitures en liste sur le téléphone.

- **Accueil** : trois champs (wilaya, départ, retour) et un bouton pleine largeur
  sur téléphone. **La commune quitte le premier écran** : elle faisait attendre une
  seconde liste pour une précision que peu donnent d'emblée. Elle reste sur la page
  de résultats.
- **Résultats** (`Search.vue`) : la même recherche en tête, modifiable sur place ;
  le résumé « Alger · 14 nov. → 17 nov. · 4 jours », puis « Véhicules libres ».
  **Les filtres de confort sont repliés derrière un bouton sur téléphone** (onze
  champs précédaient la première voiture), avec le nombre de filtres actifs. Page
  repassée aux jetons de la charte : plus aucune classe `gray-`.
- **Carte véhicule** : nouvelle option `liste` — horizontale sur téléphone (photo
  à gauche), verticale à partir de `sm`. L'accueil garde la grille. Avec des dates,
  la carte affiche « Libre » et un bouton **« Réserver »** qui ouvre le tunnel avec
  le séjour déjà rempli. Ces deux mentions sont vraies par construction : avec des
  dates, le serveur ne renvoie que des voitures libres, et `Vehicle::visible()` ne
  montre que les agences approuvées (d'où « ✓ » devant le nom de l'agence).
- **Tunnel** (`Booking/Create.vue`) : arrivé avec des dates que le devis confirme
  libres, il **saute l'étape des dates** une seule fois et ouvre sur les
  coordonnées, avec un rappel « dates · total · Modifier ». Sans dates, ou au
  moindre doute, il reste sur l'étape 1. Repassé aux jetons de la charte ; la photo
  du récapitulatif a désormais un repli `@error` (image cassée vue à la capture).
- Cinq libellés ajoutés en français et en arabe (`Libre`, `Réserver`, `Modifier`,
  `Véhicules libres`, `Toute l’Algérie`).

Vérifié : `npm run build`, **276 tests verts** (avant le dernier correctif de
l'image, qui ne touche que le gabarit), captures à 390 et 1440 px de l'accueil, de
la liste avec et sans dates et du tunnel avec et sans dates, **aucun débordement**
à 390 px. Pas vérifié : un vrai téléphone, et l'affichage en arabe (RTL) des
nouvelles cartes.

### Ce qui reste sur la phase 4

**La carte des résultats de recherche** (§7.1, « liste + carte »). Elle est
désormais possible : les agences peuvent poser leurs coordonnées. Reste à
décider si un véhicule s'affiche à l'adresse de son agence ou à son propre
point de retrait, qui peut en différer.

**Le calendrier de disponibilité en grille** sur la fiche véhicule. Les dates
prises sont bien calculées et affichées, mais sous forme de liste dans le
tunnel de réservation, pas encore en grille mensuelle.

**L'i18n arabe** (§7.2) : les noms arabes des 69 wilayas et 1541 communes sont
en base, l'interface reste en français. Structure à monter en phase 8.

---

## Phase 5 — Réservations

### Ce qui existe

**Tunnel public** — `/vehicule/{id}/reserver`, en trois étapes : dates et
options, coordonnées, récapitulatif. Ouvert aux visiteurs : le compte client
est créé au passage et la session ouverte, sans mot de passe à choisir.

**Devis en direct** — `/vehicule/{id}/devis` renvoie le détail du calcul et la
disponibilité. Le total vient du serveur : les règles tarifaires sont
combinées par un service dont le navigateur n'a pas de copie, et un prix
calculé en JavaScript risquerait de ne pas être celui qui sera facturé.

**Espace client** — `/mes-reservations` : à venir et historique séparés,
annulation avec motif, bon de réservation PDF, appel et WhatsApp vers l'agence.

**Espace agence** — `/agence/reservations` (file triée par urgence, filtres,
export CSV), fiche détaillée avec les coordonnées du client, et les quatre
boutons du cycle : Accepter, Refuser, Départ effectué, Retour effectué.

**Calendrier** — `/agence/calendrier` : tous les véhicules sur une grille
mensuelle, réservations et blocages manuels, création et levée d'un blocage.

**Expiration automatique** — `bookings:expire`, planifiée toutes les heures.

### Décisions prises en construisant

**Une demande en attente gèle déjà les dates.** Deux clients ne doivent pas
pouvoir faire la queue sur le même créneau en s'entendant dire oui tous les
deux.

**Mais une demande en attente ne bloque pas une confirmation.** C'est la
distinction qui a demandé le plus de soin : si les `pending` bloquaient à la
confirmation, une agence ne pourrait jamais accepter dès que deux clients
visent les mêmes dates. `AvailabilityService::COMMITTED_STATUSES` — confirmée
et en cours — est ce que la confirmation vérifie ; `BLOCKING_STATUSES` — les
mêmes plus `pending` — est ce que la disponibilité publique vérifie.

**La revérification à la confirmation se fait sous `lockForUpdate`** (§6.3).
C'est ce qui sépare une plateforme d'un fichier Excel partagé : deux
confirmations simultanées, la seconde attend la première et lit ce qu'elle a
écrit.

**Le prix est le plus avantageux, pas le plus littéral.** Le calcul est une
programmation dynamique sur les règles publiées : une semaine à 28 000 est
appliquée même sur six jours si six jours coûteraient 30 000. Une agence qui
publie un tarif hebdomadaire s'engage dessus ; faire chercher au client la
combinaison la moins chère serait malhonnête.

**Le prix est gelé à la demande.** Une agence qui augmente ses tarifs le
lendemain ne change pas le prix d'une demande déjà déposée : `price_breakdown`
conserve le détail affiché au client.

**Le tampon inter-locations se compte en jours entiers.** Quatre heures de
nettoyage coûtent une journée au calendrier : la voiture ne se remet pas deux
fois le même jour.

**Un blocage manuel ne peut pas recouvrir une réservation vivante.** L'agence
doit d'abord annuler, avec un motif que le client reçoit — sinon la plateforme
masquerait une location déjà promise.

**Le motif est obligatoire dans les deux sens.** Un client qui annule sans un
mot est une agence qui planifie à l'aveugle.

**Le bon PDF est généré à la demande, jamais stocké** : il ne contient rien qui
ne soit dans la réservation, et un fichier périmé contredirait une annulation.
Il utilise **Helvetica et non DejaVu Sans** : la police embarquée pesait 850 Ko
par bon téléchargé, contre 2,8 Ko sans. Corollaire à connaître — les polices de
base de dompdf n'ont pas l'apostrophe typographique `’`, qui disparaît
silencieusement : le gabarit utilise l'apostrophe droite.

### Ce qui a été vérifié

**42 tests Pest** sur la phase. Côté moteur : chevauchement en intervalle fermé
dans les trois sens, statuts qui rendent leurs dates, tampon, blocages manuels,
tarif dégressif choisi contre le tarif journalier, prix gelé, cycle complet,
transitions absurdes refusées, **double confirmation concurrente refusée**,
expiration à 24 h, numérotation annuelle. Côté HTTP : tunnel ouvert aux
visiteurs, annonce non publiée non réservable, conditions à accepter,
cloisonnement entre agences, client qui ne peut pas s'auto-accepter, agence
suspendue en lecture seule, blocage refusé sur des dates réservées, bon PDF
réservé aux réservations confirmées et à leurs deux parties.

**Parcours HTTP complet** : demande déposée par un visiteur non connecté,
acceptée par l'agence, bon PDF téléchargé — accents et apostrophes vérifiés
dans le texte extrait du PDF.

### Ce qui reste

**L'invitation à laisser un avis 24 h après le retour** (§6.2) : le champ
`review_invited_at` existe, le job appartient à la phase 7 avec les avis.

**Le glisser-déposer sur le calendrier** (§8) : les blocages se créent
aujourd'hui par un formulaire, ce qui fait le même travail en trois clics.

---

## Phase 6 — Formules

### Ce qui existe

**Écran admin des formules** — `/admin/formules` : la matrice du §4.1 se
modifie ici (quotas, priorités, badge, statistiques, prix), avec le nombre
d'agences sur chaque formule, la file des demandes de changement et les
échéances à trente jours.

**Attribution manuelle** — l'administrateur attribue une formule avec une
échéance et une note visible par l'agence, une fois le règlement encaissé hors
plateforme (§4.3). Deux chemins :

- depuis **la fiche agence** (`/admin/agences/{id}`), bouton « Attribuer une
  formule » — sans qu'aucune demande n'ait été faite ;
- depuis **la file des demandes** (`/admin/formules`), où accepter une demande
  l'attribue et la clôt du même geste.

Le premier manquait : l'attribution n'était accessible que depuis une demande
de l'agence, si bien qu'un administrateur ne pouvait rien attribuer de sa
propre initiative — alors que c'est lui qui constate l'encaissement.

**Mon abonnement** — `/agence/abonnement` : formule en cours, échéance,
tableau comparatif et bouton « Demander ». Une seule demande à la fois.

**Commande planifiée** — `subscriptions:refresh`, chaque jour à 6 h : prévient
à sept jours, rétrograde après échéance.

### Décisions prises en construisant

**La matrice est lue en base partout, jusque dans les emails.** L'écran admin
est ce qui rend vraie la promesse du §4.1 — « jamais codées en dur ». J'avais
écrit `$silverMax = 5` dans la notification d'échéance : c'est exactement ce
que la spécification interdit, et l'email aurait menti dès la première
modification de la matrice.

**Baisser un quota agit immédiatement.** Ramener Gold de 20 à 5 annonces
archive sur-le-champ ce qui dépasse chez les agences concernées, qui reçoivent
la liste. Laisser l'écart se résorber « à la prochaine rétrogradation »
reviendrait à laisser publier au-delà de ce qui est payé.

**Rien n'est supprimé, jamais** (§4.3). Les annonces excédentaires passent en
`archived` : photos, tarifs et historique intacts. L'agence republie celles de
son choix en archivant les autres. L'email les **nomme une par une** — « certaines
de vos annonces » obligerait à deviner, et deviner mal fait republier la
mauvaise voiture.

**Les plus anciennes partent d'abord.** Le travail le plus récent de l'agence
est celui auquel elle tient ; tirer au sort serait pire que choisir mal.

**Une échéance déjà passée est refusée à l'attribution** : elle rétrograderait
l'agence dès la nuit suivante, ce qui n'est jamais ce que l'administrateur veut
dire.

**`expiry_notified_at` rend l'avertissement idempotent** : la commande tourne
tous les jours, l'agence est prévenue une fois.

**Une agence rétrogradée garde toujours un abonnement actif.** La formule
Silver est *attribuée*, pas seulement constatée : chaque contrôle de quota pose
une question et doit obtenir une réponse.

### Un défaut corrigé au passage

**`activeSubscription()` pouvait renvoyer « aucune formule ».** La relation
s'écrivait `->where('status', 'active')->latestOfMany('starts_at')` : Laravel
construit l'agrégat *sans* la contrainte, retient la ligne la plus récente tous
statuts confondus, puis filtre. Une agence dont la dernière ligne était annulée
tombait donc silencieusement sur Silver. Corrigé en passant la contrainte à
l'intérieur de l'agrégat, via `ofMany()`. Le cas ne se produisait pas avec les
données réelles — `grant()` crée toujours la nouvelle ligne à la date du jour —
mais il attendait la première reprise d'un abonnement rétroactif.

### Ce qui a été vérifié

**19 tests Pest**, dont : rétrogradation d'une formule expirée, formule sans
échéance laissée tranquille, archivage des plus anciennes d'abord, photos et
tarifs conservés, email nommant les annonces perdues, aucun email quand rien
n'est archivé, formule illimitée épargnée, avertissement à sept jours envoyé
une seule fois, matrice modifiable, baisse de quota appliquée sur-le-champ,
`max_listings` à NULL accepté, une seule demande à la fois, échéance passée
refusée, motif obligatoire au refus, agence suspendue en lecture seule.

**Parcours HTTP complet** : demande déposée par une agence Silver, Gold
attribuée par l'administrateur avec échéance et note, échéance forcée dans le
passé, `subscriptions:refresh` rétrograde en Silver ; puis quota Silver ramené
à 2 depuis l'écran admin — six annonces archivées chez trois agences, journal
d'audit à l'appui, quota et annonces restaurés ensuite.

### Ce qui reste

**Les comptes multi-utilisateurs** (`max_users`, table `agency_users`) : le
quota est dans la matrice et la table existe, mais aucun écran ne permet
d'inviter un collaborateur.

---

## Phase 7 — Statistiques et avis

### Ce qui existe

**Compteurs journaliers** — une ligne par annonce et par jour dans
`listing_stats` : vues, clics de contact, demandes. Les vues sont comptées à
l'ouverture de la fiche, les contacts au clic sur le téléphone ou WhatsApp, les
demandes à la création de la réservation.

**Statistiques agence** — `/agence/statistiques`, en 7, 30 ou 90 jours :
chiffres clés, courbe d'évolution, jours de forte demande, véhicules les plus
vus, taux de conversion, comparaison avec la wilaya. Graphiques Chart.js.

**Avis** — dépôt par le client depuis « Mes réservations », modération admin
sur `/admin/avis`, consultation et réponse publique sur `/agence/avis`,
affichage sur la fiche agence publique.

**Invitation automatique** — `reviews:invite`, toutes les heures, 24 h après le
retour du véhicule.

**Données de démonstration** — `DemoActivitySeeder` : 30 jours de compteurs,
27 réservations réparties sur les statuts, 13 avis dont quelques-uns laissés en
modération.

### Décisions prises en construisant

**Les blocs verrouillés sont calculés quand même.** La page les floute et
propose la montée en gamme (§8) ; envoyer des chiffres vides derrière le flou
vendrait la fonction avec un mensonge. Ce qui est verrouillé, c'est l'accès,
pas le calcul.

**La courbe remplit les jours creux.** Un graphique qui saute les journées sans
vue flatterait l'agence en les cachant.

**La comparaison wilaya se fait par annonce, pas par agence.** Une agence de
quarante voitures paraîtrait toujours devant une agence de quatre, ce qui ne
dit rien de la performance de l'une ou de l'autre.

**Les compteurs s'incrémentent en SQL, pas en lecture-modification-écriture.**
Deux visiteurs sur la même annonce à la même seconde ne doivent pas se perdre
une vue ; l'index unique `(vehicle_id, date)` arbitre la course à la création
de la ligne.

**Un avis est attaché à une réservation, jamais à une agence.** Seul quelqu'un
qui a réellement loué peut noter, et l'index unique sur `booking_id` empêche de
gonfler une note par répétition.

**La note n'est comptée qu'après modération**, et un avis écarté après
publication cesse aussitôt de peser : `recomputeAgencyRating()` est appelé dans
les deux sens.

**La note est stockée sur l'agence, pas calculée à la lecture.** Elle s'affiche
sur chaque carte de chaque résultat de recherche, et une note qui coûte une
jointure par ligne est une note que personne n'affiche.

**L'auteur d'un avis public est réduit au prénom et à l'initiale.** Un nom
complet n'a rien à faire sur une page publique indexée.

**L'invitation attend 24 h.** Demandé au comptoir, un client répond par
politesse ; le lendemain, il répond ce qu'il pense. `review_invited_at` rend la
commande idempotente, et un client qui a déjà répondu n'est jamais relancé.

### Un écart corrigé au passage

**`stats_level` : le code disait `full`, la base dit `premium`.** Le
`PlanSeeder` de la phase 1 écrivait `premium` pour Platinium ; j'avais écrit
`full` partout dans le service, l'écran et la validation admin. Le niveau le
plus élevé n'aurait jamais été reconnu — la comparaison wilaya serait restée
verrouillée pour un Platinium, et l'écran d'administration aurait refusé
d'enregistrer la formule. Aligné sur la valeur en base plutôt que l'inverse :
changer la donnée aurait demandé une migration pour les lignes existantes.

### Ce qui a été vérifié

**29 tests Pest**, dont : une vue comptée par jour et par annonce, clic de
contact enregistré, rien compté pour une annonce dépubliée, jours creux
remplis, conversion calculée, classement des véhicules, niveau de statistiques
tiré de la formule, comparaison wilaya réservée à Platinium, blocs verrouillés
calculés quand même, cloisonnement entre agences, période limitée aux valeurs
prévues ; côté avis : dépôt refusé avant la fin de la location, un seul avis
par réservation, avis d'autrui interdit, note comptée seulement après
publication et retirée après un écart, motif obligatoire, réponse réservée aux
formules qui l'incluent, réponse à l'avis d'une concurrente interdite, seuls
les avis approuvés publiés, note agrégée Schema.org, invitation à 24 h
idempotente.

**Parcours HTTP complet** : location menée jusqu'au retour, avis déposé par le
client, publié par l'administrateur — note de l'agence passée de 0 à 5/5 —,
réponse refusée à une agence Silver, avis visible sur la fiche publique sous
« Nadir T. » avec la note agrégée dans les données structurées.

### Ce qui reste

**Les statistiques côté administrateur** (§9) : la vue globale de la
plateforme n'existe pas encore, le tableau de bord admin se limite aux files
d'attente.

**L'export des statistiques** promis à la formule Platinium (§4.1).

---

## Phase 8 — Finition (en cours)

### Ce qui existe

**Canaux de notification configurables** — `config/notifications.php` décide,
par notification, des canaux employés. Le §10 demande de pouvoir brancher plus
tard des SMS ou WhatsApp Business : le contrat `SmsGateway`, le canal Laravel
`SmsChannel` et une implémentation de développement qui écrit dans le log sont
en place. Activer le SMS pour les demandes de réservation est **une ligne de
configuration**, pas une reprise du code.

**Rappel J-1** — `bookings:remind`, chaque jour à 17 h, aux deux parties. Il
manquait au tableau du §10.

**Échéance d'abonnement à l'administrateur** — le §10 adresse cette alerte à
l'agence *et* à l'admin ; seule l'agence la recevait.

**i18n arabe** — `lang/fr.json` et `lang/ar.json`, bascule par
`POST /langue` gardée en session, `dir="rtl"` posé par le gabarit, composable
`useTranslations` côté Vue. L'accueil et la carte véhicule sont traduits comme
preuve de bout en bout.

**Cache des données de référence** (§12) — `ReferenceDataService` met en cache
les wilayas et la matrice des formules, vidé explicitement quand l'une ou
l'autre change.

**Budget de requêtes** — cinq tests comptent les requêtes des pages les plus
chargées et échouent si un `with()` disparaît.

### Décisions prises en construisant

**Un canal SMS actif sans passerelle est ignoré.** Il enverrait dans le vide
tout en faisant croire que le client a été prévenu — pire qu'un canal éteint.

**Une notification sans `toSms()` est simplement sautée**, jamais en erreur :
activer un canal ne doit pas casser les seize notifications existantes.

**Le SMS est réservé à l'urgent** : la demande à laquelle l'agence a 24 h pour
répondre, la confirmation que le client attend, le rappel de la veille. Un SMS
se facture au segment de 160 signes ; en envoyer pour un avis publié
gaspillerait de l'argent et de l'attention.

**Le rappel J-1 ne part que pour une réservation confirmée.** Rappeler une
location que l'agence n'a pas acceptée promettrait une voiture que personne ne
s'est engagé à remettre. `reminded_at` — colonne ajoutée par migration — évite
qu'une commande horaire envoie vingt-quatre fois le même SMS.

**La langue vit en session, pas dans l'URL.** Un visiteur qui bascule en arabe
garde tous les liens qu'il a déjà, et les URLs indexables du §7.2 restent
uniques : une page, une adresse, quelle que soit la langue de lecture. Un
préfixe `/ar` reste possible plus tard sans rien déplacer.

**La clé de traduction est la phrase française.** Une page pas encore traduite
reste lisible au lieu d'afficher `home.hero.title` — c'est ce qui permet à
l'arabe de n'être que partiellement rempli en v1, comme le §7.2 l'autorise.

**Le cache des références est vidé explicitement, pas laissé expirer.** Une
modification de la matrice invisible pendant une heure ferait refaire la
manipulation à l'administrateur, croyant qu'elle n'a pas pris.

### Ce qui a été vérifié

**24 tests Pest** sur la phase : canaux lus depuis la configuration, canal SMS
ignoré sans passerelle, envoi passé à la passerelle, notification sans texte
SMS sautée, rappel J-1 aux deux parties, rappel unique, pas de rappel sans
confirmation, admin prévenu de l'échéance, wilayas et matrice mises en cache,
cache vidé au changement de quota, cache cohérent avec la base ; langue par
défaut, bascule arabe retenue, `dir` écrit dans le document, langue inconnue
refusée, langue du navigateur suivie, URLs inchangées selon la langue,
dictionnaires alignés ; et cinq budgets de requêtes.

**Bascule vérifiée dans le navigateur réel** : `locale=ar`, `dir="rtl"`,
« Rechercher » rendu « بحث ».

### L'arabe couvre désormais tout le site public

Recherche, fiche véhicule, fiche agence, tunnel de réservation, confirmation et
pages statiques : **123 clés**, alignées entre `fr.json` et `ar.json`.

**Un libellé construit côté serveur suit la langue lui aussi.** Les horaires
d'ouverture renvoient « Fermé » depuis PHP : `__()` lit les mêmes fichiers que
le navigateur, il n'y a qu'un dictionnaire.

**Deux tests gardent la couverture.** Le premier relit les appels `t('…')` du
code Vue et échoue si une clé manque à l'arabe — une clé absente retombe
silencieusement en français au milieu d'une page arabe, ce qui est une
traduction *oubliée*, pas un choix. Le second refuse l'accumulation de
traductions que plus personne n'utilise.

### Un piège corrigé au passage

**Le cache des traductions ne s'invalidait jamais.** Il était posé en
`rememberForever` sur la seule locale : les 51 clés ajoutées ce jour-là étaient
bien dans le fichier, bien vues par les tests — qui lisent le disque — et
**absentes du navigateur**, qui lit le cache. Rien ne le signalait. La clé de
cache porte maintenant la date de modification du fichier, si bien qu'un
dictionnaire mis à jour s'invalide de lui-même. Un test dépose une clé sonde
dans `fr.json` et vérifie qu'elle arrive jusqu'à la page.

### Ce qui reste sur la phase 8

**Le SMTP réel** : la configuration est documentée au README, mais aucun compte
d'envoi n'a été fourni.

**Le worker de queue** doit tourner en production (`php artisan queue:work`),
sinon aucune notification ne part.

**Les espaces agence et administration restent en français.** C'est assumé pour
la v1 : leurs utilisateurs sont professionnels et le §7.2 ne vise que le site
public.

---

## Points ouverts pour la suite

**Emails** — les notifications existent et sont en file d'attente, mais
`MAIL_MAILER=log` : elles atterrissent dans `storage/logs`. Le passage en SMTP
et la mise en forme font partie de la phase 8.

**Le `role` sur `users` double les rôles spatie.** C'est assumé : la colonne
rend les requêtes courantes lisibles et bon marché, les rôles spatie restent la
source de vérité pour les permissions. Les deux sont écrits ensemble à
l'inscription.

**Impersonation** (se connecter en tant qu'agence pour le support) est demandée
au §9 mais n'est pas encore faite — elle a plus de sens quand il y aura des
réservations à observer.

**Le réordonnancement des photos a sa route et son service** mais pas encore de
glisser-déposer : l'ordre se règle aujourd'hui en choisissant la couverture.

**La rétrogradation de formule n'archive pas encore les annonces
excédentaires** (§4.3). Le point d'accroche existe — `ListingQuotaService` sait
compter, `VehicleService::archive()` sait archiver — mais la commande planifiée
appartient à la phase 6.

**Le seeder ne dépose aucun fichier de registre de commerce.** Un faux document
que l'administrateur pourrait ouvrir et prendre pour un vrai serait pire
qu'absent. La fiche affiche alors « Aucun registre de commerce n'a été fourni ».

---

## Commandes

```powershell
$env:PATH = "D:\wamp64\bin\php\php8.4.15;" + $env:PATH
cd "D:\wamp64\www\Autokrili"

php artisan migrate:fresh --seed    # base propre + démonstration
php artisan serve                   # http://localhost:8000
npm run dev                         # assets, dans un second terminal
php artisan test                    # suite Pest
```

## 2026-10-18 — Identité visuelle : noir et ambre

Avant : la configuration Tailwind de Breeze, sans la moindre couleur. Le site
public en noir et blanc (`bg-gray-900` pour les boutons), les espaces agence et
administration en indigo — l'indigo de Breeze, que personne n'avait choisi.
Deux styles qui cohabitaient sans décision.

**Charte posée dans `tailwind.config.js`**, en noms sémantiques et français :
`encre` (le noir du favicon, décliné), `marque` (l'ambre), `creme` (le fond de
page), plus `rounded-carte` / `rounded-bouton` et trois ombres. `bg-marque`
plutôt que `bg-amber-500` : c'est ce qui permettra de changer la teinte un jour
sans relire deux cents fichiers.

**Bannière d'accueil** : photo d'une route vide dans un paysage algérien à
l'heure dorée, produite par le skill `graphiste`. 3,4 Mo à la génération,
déclinée en six fichiers — 37 Ko sur téléphone en WebP. Servie par un `<img>`
avec `srcset`, pas un `background-image` : c'est le seul moyen d'avoir des
tailles responsives.

Deux dégradés et **aucun voile uniforme** : le premier jet posait un voile à
45 % sur toute la surface, le contraste était bon mais la route disparaissait —
on avait payé une photo pour afficher du noir.

**`VehicleCard`** : une URL de photo cassée affichait l'icône d'image brisée du
navigateur avec le texte alternatif en travers de la carte. `@error` bascule
désormais sur le repli « Photo à venir » qui existait déjà pour le cas « aucune
photo ». Ajout de `min-w-0` / `shrink-0` sur la ligne de prix, pour que
`truncate` tronque au lieu d'imposer sa largeur.

### Une leçon qui a coûté trois correctifs

`chrome --headless --screenshot --window-size=390,900` **ne règle pas la
largeur de mise en page** : la page est composée plus large puis rognée. J'y ai
vu un débordement horizontal sur téléphone et corrigé trois fois de suite
l'en-tête, le titre, puis la carte. Mesure faite ensuite par le protocole
DevTools : **viewport 390, document 390, débordement nul.** Il n'y avait jamais
rien eu.

Les trois modifications ont été conservées — elles sont défendables en
elles-mêmes — mais la méthode est désormais écrite dans le skill `design-web`,
avec deux outils sans dépendance (`mesurer-debordement.mjs`, `capturer.mjs`)
qui pilotent Chrome correctement.

**À faire côté administration** : les couleurs de badge des formules sont une
colonne en base (`plans.badge_color`), pas une constante. Le violet du
Platinium jure avec la charte — proposer `Silver #9D9DA6`, `Gold #D97706`,
`Platinium #111113`.

## 2026-10-18 — Connexion Google, écrans d'authentification traduits, avis de sécurité purgés

### Connexion et inscription par compte Google

Le marché visé est grand public et mobile : choisir un mot de passe au clavier
d'un téléphone est la marche la plus haute du parcours d'inscription.
**Gratuit** tant qu'on se limite aux champs `email` et `profile`, qui ne sont
pas des portées sensibles et n'exigent donc aucune validation de Google.

**Réservé aux clients.** L'inscription d'une agence collecte un registre de
commerce et passe par la modération ; un compte créé en un clic contournerait
la vérification que la plateforme promet. Une agence peut *se connecter* par
Google, pas *se créer* ainsi.

Trois décisions de rattachement, dans cet ordre : l'identifiant Google fait foi
avant l'adresse — une adresse peut changer de propriétaire ; une adresse déjà
connue est **rattachée** plutôt que refusée, puisque Google l'a vérifiée et
qu'afficher « adresse déjà prise » à quelqu'un qui EST cette adresse n'a aucun
sens ; sinon on crée un client déjà vérifié.

`password` devient nullable : un faux mot de passe aléatoire serait une donnée
morte qui ferait croire que le compte en a un.

Les routes répondent **404** et le bouton reste masqué tant que les
identifiants ne sont pas renseignés — un bouton qui mène à une erreur de Google
est pire que son absence.

*Deux pièges attrapés par les tests* : `google_id` absent de `$fillable`,
écarté **en silence** par `create()` — le compte était créé sans lien vers
Google, et un doublon serait apparu à la connexion suivante ; et
`email_verified_at` qui n'est pas assignable en masse, volontairement, d'où
`markEmailAsVerified()`.

**Reste à faire** : créer les identifiants dans la console Google Cloud et
déclarer les deux URI de retour (local et production). Au moindre écart,
Google refuse avec `redirect_uri_mismatch` sans rien dire de plus.

### Écrans d'authentification traduits

Les six écrans étaient restés en anglais depuis Breeze — « Email »,
« Password », « Log in », « Remember me » — sur un site dont tout le reste
parle français et arabe. Tout passe par `t()`, avec les clés dans les deux
dictionnaires.

*À noter pour la prochaine fois* : les deux chaînes collées à leur balise sur
une seule ligne (`>Remember me</span`, `>Log Out</Link`) ont échappé à la
reprise automatique, et les libellés de bouton aussi. C'est le test de
couverture des traductions du projet qui les a signalés — il a fait son
travail deux fois.

### Avis de sécurité

`composer audit` signalait **5 avis sur 4 paquets**, dont un de sévérité haute
(déni de service quadratique dans `league/commonmark`). Mise à jour ciblée de
`laravel/framework`, `league/commonmark`, `symfony/http-foundation` et
`symfony/yaml` : **plus aucun avis**.

**243 tests, 1140 assertions.**

### Le séjour commence à l'accueil

Jusqu'ici l'accueil ne demandait que le lieu, et une mention sous le
formulaire renvoyait les dates à la fiche du véhicule. Conséquence : la liste
montrait des voitures déjà prises, et le visiteur ne l'apprenait qu'au bout du
tunnel. Les grands loueurs demandent les dates d'abord — ce n'est pas une
coquetterie, c'est ce qui rend réservable tout ce qui s'affiche.

Les dates traversent désormais la chaîne entière : accueil → recherche →
fiche → formulaire, qui les attendait déjà sous `start` et `end`. Rien n'est
obligatoire : sans dates, le catalogue complet répond, parce que quelqu'un qui
compare les prix n'a pas encore de dates.

**Deux décisions à ne pas défaire.**

Un séjour invalide est **ignoré en silence** — départ après le retour, date
passée, texte à la place d'une date. Ces URL viennent de liens vieillis et de
robots d'indexation ; répondre par une erreur de validation transformerait une
recherche en impasse alors que la liste complète est une réponse utile.

La disponibilité d'une **liste** se calcule en deux temps, pas en SQL. La
marge de nettoyage appartient à l'agence, et l'appliquer en requête
demanderait de l'arithmétique de dates différente sous SQLite (les tests) et
sous MySQL (la production). On ratisse donc large avec la marge la plus
grande, puis on tranche en PHP avec celle de chaque agence.

### La prise de session par le formulaire de réservation

Trouvée en lisant le tunnel, pas cherchée. **Elle était grave.**

`findOrCreateClient()` cherchait le client **par adresse e-mail**, et `store()`
connectait le visiteur au compte trouvé. Taper l'adresse de quelqu'un d'autre
dans le formulaire de réservation ouvrait donc sa session, sans mot de passe
et sans trace. La recherche ne filtrait pas sur le rôle : `admin@autokrili.dz`
y donnait accès à l'administration. Le site était en ligne.

La correction est celle que demandait le propriétaire par ailleurs : **on
compose son séjour en visiteur, on s'identifie au moment de confirmer.** Si
l'adresse a déjà un compte, la réservation est mise de côté en session,
`url.intended` pointe sur `bookings.resume`, et elle est créée telle quelle
après la connexion. `resume()` vérifie que l'adresse du compte connecté est
bien celle de la demande — sans quoi il suffirait de commencer une réservation
au nom d'un autre puis de se connecter chez soi pour se l'approprier.

Une adresse inconnue continue de créer le compte et de connecter : ce compte
vient de naître pour cette adresse, il ne donne accès à rien qui existait
avant.

**251 tests, 1237 assertions.**

### « Inscrire mon agence » paraissait mort

Signalé après la mise en ligne de la connexion Google, et c'est elle qui l'a
révélé. La route était dans le groupe `guest`, qui **reconduit tout
utilisateur connecté vers son tableau de bord**. Le bouton ne menait donc
nulle part dès qu'on était identifié — et depuis Google, on l'est souvent.

Le fond était pire que le bouton : un client connecté ne pouvait pas inscrire
son agence du tout. Il fallait se déconnecter d'abord, ce que personne ne
devine. Sur un produit dont l'acquisition repose entièrement sur les agences,
la porte était fermée à ceux qui avaient déjà un compte.

La route quitte donc `guest`, et le contrôleur écarte lui-même ceux qui ont
déjà une agence en les reposant sur leur tableau de bord. Un compte connecté
**devient** le compte de l'agence : les champs adresse et mot de passe
disparaissent du formulaire, et les règles passent à `prohibited` — imposer
une autre adresse permettrait d'inscrire une agence au nom d'un tiers tout en
en gardant le contrôle.

Promouvoir un client en agence est sans danger : le rôle ne gouverne que
l'affichage et `hasVerifiedEmail()`. Un compte Google étant déjà vérifié,
aucune boucle de vérification ne s'ouvre, et l'événement `Registered` n'est
plus émis pour rien.

**255 tests, 1258 assertions.**

### Le bouton de recherche sortait de la carte

Signalé comme « le décalage du bouton ». Ma première correction — égaliser la
hauteur à 38 px — était juste mais répondait à côté : elle a aligné les
boîtes, pas réglé ce qui se voyait.

**Ce qu'il fallait mesurer**, et que j'ai mesuré seulement au second tour :
`form.scrollWidth` 896 pour un `clientWidth` de 856. Le formulaire débordait
de 40 px, et le bouton arrivait à x=997 quand la carte s'arrête à 977 — il
mordait sur la photo.

La cause tient en une règle de la grille CSS : **une piste ne descend pas sous
le contenu minimum de son élément**. Or un `<select>` tire sa largeur
intrinsèque de son option la plus longue — le plus long nom de wilaya. Les
deux listes réclamaient 227 et 190 px, les dates 146 chacune, le bouton 139 ;
avec les gouttières, 896 px pour 856 disponibles. Le dernier élément était
poussé dehors.

`minmax(0, 1fr)` sur les listes et `min-w-0` sur leurs enveloppes autorisent
le rétrécissement ; les dates passent à une largeur fixe de 9,5 rem, au-dessus
de leur contenu minimum mesuré (146 px). Le bouton perd deux unités de marge
interne pour rendre aux listes de quoi afficher « Toutes les communes » en
entier.

*La leçon, pour la troisième fois sur ce projet* : capturer ne suffit pas, il
faut lire `scrollWidth` contre `clientWidth`. Une capture montre qu'un élément
est mal placé, pas de combien ni pourquoi.

Vérifié à 390, 640, 768, 1024, 1280 et 1536 px : débordement nul partout, page
comme formulaire.

### L'écran d'inscription des agences est resté blanc une journée

`t is not a function`. Le passage des libellés en `t()`, le matin même, avait
oublié l'import de `useTranslations` dans `RegisterAgency.vue`. Le composant
ne montait pas : page blanche, sans une seule erreur serveur, avec un HTTP 200
parfaitement trompeur.

**La page d'acquisition la plus importante du produit**, invisible, pendant
que je vérifiais des codes de statut au curl en croyant vérifier la page.

*Ce qui n'a rien vu, et pourquoi.* Les tests Inertia contrôlent les données
envoyées à la vue, pas son rendu dans un navigateur. La couverture des
traductions lit les chaînes passées à `t()` sans se demander si `t` existe.
Et `curl` rend le document HTML, qui est correct : tout se joue après, au
montage de Vue.

D'où le cinquième test du fichier de couverture : aucun composant ne peut
appeler `t()` sans importer le composable. Un test statique, trois lignes
d'expression régulière, qui aurait coûté une seconde là où le défaut a coûté
une journée de page blanche.

**La règle pour la suite** : un écran modifié se regarde dans un navigateur
avant d'être annoncé. Un 200 ne prouve rien sur une application Inertia.

**256 tests, 1259 assertions.**

### Le registre de commerce n'est plus demandé

Décision du propriétaire, le 2026-10-18. Le formulaire exigeait un numéro de
registre, un NIF et le téléversement du document : trois obstacles avant même
de savoir si la plateforme vaut la peine. Sur un produit dont toute
l'acquisition repose sur le recrutement d'agences, c'est la friction la plus
coûteuse — et le téléversement, depuis un téléphone, l'est doublement.

**Les colonnes restent.** Sept agences sont déjà inscrites avec leur registre ;
les supprimer effacerait ces informations sans retour possible. Seule
l'obligation disparaît : `trade_register_number` devient nullable, et
l'administration comme l'espace agence affichent « — » quand le champ est
vide. La route de téléchargement du document reste en place pour les dossiers
qui en ont un.

Ce qui protège les visiteurs n'était pas le document mais **la modération** :
elle est intacte, et une agence reste en attente jusqu'à l'approbation.

*Un test ajouté à la place de ceux qui n'avaient plus d'objet* : un
`trade_register_file` posté malgré tout — vieux formulaire en cache, robot —
ne doit rien écrire sur le disque. Le champ n'est plus validé, donc plus
stocké ; le vérifier évite qu'une réintroduction silencieuse passe inaperçue.

**256 tests, 1264 assertions.**

### Les comptes se modèrent aussi

Demandé le 2026-10-18. On modérait des agences et des annonces, jamais des
personnes : un client qui multiplie les fausses réservations, ou un compte
visiblement compromis, n'avait aucun frein.

`/admin/utilisateurs` liste tous les comptes — recherche sur le nom, l'adresse
ou le téléphone, filtres par rôle et par état — et chaque ligne dit ce qu'il
faut pour décider : comment la personne est entrée (mot de passe ou Google),
si son adresse est vérifiée, combien de réservations elle porte, et l'agence
qu'elle tient le cas échéant. Les comptes fermés remontent en tête, puisque
c'est la liste qu'on vient relire.

**Deux gestes, pas trois.** Suspendre et rouvrir. Pas de suppression : les
réservations portent `client_id`, et effacer un client effacerait l'historique
des agences qui l'ont servi. Pas de changement de rôle non plus — passer
quelqu'un administrateur d'un clic est un pouvoir qui se donne en base,
lentement.

**Ce qu'une suspension ferme vraiment.** Refuser la connexion ne suffit pas :
une session déjà ouverte survivrait jusqu'à l'expiration du cookie, et la
suspension ne prendrait effet que pour qui se déconnecte de lui-même. Les
sessions en base sont donc effacées, et un intergiciel global referme le
reste — « se souvenir de moi », autre pilote de session, fenêtre entre deux
requêtes. La porte Google est fermée aussi : s'y reconnecter serait la porte
de derrière de la modération.

*Le message dit pourquoi.* Un mot de passe correct suivi d'`auth.failed`
enverrait la personne réinitialiser un mot de passe qui fonctionne. Le motif
saisi par l'administrateur lui est montré, d'où le minimum de dix caractères :
« abus » n'explique rien.

**Deux comptes qu'on ne ferme pas**, et l'interface n'en affiche même pas le
bouton : le sien — se suspendre soi-même coupe sa propre session dans la
seconde — et tout autre administrateur, où à deux comptes le premier qui
clique gagne.

**268 tests, 1338 assertions.**

### L'agence approuvée qui ne pouvait pas entrer

Première inscription réelle, approuvée dans l'administration — et la
connexion tombe sur « confirmez votre adresse e-mail ». `MAIL_MAILER=file` :
le courriel portant le lien n'est jamais parti. Le compte était approuvé,
légitime, et enfermé dehors sans aucun moyen d'avancer.

C'est le blocage signalé trois fois dans la journée qui se concrétise. Une
agence doit confirmer son adresse avant d'accéder à son espace
(`User::hasVerifiedEmail()` le lui impose, pas aux clients), et le seul chemin
passait par un courriel que la production n'envoie pas.

**Déblocage immédiat** : l'adresse marquée vérifiée en base.

**Le trou comblé** : l'administration peut désormais confirmer une adresse
depuis la liste des comptes. Le libellé « Adresse non vérifiée » est devenu le
bouton qui la valide, avec une confirmation qui dit ce que le geste affirme —
*qu'on a joint l'agence par un autre moyen*.

Ce geste n'est **pas** l'équivalent du clic, et ne doit pas le devenir. Le
clic prouve que l'adresse est joignable ; ceci ne prouve que la décision d'un
humain. C'est pourquoi il reste explicite et journalisé, et non une
conséquence automatique de l'approbation : une coquille dans l'adresse ferait
disparaître en silence toutes les notifications de réservation à venir.

**La vraie correction reste à faire** : un serveur d'envoi. Tant que
`MAIL_MAILER=file`, aucune agence n'est prévenue d'une réservation, aucun
client ne reçoit son bon, et chaque inscription demande ce geste manuel.

**270 tests, 1344 assertions.**

### La messagerie, enfin

`MAIL_MAILER=file` depuis le début : rien ne partait. Vérification des
agences, bons de location, notifications de réservation — tout était écrit
dans un fichier que personne ne lit.

**Ce qui a été trouvé sur le serveur**, par l'essai plutôt que par la
documentation. Hostinger fournit `/usr/sbin/sendmail`, mais ce n'est pas
sendmail : c'est un utilitaire maison qui accepte tout message, renvoie zéro,
et **jette en silence** ce qu'il n'a pas le droit d'envoyer. Un premier essai
expédié depuis `no-reply@purple-baboon-234585.hostingersite.com` a donc été
« accepté » sans jamais arriver.

La condition est l'adresse d'expéditeur : elle doit appartenir à un domaine
qui possède une messagerie chez Hostinger. Le compte en héberge plusieurs, et
`weenbee.com` a déjà sa boîte. Deuxième essai depuis `contact@weenbee.com` :
reçu. **Aucun identifiant n'est nécessaire** — c'est d'ailleurs ainsi que
weenbee.com envoie, son `.env` n'a ni nom d'utilisateur ni mot de passe.

Production : `MAIL_MAILER=sendmail`, expéditeur `contact@weenbee.com`,
affiché « Autokrili ». Le développement reste en `file`, ce qui garde l'écran
« Emails » utile en local ; il disparaît de la production, puisqu'il n'a de
sens qu'avec ce pilote.

*Piège évité de justesse* : toutes les notifications implémentent
`ShouldQueue`. Si la production avait tourné avec une file `database`, rien ne
serait parti malgré la bonne configuration, faute de travailleur. Elle est en
`sync` — vérifié avant de basculer, pas après.

**Ce qui reste cassé, et c'est maintenant visible** : les quatre tâches
planifiées de `routes/console.php` ne tournent pas. `crontab` n'existe pas sur
cet hébergement, il faut passer par le planificateur de hPanel. Tant que ce
n'est pas fait : les demandes sans réponse n'expirent jamais et gèlent le
calendrier du véhicule, les formules ne sont ni rappelées ni rétrogradées, les
invitations à laisser un avis ne partent pas, et le rappel de la veille non
plus.

Attention avant de l'activer : la base contient encore les agences et clients
de démonstration, avec des adresses `@demo.dz`. Lancer le planificateur leur
enverrait des courriels et ferait vieillir leurs formules.

### Deux défauts du tunnel de réservation

Signalés ensemble, sans rapport entre eux.

**Le 429.** `ThrottleRequests` compose sa clé ainsi : `préfixe . signature`.
Et pour un utilisateur connecté, la signature **se réduit à son
identifiant** — ni l'URL, ni la méthode, ni le nom de la route n'y entrent.
Le troisième paramètre de `throttle` est ce préfixe ; il était absent partout.
Les quatre routes limitées du projet partageaient donc **un seul compteur par
personne** : quelques clics sur un numéro de téléphone, consommés sur une
limite de 60, fermaient la réservation dont la limite est 10.

Chaque route a maintenant son préfixe : `contact`, `reservation`,
`inscription-agence`, `photos`. Un test vérifie qu'on peut réserver après
vingt-cinq clics ailleurs, un autre que la limite propre au formulaire tient
toujours.

**Le téléphone accepté à tort.** Le serveur le validait correctement ; c'est
le formulaire qui laissait passer. Il compte trois étapes, et le passage à la
suivante ne vérifiait que le REMPLISSAGE :

```js
if (step.value === 1) return form.client_name && form.client_phone;
```

« 0555 » passait donc l'étape, et le refus n'arrivait qu'à l'envoi final —
**sur un champ devenu invisible deux étapes plus tôt**. L'envoi semblait
échouer sans raison.

Deux corrections, et la seconde compte autant que la première : le format est
désormais vérifié par le même motif que le serveur, et `onError` **ramène sur
l'étape du premier champ fautif**. Sans cela, toute erreur serveur portant sur
une étape antérieure resterait invisible — ce qui vaut pour les dates comme
pour le nom, pas seulement pour le téléphone.

**276 tests, 1384 assertions.**

## 2026-12-01 — Gestion de flotte des agences

Demande du propriétaire : un tableau de bord par agence pour gérer sa flotte,
locations comprises, avec l'entretien et l'expiration de l'assurance.

### Ce qui existe

**Ma flotte** — `/agence/flotte`. Sept chiffres (véhicules, en location,
disponibles, immobilisés, occupation sur 30 jours, locations et dépenses du
mois), les **alertes** triées du plus grave au plus proche, la liste
**Aujourd'hui** (départs et retours à traiter, retards compris, avec le relevé
du compteur et le bouton en un geste), puis le tableau des voitures : état du
jour, compteur, échéances d'assurance et de contrôle technique colorées,
prochain entretien, occupation. Sur téléphone, une carte par voiture.

**Fiche véhicule** — `/agence/flotte/{id}`. Immatriculation et compteur
modifiables, ce que la voiture a rapporté, ce qu'elle a coûté et le résultat,
ses papiers (assurance, contrôle technique, vignette, autre), ses entretiens
(vidange, pneus, freins, courroie, révision, réparation, carrosserie) avec le
prochain passage à une date **ou** à un kilométrage, et l'historique de ses
locations avec les kilomètres parcourus.

**Location au comptoir** — un client venu à l'agence ou au téléphone. Elle
passe par le même moteur de disponibilité que le site, sous verrou : on ne peut
pas louer au comptoir une voiture qu'un client du site vient de réserver, et
les dates disparaissent du site aussitôt. Prix pré-rempli au tarif journalier,
modifiable ; départ immédiat possible avec le compteur.

**Compteur au départ et au retour** — champ facultatif à côté des boutons
« Départ effectué » et « Retour effectué », sur la réservation comme dans la
liste du jour.

**Résumé sur « Mon agence »** — l'état du jour et les trois premières alertes.

### Décisions prises en construisant

**Un renouvellement est une nouvelle ligne.** Le papier en vigueur est le plus
récent de son type ; l'ancien reste comme historique (et comme dépense). Le
bouton « Renouveler » pré-remplit le type, l'assureur et la date de début.

**Les alertes sont calculées, jamais stockées.** Une alerte enregistrée
survivrait au renouvellement qui l'a rendue fausse. Seuils : 30 jours, 1 000 km.
`danger` pour ce qui est dépassé, `warning` pour ce qui approche.

**Le compteur ne recule jamais par un relevé** (`Vehicle::recordMileage`) : une
saisie plus basse est une faute de frappe et ferait réapparaître une vidange
faite. Seule la correction manuelle sur la fiche peut le baisser. Un retour plus
bas que le départ est refusé avec les deux chiffres.

**Une location au comptoir n'est pas une demande du site** (`bookings.source` =
`counter`). Elle naît confirmée, sans compte client et sans courriel : la
personne est devant le gérant. Les **statistiques** de la plateforme
l'ignorent — sinon le taux de conversion compterait des locations venues
d'annonces que personne n'a vues. Le tableau de flotte, lui, compte tout.

**Une assurance expirée n'empêche pas de louer, elle avertit.** Le formulaire
affiche l'alerte en rouge pour la voiture choisie. Bloquer serait plus sûr,
mais le renouvellement peut être fait et pas encore saisi : décision laissée au
propriétaire.

**Les dates se comparent par `whereDate` dans `FleetService`.** SQLite range
une colonne `date` sous la forme « 2026-12-01 00:00:00 », qu'une comparaison
de texte avec « 2026-12-01 » place après le jour même : une location qui
commençait aujourd'hui disparaissait du tableau dans les tests. MySQL n'est pas
concerné, mais le code doit être juste sur les deux.

**Menu agence sur une ligne.** Dix liens faisaient passer « Tableau de bord » et
« Mon agence » sur deux lignes à 1440 px : `whitespace-nowrap` sur `NavLink`,
espacement réduit.

### Données de démonstration

`DemoFleetSeeder` (appelé par `DatabaseSeeder`) : immatriculations, compteurs,
assurance, contrôle technique, vignette et vidange pour chaque voiture des
agences approuvées, avec une assurance expirée, une autre à douze jours, un
contrôle technique à quinze jours et une vidange à 600 km ; plus une location au
comptoir en cours par agence. Il ne touche qu'aux voitures sans papiers : relancé,
il ne double rien.

### Ce qui a été vérifié

**21 tests** (`FleetTest`) : cloisonnement entre agences (fiche, papiers,
location), suppression d'un papier présenté sous une autre voiture refusée,
agence suspendue en lecture seule, assurance expirée urgente et échéance proche
à prévoir, renouvellement qui éteint l'alerte, vidange au kilométrage puis
dépassée, dernier entretien de chaque type seul retenu, comptes du jour (en
location, au garage, disponibles), retour en retard, location au comptoir
confirmée sans compte ni courriel, dates bloquées sur le site, double location
refusée, départ immédiat avec compteur, statistiques du site non gonflées,
retour plus bas que le départ refusé, boutons sans kilométrage intacts, compteur
qui avance avec l'entretien sans jamais reculer, prochain kilométrage incohérent
refusé, papier sans date de début accepté, résultat d'une voiture.
**303 tests verts, 1480 assertions.**

**Dans le navigateur**, sur la base locale avec les données de démonstration :
tableau et fiche à 1440 et 390 px, aucun débordement, aucune erreur JavaScript ;
location au comptoir saisie par le formulaire (prix pré-rempli 4 × 9 500 DA,
départ immédiat) ; location du jour passée dans « Départs » puis partie avec
le compteur relevé ; retour à 25 000 km refusé (départ 26 010), retour à
26 480 km accepté, « 470 km parcourus » affiché ; avertissement d'assurance
expirée dans le formulaire.

**Pas vérifié** : un vrai téléphone, et la production (rien n'est déployé).

### Ce qui reste

- **Rappels par courriel** des échéances (J-30, J-7) : la commande s'écrit en
  une heure, mais le planificateur ne tourne toujours pas sur Hostinger.
- **Pièces jointes** (scan de l'attestation d'assurance, de la carte grise).
- **Dépenses diverses** (carburant, lavage, amendes) : seuls entretiens et
  papiers comptent aujourd'hui.
- **Bloquer la location** d'une voiture à l'assurance expirée, si le
  propriétaire le souhaite.
