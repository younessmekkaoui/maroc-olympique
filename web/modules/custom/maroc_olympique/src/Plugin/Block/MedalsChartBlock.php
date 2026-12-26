<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\maroc_olympique\StatsService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Chart.js chart of athletes and medals per edition.
 *
 * The data goes from PHP to JavaScript through drupalSettings. The same data
 * is also rendered as a table inside a <details> element, so the chart is
 * usable without JavaScript and by screen readers.
 */
#[Block(
  id: 'mo_medals_chart',
  admin_label: new TranslatableMarkup('Athletes and medals per Games'),
  category: new TranslatableMarkup('Maroc Olympique'),
)]
class MedalsChartBlock extends BlockBase implements ContainerFactoryPluginInterface {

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
  public function build(): array {
    $data = $this->stats->getChartData();

    $rows = [];
    foreach ($data['labels'] as $i => $label) {
      $rows[] = [$label, $data['athletes'][$i], $data['medals'][$i]];
    }

    return [
      '#theme' => 'mo_medals_chart',
      '#caption' => $this->t('Number of Moroccan athletes and medals at each Games'),
      '#rows' => $rows,
      '#attached' => [
        'library' => ['maroc_olympique/medals_chart'],
        'drupalSettings' => [
          'marocOlympique' => [
            'medalsChart' => $data + [
              'athletesLabel' => (string) $this->t('Athletes'),
              'medalsLabel' => (string) $this->t('Medals'),
            ],
          ],
        ],
      ],
      '#cache' => [
        'tags' => $this->stats->getCacheTags(),
        'contexts' => $this->stats->getCacheContexts(),
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return array_merge(parent::getCacheTags(), $this->stats->getCacheTags());
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return array_merge(parent::getCacheContexts(), $this->stats->getCacheContexts());
  }

}
