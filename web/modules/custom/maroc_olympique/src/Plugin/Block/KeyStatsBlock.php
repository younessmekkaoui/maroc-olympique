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
 * Key figures block: total medals, editions, athletes, best Games.
 */
#[Block(
  id: 'mo_key_stats',
  admin_label: new TranslatableMarkup('Key figures'),
  category: new TranslatableMarkup('Maroc Olympique'),
)]
class KeyStatsBlock extends BlockBase implements ContainerFactoryPluginInterface {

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
    $medals = $this->stats->getMedalTotals();
    $best = $this->stats->getBestEdition();

    $items = [
      [
        'value' => $medals['total'],
        'label' => $this->t('Olympic medals'),
        'detail' => $this->t('@gold gold, @silver silver, @bronze bronze', [
          '@gold' => $medals['gold'],
          '@silver' => $medals['silver'],
          '@bronze' => $medals['bronze'],
        ]),
      ],
      [
        'value' => $this->stats->getParticipationsCount(),
        'label' => $this->t('Games'),
        'detail' => $this->t('Summer and Winter'),
      ],
      [
        'value' => $this->stats->getAthletesCount(),
        'label' => $this->t('Athletes'),
        'detail' => $this->t('in the database'),
      ],
    ];
    if ($best) {
      $items[] = [
        'value' => $best['title'],
        'label' => $this->t('Best Games'),
        'detail' => $this->t('@gold gold, @silver silver, @bronze bronze', [
          '@gold' => $best['medals']['gold'],
          '@silver' => $best['medals']['silver'],
          '@bronze' => $best['medals']['bronze'],
        ]),
      ];
    }

    return [
      '#theme' => 'mo_key_stats',
      '#items' => $items,
      // Rebuilt as soon as any node is saved or deleted.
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
