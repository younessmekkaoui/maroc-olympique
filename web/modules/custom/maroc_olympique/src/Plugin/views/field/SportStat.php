<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique\Plugin\views\field;

use Drupal\maroc_olympique\StatsService;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Number of athletes or medals of a sport, computed by StatsService.
 *
 * The value does not come from a database column: query() adds nothing and
 * render() asks the stats service. Declared in hook_views_data_alter().
 */
#[ViewsField('mo_sport_stat')]
class SportStat extends FieldPluginBase {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected StatsService $stats,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('maroc_olympique.stats'));
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    // Computed field: nothing to add to the SQL query.
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $entity = $values->_entity ?? NULL;
    if (!$entity) {
      return '';
    }
    $nid = (int) $entity->id();
    $stats = ($this->definition['mo_stat'] ?? '') === 'medals'
      ? $this->stats->getMedalsBySport()
      : $this->stats->getAthletesBySport();
    return [
      '#markup' => (string) ($stats[$nid] ?? 0),
      '#cache' => ['tags' => $this->stats->getCacheTags()],
    ];
  }

}
