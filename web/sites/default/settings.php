<?php

// phpcs:ignoreFile

/**
 * @file
 * Drupal settings for Maroc Olympique.
 *
 * This file is committed to Git, so it must never contain secrets.
 * Environment-specific values live in files that are NOT committed:
 * - settings.ddev.php: written by DDEV (local database, hash salt).
 * - settings.local.php: written by hand on each server (production
 *   database credentials, hash salt, trusted host patterns). See DEPLOY.md.
 */

$databases = [];

// Exported configuration lives outside the docroot, in /config/sync.
$settings['config_sync_directory'] = '../config/sync';

// Folder that holds the CSV files read by the migrations (data/clean).
$settings['maroc_olympique_data_dir'] = dirname(DRUPAL_ROOT) . '/data';

$settings['update_free_access'] = FALSE;
$settings['file_scan_ignore_directories'] = [
  'node_modules',
  'bower_components',
];
$settings['entity_update_batch_size'] = 50;
$settings['entity_update_backup'] = TRUE;
$settings['state_cache'] = TRUE;
if (file_exists($app_root . '/' . $site_path . '/services.yml')) {
  $settings['container_yamls'][] = $app_root . '/' . $site_path . '/services.yml';
}

// Local DDEV settings (database credentials and hash salt).
if (getenv('IS_DDEV_PROJECT') == 'true' && file_exists(__DIR__ . '/settings.ddev.php')) {
  include __DIR__ . '/settings.ddev.php';
}

// Server-specific settings: production credentials, hash salt, trusted hosts.
if (file_exists($app_root . '/' . $site_path . '/settings.local.php')) {
  include $app_root . '/' . $site_path . '/settings.local.php';
}
