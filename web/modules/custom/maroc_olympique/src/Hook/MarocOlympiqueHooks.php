<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\maroc_olympique\SiteSetup;
use Drupal\maroc_olympique\StatsService;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for Maroc Olympique.
 *
 * Since Drupal 11.1, hooks can be methods of a class marked with the #[Hook]
 * attribute instead of functions in the .module file. Drupal registers the
 * class as a service and injects its dependencies (autowiring).
 */
class MarocOlympiqueHooks {

  use StringTranslationTrait;

  public function __construct(
    protected StatsService $stats,
    protected SiteSetup $siteSetup,
  ) {}

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'mo_key_stats' => [
        'variables' => ['items' => []],
      ],
      'mo_medals_chart' => [
        'variables' => ['caption' => '', 'rows' => []],
      ],
      'mo_countdown' => [
        'variables' => [
          'games' => '',
          'target' => '',
          'date_label' => '',
          'days' => 0,
          'is_over' => FALSE,
        ],
      ],
    ];
  }

  /**
   * Implements hook_migration_plugins_alter().
   *
   * The migration YAML files use "mo-data://clean/x.csv". Here the prefix is
   * replaced by the real data folder, so the files work whatever the
   * current directory is (drush, web UI, cron) and on any server.
   */
  #[Hook('migration_plugins_alter')]
  public function migrationPluginsAlter(array &$migrations): void {
    $data_dir = Settings::get('maroc_olympique_data_dir', dirname(DRUPAL_ROOT) . '/data');
    foreach ($migrations as &$migration) {
      $path = $migration['source']['path'] ?? '';
      if (is_string($path) && str_starts_with($path, 'mo-data://')) {
        $migration['source']['path'] = rtrim($data_dir, '/') . '/' . substr($path, strlen('mo-data://'));
      }
    }
  }

  /**
   * Implements hook_views_data_alter().
   *
   * - Declares two computed Views fields for sport nodes: number of athletes
   *   and number of medals (see the mo_sport_stat field plugin).
   * - Uses core's "entity_reference" filter (a select list of titles) for
   *   the reference fields, instead of the default numeric ID filter. Views
   *   takes the filter plugin from this data, not from the view's YAML.
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data): void {
    foreach (['field_edition', 'field_editions', 'field_sport', 'field_sports'] as $field) {
      $column = $field . '_target_id';
      if (isset($data['node__' . $field][$column]['filter'])) {
        $data['node__' . $field][$column]['filter']['id'] = 'entity_reference';
      }
    }

    $data['node_field_data']['mo_sport_athletes'] = [
      'title' => $this->t('Sport: number of athletes'),
      'help' => $this->t('Computed by the maroc_olympique.stats service.'),
      'field' => ['id' => 'mo_sport_stat', 'mo_stat' => 'athletes'],
    ];
    $data['node_field_data']['mo_sport_medals'] = [
      'title' => $this->t('Sport: number of medals'),
      'help' => $this->t('Computed by the maroc_olympique.stats service (a team medal counts once).'),
      'field' => ['id' => 'mo_sport_stat', 'mo_stat' => 'medals'],
    ];
  }

  /**
   * Implements hook_ENTITY_TYPE_view() for nodes.
   *
   * Adds the related lists under the full page of an edition, an athlete
   * or a sport, by embedding displays of the Views shipped with the module.
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, NodeInterface $node, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($view_mode !== 'full') {
      return;
    }
    switch ($node->bundle()) {
      case 'edition':
        $medals = $this->stats->getMedalsByEdition()[(int) $node->id()] ?? NULL;
        if ($medals) {
          $build['mo_medals'] = [
            '#type' => 'html_tag',
            '#tag' => 'p',
            '#attributes' => ['class' => ['mo-edition-medals']],
            '#value' => $this->t('Medals: @total (gold: @gold, silver: @silver, bronze: @bronze)', [
              '@total' => $medals['total'],
              '@gold' => $medals['gold'],
              '@silver' => $medals['silver'],
              '@bronze' => $medals['bronze'],
            ]),
            '#weight' => 50,
            '#cache' => ['tags' => $this->stats->getCacheTags()],
          ];
        }
        $this->embed($build, $this->t('Moroccan athletes and results'), 'mo_results', 'embed_edition', $node);
        break;

      case 'athlete':
        $this->embed($build, $this->t('Olympic results'), 'mo_results', 'embed_athlete', $node);
        break;

      case 'sport':
        $this->embed($build, $this->t('Moroccan athletes in this sport'), 'mo_athletes', 'embed_sport', $node);
        break;
    }
  }

  /**
   * Implements hook_themes_installed().
   *
   * When the front-end theme is installed, give it Olivero's blocks and the
   * language switcher. Runs last, after the block module has made its own
   * copy, which SiteSetup replaces.
   */
  #[Hook('themes_installed', order: Order::Last)]
  public function themesInstalled(array $theme_list): void {
    if (in_array(SiteSetup::THEME, $theme_list, TRUE)) {
      $this->siteSetup->initializeThemeBlocks();
    }
  }

  /**
   * Adds an embedded view, with a heading, to a node build.
   */
  protected function embed(array &$build, $title, string $view, string $display, NodeInterface $node): void {
    $build['mo_' . $display] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['mo-related']],
      '#weight' => 100,
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $title,
      ],
      'view' => views_embed_view($view, $display, $node->id()) ?? [],
    ];
  }

}
