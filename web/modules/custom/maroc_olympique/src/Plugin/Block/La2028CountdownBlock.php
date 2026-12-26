<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique\Plugin\Block;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Countdown to the opening of the Los Angeles 2028 Games.
 *
 * The date is read from the maroc_olympique.settings configuration (editable
 * at /admin/config/system/maroc-olympique), never hard-coded. The number of
 * days is rendered by PHP; a small script then updates it in the browser.
 */
#[Block(
  id: 'mo_la2028_countdown',
  admin_label: new TranslatableMarkup('Countdown to Los Angeles 2028'),
  category: new TranslatableMarkup('Maroc Olympique'),
)]
class La2028CountdownBlock extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected ConfigFactoryInterface $configFactory,
    protected TimeInterface $time,
    protected DateFormatterInterface $dateFormatter,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('config.factory'),
      $container->get('datetime.time'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $config = $this->configFactory->get('maroc_olympique.settings');
    $target = strtotime((string) $config->get('countdown.date'));
    if ($target === FALSE) {
      return [];
    }
    $seconds_left = $target - $this->time->getRequestTime();

    $build = [
      '#theme' => 'mo_countdown',
      '#games' => $config->get('countdown.games'),
      '#target' => date('c', $target),
      '#date_label' => $this->dateFormatter->format($target, 'custom', 'j F Y', 'America/Los_Angeles'),
      '#days' => max(0, (int) ceil($seconds_left / 86400)),
      '#is_over' => $seconds_left <= 0,
      '#attached' => ['library' => ['maroc_olympique/countdown']],
    ];
    // Changes when the settings are saved, and at least once an hour.
    $build['#cache'] = [
      'tags' => $config->getCacheTags(),
      'max-age' => 3600,
    ];
    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return Cache::mergeMaxAges(parent::getCacheMaxAge(), 3600);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['config:maroc_olympique.settings']);
  }

}
