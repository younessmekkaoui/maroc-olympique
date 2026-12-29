# Maroc Olympique

![CI](https://github.com/younessmekkaoui/maroc-olympique/actions/workflows/ci.yml/badge.svg)

Site Drupal 11 bilingue (français / arabe) qui présente l'histoire olympique du Maroc : toutes les éditions des Jeux auxquelles le Maroc a participé, ses athlètes, ses sports, ses épreuves, ses résultats et ses médailles.

> **Projet personnel — non affilié au Comité National Olympique Marocain.**
> Ce site n'est pas un site officiel. Il est réalisé comme projet de portfolio, à partir de données publiques.

## Objectif

Montrer qu'on sait construire et étendre un vrai site Drupal :

- un modèle de contenu complet (4 types de contenu reliés entre eux) livré sous forme de configuration ;
- un **module sur mesure** (`maroc_olympique`) : migrations CSV, service de statistiques, blocs, plugin Views, commande Drush, API JSON en lecture seule, tests ;
- un **sous-thème d'Olivero** avec mise en page RTL pour l'arabe ;
- une chaîne qualité : Drupal Coding Standards, tests PHPUnit Kernel, GitHub Actions.

## Captures d'écran

_À ajouter : accueil, tableau des médailles, page d'une édition, page d'un athlète, version arabe._

## Stack

| Élément | Choix |
|---|---|
| CMS | Drupal 11 (≥ 11.2), installé avec Composer |
| PHP / BDD | PHP 8.3, MariaDB 10.11 |
| Développement local | DDEV (Docker) |
| Ligne de commande | Drush 13 |
| Données | Python 3 + pandas (script de nettoyage uniquement) |
| Modules contrib | migrate_plus, migrate_tools, migrate_source_csv, pathauto, token, metatag, admin_toolbar |
| Modules core | Views, JSON:API, Language, Content Translation, Interface Translation (locale), Config Translation |
| Graphique | Chart.js 4 (bibliothèque Drupal déclarée dans `maroc_olympique.libraries.yml`) |
| Thèmes | `maroc_olympique_theme` (sous-thème d'Olivero), Claro pour l'administration |

## Installation avec DDEV (pas à pas)

Prérequis : Docker Desktop et DDEV installés, Git, Python 3 avec pandas.

```bash
# 1. Démarrer l'environnement et installer les dépendances PHP
ddev start
ddev composer install

# 2. Installer Drupal en français, puis ajouter l'arabe
ddev drush site:install standard --locale=fr --site-name="Maroc Olympique" -y
ddev drush language:add ar

# 3. Activer le module (il installe types de contenu, champs, vues, Pathauto)
ddev drush en -y maroc_olympique config_translation metatag admin_toolbar admin_toolbar_tools

# 4. Activer le thème
ddev drush theme:install maroc_olympique_theme
ddev drush config:set system.theme default maroc_olympique_theme -y

# 5. Importer les traductions d'interface du module (fichiers .po)
ddev drush locale:check
ddev drush locale:update

# 6. Ouvrir le site (lien de connexion admin : ddev drush uli)
ddev launch
```

`ddev drush site:install` affiche un mot de passe administrateur généré : gardez-le pour vous. `ddev drush uli` donne un lien de connexion à usage unique.

## Données : script Python et migrations

### 1. Préparer les CSV

1. Téléchargez `athlete_events.csv` depuis Kaggle (« 120 years of Olympic history: athletes and results ») et placez-le dans `data/raw/`. Ce fichier n'est pas versionné (environ 40 Mo).
2. Lancez le script (sous Windows : `py` à la place de `python3`) :

```bash
pip install pandas
python3 scripts/prepare_data.py
```

Le script :

- garde les lignes `NOC == "MAR"` (Jeux d'été et d'hiver) ;
- ajoute Tokyo 2020 et Paris 2024 depuis `data/manual/2020_2024.csv`, saisi à la main d'après Wikipédia. Les lignes à vérifier ont `todo_verify=1` et une note ;
- produit `data/clean/sports.csv`, `editions.csv`, `athletes.csv` et `results.csv`, avec des identifiants stables (`1984-ete`, `K12345` pour un athlète Kaggle, `W0001` pour un athlète ajouté depuis Wikipédia) ;
- affiche un résumé (éditions, athlètes, résultats, médailles par édition) et **compare les médailles au tableau Wikipédia** (26 médailles au total de 1960 à 2024 : 8 or, 5 argent, 13 bronze). Il s'arrête avec le code 1 s'il trouve un écart.

Règles appliquées :

- **Médailles par équipe** : chaque joueur a sa ligne de résultat, mais une médaille = un triplet unique (édition, épreuve, médaille). Les 19 footballeurs de Paris 2024 donnent donc **une** médaille de bronze.
- **Aucun rang inventé** : Kaggle ne donne pas de rang aux non-médaillés, le champ reste vide.
- **Année de naissance approximative** : année des Jeux moins l'âge indiqué (± 1 an).
- Un athlète présent dans Kaggle et dans le fichier manuel (par exemple Soufiane El Bakkali) est reconnu par son nom normalisé et garde un seul identifiant.

Tests du script : `python3 -m unittest discover -s scripts -p "test_*.py" -v`

### 2. Importer dans Drupal

```bash
ddev drush migrate:status --tag=maroc_olympique
ddev drush migrate:import --tag=maroc_olympique        # premier import
ddev drush migrate:import --tag=maroc_olympique --update   # ré-import après modification des CSV
ddev drush migrate:rollback --tag=maroc_olympique      # tout annuler
ddev drush mo:stats                                     # vérifier les chiffres
```

Ordre des migrations (géré par `migration_dependencies`) : `mo_sport` → `mo_sport_ar` → `mo_edition` → `mo_edition_ar` → `mo_athlete` → `mo_result`.

### 3. Exporter la configuration

```bash
ddev drush config:export -y
git add config/sync && git commit -m "Export de la configuration"
```

## Architecture du module

```
web/modules/custom/maroc_olympique/
├── maroc_olympique.info.yml        Dépendances + traductions .po locales
├── maroc_olympique.services.yml    Services (stats, installation, route JSON:API)
├── maroc_olympique.libraries.yml   Chart.js (CDN, version fixée) + scripts
├── maroc_olympique.routing.yml     /accueil, /sources, page de réglages
├── maroc_olympique.links.menu.yml  Menu principal
├── maroc_olympique.install         hook_install() : page d'accueil, arabe, JSON:API
├── config/install/                 Types de contenu, champs, affichages, Pathauto,
│   └── language/ar/                vues, réglages + traductions arabes de la config
├── config/schema/                  Schéma de maroc_olympique.settings
├── migrations/                     6 migrations CSV (migrate_source_csv)
├── src/
│   ├── StatsService.php            Calcul des statistiques (mis en cache)
│   ├── SiteSetup.php               Réglages appliqués à l'installation
│   ├── Hook/MarocOlympiqueHooks.php  Hooks en classe (#[Hook], Drupal 11.2+)
│   ├── Controller/PageController.php Accueil et page Sources
│   ├── Form/SettingsForm.php       Date du compte à rebours (config)
│   ├── Plugin/Block/               KeyStatsBlock, MedalsChartBlock, La2028CountdownBlock
│   ├── Plugin/views/field/SportStat.php  Champ Views calculé (athlètes / médailles par sport)
│   ├── Routing/JsonApiRouteSubscriber.php  Limite JSON:API aux 4 types olympiques
│   └── Drush/Commands/MarocOlympiqueCommands.php  drush mo:stats
├── templates/                      Twig des blocs
├── js/                             Graphique Chart.js, compte à rebours
├── translations/fr.po, ar.po       Traductions des chaînes d'interface
└── tests/src/Kernel/StatsServiceTest.php
```

### Modèle de contenu

| Type | Champs | Traduisible |
|---|---|---|
| Édition (`edition`) | année, saison (Été/Hiver), ville hôte, pays, nombre d'athlètes marocains, résumé | titre, ville, pays, résumé |
| Sport (`sport`) | nom anglais (source), description | titre, description |
| Athlète (`athlete`) | sexe, année de naissance, sports (réf. multiple), éditions (réf. multiple), médaillé (oui/non), biographie | biographie (les noms restent tels quels) |
| Résultat (`result`) | athlète, édition, sport (réf.), épreuve, rang, médaille (Or/Argent/Bronze, vide = pas de médaille) | non |
| Article (core) | pages d'actualité, par exemple « Cap sur Los Angeles 2028 » | oui |

`field_editions` et `field_medalist` sur l'athlète sont calculés par le script : ils évitent des jointures complexes dans la vue Athlètes (filtres « édition » et « médaillés uniquement »).

Alias d'URL (Pathauto) : `/jeux/1984-ete`, `/athletes/[nom]`, `/sports/[nom]`, avec un préfixe par langue (`/fr/...`, `/ar/...`).

### Points clés à expliquer

- **Configuration as code** : tout le modèle de contenu, les vues et les motifs Pathauto sont des fichiers YAML dans `config/install`. Activer le module les crée ; `drush cex` les exporte ensuite dans `config/sync`.
- **Service + injection de dépendances** : `StatsService` reçoit `entity_type.manager` et un cache ; les blocs, le plugin Views et la commande Drush le reçoivent à leur tour par `create()`.
- **Requêtes d'agrégation** : les médailles sont groupées par édition, épreuve et médaille. C'est là qu'une médaille d'équipe devient une seule médaille.
- **Cache** : les statistiques et les blocs portent le tag `node_list`. Drupal l'invalide à chaque création, modification ou suppression de nœud : les blocs se mettent à jour d'eux-mêmes. Le compte à rebours dépend du tag `config:maroc_olympique.settings` et d'un `max-age` d'une heure.
- **Traduction** : les chaînes du code sont en anglais (convention Drupal) et passent par `t()` ; `fr.po` et `ar.po` les traduisent. La configuration (vues, libellés de champs) est traduite par Config Translation (`config/install/language/ar`). Le contenu est traduit par Content Translation (migrations `*_ar`).
- **RTL** : Olivero gère déjà `dir="rtl"` ; le CSS du sous-thème n'utilise que des propriétés logiques (`margin-inline-start`, `border-inline-start`, `text-align: start`), donc il s'inverse tout seul en arabe.

## Pages

| Page | URL | Construction |
|---|---|---|
| Accueil | `/accueil` (page d'accueil du site) | Contrôleur : intro, Chiffres clés, compte à rebours LA 2028, graphique, derniers Jeux |
| Tableau des médailles | `/tableau-des-medailles` | Vue `mo_medals` : tri par année, Jeux, athlète, épreuve, médaille ; filtres édition, sport, type de médaille |
| Les Jeux | `/jeux` | Vue `mo_editions` ; chaque édition affiche ses résultats (vue `mo_results`, affichage intégré) |
| Athlètes | `/athletes` | Vue `mo_athletes` : recherche par nom, filtres sport, sexe, édition, médaillés uniquement |
| Sports | `/sports` | Vue `mo_sports` avec deux champs calculés (athlètes, médailles) |
| Sources et mentions | `/sources` | Contrôleur : sources, licences, limites des données, avertissement |

## API JSON:API (lecture seule)

JSON:API est en mode lecture seule (`read_only: true`) et n'expose que les types `edition`, `sport`, `athlete` et `result` (les autres ressources renvoient 403). Ces données pourraient alimenter une application React Native.

```bash
BASE=https://maroc-olympique.ddev.site

# 1. Toutes les éditions, de la plus récente à la plus ancienne
curl "$BASE/jsonapi/node/edition?sort=-field_year&fields[node--edition]=title,field_year,field_season,field_host_city,field_athletes_count"

# 2. Toutes les médailles d'une édition (ici Paris 2024), avec l'athlète et le sport
curl -g "$BASE/jsonapi/node/result?filter[field_edition.field_year]=2024&filter[medaille][condition][path]=field_medal&filter[medaille][condition][operator]=IS%20NOT%20NULL&include=field_athlete,field_sport"

# 3. Les athlètes d'un sport, par ordre alphabétique
curl -g "$BASE/jsonapi/node/athlete?filter[field_sports.title]=Boxe&sort=title"

# 4. Tous les résultats d'un athlète, avec l'édition
curl -g "$BASE/jsonapi/node/result?filter[field_athlete.title]=Soufiane%20El%20Bakkali&include=field_edition&sort=field_edition.field_year"

# 5. Les mêmes données en arabe : préfixe de langue
curl "$BASE/ar/jsonapi/node/sport?sort=title"
```

## Qualité

```bash
ddev exec vendor/bin/phpcs                       # Drupal + DrupalPractice (voir phpcs.xml.dist)
ddev exec "SIMPLETEST_DB=sqlite://localhost//tmp/t.sqlite vendor/bin/phpunit -c web/core/phpunit.xml.dist web/modules/custom/maroc_olympique/tests"
```

- Les tests Kernel de `StatsService` vérifient notamment qu'**une médaille d'or par équipe compte pour une seule médaille**, l'ordre « meilleurs Jeux », le comptage par sport et l'invalidation du cache.
- `.github/workflows/ci.yml` lance phpcs, PHPUnit et les tests du script Python à chaque push.
- Aucun secret dans le dépôt : `settings.php` est versionné mais lit les identifiants dans `settings.ddev.php` (DDEV) ou `settings.local.php` (serveur), tous deux ignorés par Git, comme `.env`.
- Accessibilité : titres hiérarchisés, focus clavier visible, contrastes AA (rouge #c1272d : 5,6:1 ; vert #006233 : 7,6:1), graphique doublé d'un tableau de données. À vérifier avec Lighthouse (objectif : 90+ en accessibilité).

## Limites connues

- Les noms d'épreuves (« Athletics Men's 800 metres ») restent en anglais, comme dans Kaggle ; les traduire demanderait une table de correspondance.
- En arabe, la colonne « Sports » de la liste des athlètes affiche le nom français du sport : Drupal affiche une entité référencée dans la langue de l'entité qui la référence, et les athlètes n'ont pas de traduction arabe.
- Jeux d'hiver 2018, 2022 et 2026 : absents des sources (Kaggle s'arrête en 2016), sans médaille en jeu.
- Tokyo 2020 et Paris 2024 sont saisis à la main : les lignes marquées `todo_verify=1` doivent être vérifiées (effectif du football de Paris 2024 : 19 noms pour 18 places, etc.).

## Sources

- **Kaggle** — Randi H. Griffin, [120 years of Olympic history: athletes and results](https://www.kaggle.com/datasets/heesoo37/120-years-of-olympic-history-athletes-and-results), licence CC0 1.0. Données 1896–2016.
- **Wikipédia** — [Morocco at the 2020 Summer Olympics](https://en.wikipedia.org/wiki/Morocco_at_the_2020_Summer_Olympics), [Morocco at the 2024 Summer Olympics](https://en.wikipedia.org/wiki/Morocco_at_the_2024_Summer_Olympics), [Morocco at the Olympics](https://en.wikipedia.org/wiki/Morocco_at_the_Olympics). Texte sous licence [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/), crédit : contributeurs de Wikipédia.
- **Date des Jeux de Los Angeles 2028** : cérémonie d'ouverture le 14 juillet 2028 (annonce LA28 / CIO), stockée dans la configuration `maroc_olympique.settings`.
- **Images** : aucune.

## Avertissement

Projet personnel — non affilié au Comité National Olympique Marocain. Le nom et le logo du CNOM ne sont utilisés nulle part sur le site.
