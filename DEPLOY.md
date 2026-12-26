# Mise en ligne sur un hébergement PHP / MySQL classique

Aucun hébergeur n'est imposé. Voici ce que l'hébergement doit proposer, puis les étapes.

## Ce que l'hébergeur doit supporter

- **PHP 8.3** avec les extensions : `pdo_mysql`, `gd`, `mbstring`, `xml`, `curl`, `zip`, `intl`, `opcache` ; `memory_limit` d'au moins 256 Mo.
- **MySQL 8.0+** ou **MariaDB 10.6+** (base en `utf8mb4`).
- **Apache avec `mod_rewrite`** (Drupal fournit le `.htaccess`) ou Nginx configuré pour Drupal.
- La possibilité de faire pointer le domaine (« document root ») vers le dossier **`web/`**, pas vers la racine du projet.
- **Accès SSH avec Composer et Git** (le plus simple). Sans SSH, il faut lancer `composer install --no-dev` en local et envoyer aussi le dossier `vendor/`.
- **HTTPS** (certificat Let's Encrypt ou équivalent) et une tâche **cron**.

## Première mise en ligne

1. **Code**
   ```bash
   git clone <url-du-depot> maroc-olympique && cd maroc-olympique
   composer install --no-dev --optimize-autoloader
   ```

2. **`web/sites/default/settings.local.php`** (jamais versionné), à créer sur le serveur :
   ```php
   <?php
   $databases['default']['default'] = [
     'driver' => 'mysql',
     'host' => 'localhost',
     'database' => 'NOM_BASE',
     'username' => 'UTILISATEUR',
     'password' => 'MOT_DE_PASSE',
     'prefix' => '',
     'collation' => 'utf8mb4_general_ci',
   ];
   // Chaîne aléatoire longue, différente de celle du poste local.
   $settings['hash_salt'] = 'REMPLACER_PAR_UNE_CHAINE_ALEATOIRE';
   // Domaines autorisés (protège contre l'usurpation de l'en-tête Host).
   $settings['trusted_host_patterns'] = [
     '^maroc-olympique\.example$',
     '^www\.maroc-olympique\.example$',
   ];
   $config['system.logging']['error_level'] = 'hide';
   ```
   Pour générer le sel : `php -r "echo bin2hex(random_bytes(32));"`.

3. **Base de données** — le plus simple : copier la base locale.
   ```bash
   ddev export-db --file=maroc-olympique.sql.gz   # en local
   ```
   puis l'importer sur le serveur (phpMyAdmin ou `gunzip -c maroc-olympique.sql.gz | mysql ...`).
   Autre option : installer depuis la configuration versionnée avec `vendor/bin/drush site:install --existing-config`, puis lancer les migrations (étape 5).

4. **Configuration et traductions**
   ```bash
   vendor/bin/drush deploy            # updatedb + config:import + cache:rebuild
   vendor/bin/drush locale:check && vendor/bin/drush locale:update
   ```

5. **Données** (si la base n'a pas été copiée) : envoyer `data/clean/*.csv` sur le serveur, puis
   ```bash
   vendor/bin/drush migrate:import --tag=maroc_olympique
   ```

6. **Droits sur les fichiers**
   ```bash
   chmod 555 web/sites/default
   chmod 444 web/sites/default/settings.php web/sites/default/settings.local.php
   mkdir -p web/sites/default/files && chmod 775 web/sites/default/files   # inscriptible par le serveur web
   ```

7. **Cron** : appeler l'URL de cron indiquée dans *Rapports > État du système*, ou `vendor/bin/drush cron` toutes les heures.

8. **Vérifications** : *Rapports > État du système* sans erreur, pages `/fr` et `/ar`, API `/jsonapi/node/edition`.

## Mises à jour suivantes

```bash
git pull
composer install --no-dev --optimize-autoloader
vendor/bin/drush deploy
```

Les changements de configuration se font en local, sont exportés (`drush config:export`) et commités, puis importés sur le serveur par `drush deploy`.
