<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique\Drush\Commands;

use Drupal\maroc_olympique\StatsService;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands of the Maroc Olympique module.
 *
 * Drush 13 finds this class automatically because it sits in
 * src/Drush/Commands and has a static create() method.
 */
final class MarocOlympiqueCommands extends DrushCommands {

  public function __construct(
    private readonly StatsService $stats,
  ) {
    parent::__construct();
  }

  /**
   * Builds the command with its dependencies from the Drupal container.
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('maroc_olympique.stats'));
  }

  /**
   * Prints Morocco's key Olympic statistics.
   */
  #[CLI\Command(name: 'mo:stats', aliases: ['mo-stats'])]
  #[CLI\Usage(name: 'drush mo:stats', description: 'Show medals, Games and athletes.')]
  public function stats(): void {
    $totals = $this->stats->getMedalTotals();
    $best = $this->stats->getBestEdition();

    $this->io()->title(dt("Morocco at the Olympic Games"));
    $summary = dt('@total (gold @gold, silver @silver, bronze @bronze)', [
      '@total' => $totals['total'],
      '@gold' => $totals['gold'],
      '@silver' => $totals['silver'],
      '@bronze' => $totals['bronze'],
    ]);
    $this->io()->definitionList(
      [dt('Medals') => $summary],
      [dt('Games') => (string) $this->stats->getParticipationsCount()],
      [dt('Athletes') => (string) $this->stats->getAthletesCount()],
      [dt('Best Games') => $best ? $best['title'] : '-'],
    );

    $rows = [];
    $chart = $this->stats->getChartData();
    $by_edition = array_values($this->stats->getMedalsByEdition());
    foreach ($chart['labels'] as $i => $label) {
      $medals = $by_edition[$i] ?? ['gold' => 0, 'silver' => 0, 'bronze' => 0, 'total' => 0];
      $rows[] = [
        $label,
        $chart['athletes'][$i],
        $medals['gold'],
        $medals['silver'],
        $medals['bronze'],
        $medals['total'],
      ];
    }
    $this->io()->table([dt('Games'), dt('Athletes'), dt('Gold'), dt('Silver'), dt('Bronze'), dt('Total')], $rows);
  }

}
