<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\language\Entity\ConfigurableLanguage;

/**
 * One-off site settings applied when the module (or the theme) is installed.
 *
 * Kept in a service so hook_install() and the themes_installed hook share
 * the same code. Every method is safe to run twice.
 */
class SiteSetup {

  /**
   * Machine name of the front-end theme.
   */
  public const THEME = 'maroc_olympique_theme';

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ConfigFactoryInterface $configFactory,
    protected ThemeHandlerInterface $themeHandler,
  ) {}

  /**
   * Adds Arabic as a site language if it does not exist yet.
   *
   * Prefer `drush language:add ar` before enabling the module: it also
   * downloads Drupal's own Arabic interface translations.
   */
  public function ensureArabic(): void {
    $storage = $this->entityTypeManager->getStorage('configurable_language');
    $arabic = $storage->load('ar') ?? ConfigurableLanguage::createFromLangcode('ar');
    // Shown in the language switcher: use the language's own name.
    $arabic->setName('العربية')->save();
  }

  /**
   * Front page, language URL prefixes and read-only JSON:API.
   */
  public function configureSite(): void {
    $this->configFactory->getEditable('system.site')
      ->set('page.front', '/accueil')
      ->save();

    // URLs per language: /fr/... and /ar/...
    $negotiation = $this->configFactory->getEditable('language.negotiation');
    $prefixes = $negotiation->get('url.prefixes') ?? [];
    $prefixes['fr'] = 'fr';
    $prefixes['ar'] = 'ar';
    $negotiation->set('url.prefixes', $prefixes)->save();

    // JSON:API only accepts GET requests (this is also Drupal's default).
    $this->configFactory->getEditable('jsonapi.settings')
      ->set('read_only', TRUE)
      ->save();
  }

  /**
   * Gives the newly installed theme Olivero's block layout.
   *
   * Core copies the blocks of the default theme into a new theme, which
   * depends on what that default theme is. To get the same result on every
   * site, the blocks of the sub-theme are rebuilt from those of its base
   * theme, Olivero (branding, main menu, content...), then the language
   * switcher is added. Called only right after the theme is installed.
   */
  public function initializeThemeBlocks(): void {
    $storage = $this->entityTypeManager->getStorage('block');
    foreach ($storage->loadByProperties(['theme' => self::THEME]) as $block) {
      $block->delete();
    }
    /** @var \Drupal\block\BlockInterface $block */
    foreach ($storage->loadByProperties(['theme' => 'olivero']) as $id => $block) {
      $new_id = str_starts_with($id, 'olivero_') ? self::THEME . '_' . substr($id, 8) : self::THEME . '_' . $id;
      $block->createDuplicateBlock($new_id, self::THEME)->save();
    }
    $this->placeLanguageSwitcher();
  }

  /**
   * Places the language switcher in the header of the front-end theme.
   *
   * Does nothing until the theme is installed.
   */
  public function placeLanguageSwitcher(): void {
    if (!$this->themeHandler->themeExists(self::THEME)) {
      return;
    }
    $storage = $this->entityTypeManager->getStorage('block');
    $id = self::THEME . '_language_switcher';
    if ($storage->load($id)) {
      return;
    }
    $storage->create([
      'id' => $id,
      'theme' => self::THEME,
      'region' => 'secondary_menu',
      'weight' => -20,
      'plugin' => 'language_block:language_interface',
      'settings' => [
        'id' => 'language_block:language_interface',
        'label' => 'Langue',
        'label_display' => '0',
        'provider' => 'language',
      ],
      'visibility' => [],
    ])->save();
  }

}
