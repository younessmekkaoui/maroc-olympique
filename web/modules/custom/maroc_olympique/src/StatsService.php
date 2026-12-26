<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Computes Morocco's Olympic statistics from the content.
 *
 * Medal rule: in a team event every player has a Résultat node, but the team
 * wins ONE medal. A medal is therefore one unique (edition, event, medal)
 * combination, never one node.
 *
 * Results are cached in the "default" cache bin with the "node_list" cache
 * tag: Drupal invalidates that tag whenever a node is created, updated or
 * deleted, so the statistics are recomputed only when content changes.
 *
 * The cached data holds node IDs and numbers only. Titles are read at call
 * time in the current content language (French or Arabic), so anything
 * that displays them must vary by the languages:language_content context.
 */
class StatsService {

  /**
   * Medal machine values, in Olympic ranking order.
   */
  public const MEDAL_TYPES = ['gold', 'silver', 'bronze'];

  /**
   * Cache tags of everything this service computes.
   */
  public const CACHE_TAGS = ['node_list'];

  /**
   * Cache contexts of anything that displays edition titles.
   */
  public const CACHE_CONTEXTS = ['languages:language_content'];

  /**
   * Request-level copy of the computed data.
   */
  protected ?array $data = NULL;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected CacheBackendInterface $cache,
    protected EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * Returns the cache tags to add to anything that displays these stats.
   *
   * @return string[]
   *   Cache tags.
   */
  public function getCacheTags(): array {
    return self::CACHE_TAGS;
  }

  /**
   * Returns the cache contexts to add to anything that displays titles.
   *
   * @return string[]
   *   Cache contexts.
   */
  public function getCacheContexts(): array {
    return self::CACHE_CONTEXTS;
  }

  /**
   * Total medals by type.
   *
   * @return array{gold: int, silver: int, bronze: int, total: int}
   *   Medal counts.
   */
  public function getMedalTotals(): array {
    $totals = array_fill_keys(self::MEDAL_TYPES, 0) + ['total' => 0];
    foreach ($this->getData()['medals'] as $medal) {
      $totals[$medal['medal']]++;
      $totals['total']++;
    }
    return $totals;
  }

  /**
   * Medals per edition, a team medal counting once.
   *
   * @return array<int, array{gold: int, silver: int, bronze: int, total: int}>
   *   Medal counts keyed by edition node ID. Editions without medals are
   *   included with zeros.
   */
  public function getMedalsByEdition(): array {
    $empty = array_fill_keys(self::MEDAL_TYPES, 0) + ['total' => 0];
    $by_edition = array_fill_keys(array_keys($this->getData()['editions']), $empty);
    foreach ($this->getData()['medals'] as $medal) {
      $nid = $medal['edition'];
      $by_edition[$nid] ??= $empty;
      $by_edition[$nid][$medal['medal']]++;
      $by_edition[$nid]['total']++;
    }
    return $by_edition;
  }

  /**
   * Medals per sport, a team medal counting once.
   *
   * @return array<int, int>
   *   Number of medals keyed by sport node ID.
   */
  public function getMedalsBySport(): array {
    $by_sport = [];
    foreach ($this->getData()['medals'] as $medal) {
      $by_sport[$medal['sport']] = ($by_sport[$medal['sport']] ?? 0) + 1;
    }
    return $by_sport;
  }

  /**
   * Number of Games Morocco took part in (Summer and Winter).
   */
  public function getParticipationsCount(): int {
    return count($this->getData()['editions']);
  }

  /**
   * Number of athletes.
   */
  public function getAthletesCount(): int {
    return $this->getData()['athletes_count'];
  }

  /**
   * Best edition: most gold, then silver, then bronze (Olympic table order).
   *
   * @return array{nid: int, title: string, year: int, medals: array}|null
   *   The best edition, or NULL if Morocco has no medal in the content.
   */
  public function getBestEdition(): ?array {
    $best = NULL;
    foreach ($this->getMedalsByEdition() as $nid => $medals) {
      if ($medals['total'] === 0) {
        continue;
      }
      $score = [$medals['gold'], $medals['silver'], $medals['bronze']];
      if ($best === NULL || $score > $best['score']) {
        $edition = $this->getData()['editions'][$nid] ?? ['year' => 0];
        $best = [
          'nid' => $nid,
          'title' => $this->title($nid),
          'year' => $edition['year'],
          'medals' => $medals,
          'score' => $score,
        ];
      }
    }
    if ($best !== NULL) {
      unset($best['score']);
    }
    return $best;
  }

  /**
   * Number of athletes per sport.
   *
   * @return array<int, int>
   *   Number of athletes keyed by sport node ID.
   */
  public function getAthletesBySport(): array {
    return $this->getData()['athletes_by_sport'];
  }

  /**
   * Data for the chart: athletes and medals per edition, oldest first.
   *
   * @return array{labels: string[], athletes: int[], medals: int[]}
   *   Parallel arrays, one entry per edition.
   */
  public function getChartData(): array {
    $chart = ['labels' => [], 'athletes' => [], 'medals' => []];
    $medals = $this->getMedalsByEdition();
    foreach ($this->getData()['editions'] as $nid => $edition) {
      $chart['labels'][] = $this->title($nid);
      $chart['athletes'][] = $edition['athletes'];
      $chart['medals'][] = $medals[$nid]['total'] ?? 0;
    }
    return $chart;
  }

  /**
   * Loads (or computes and caches) the raw data used by every method.
   */
  protected function getData(): array {
    if ($this->data !== NULL) {
      return $this->data;
    }
    $cid = 'maroc_olympique:stats';
    if ($cached = $this->cache->get($cid)) {
      return $this->data = $cached->data;
    }
    $this->data = [
      'editions' => $this->loadEditions(),
      'medals' => $this->loadMedals(),
      'athletes_count' => $this->countAthletes(),
      'athletes_by_sport' => $this->loadAthletesBySport(),
    ];
    $this->cache->set($cid, $this->data, CacheBackendInterface::CACHE_PERMANENT, self::CACHE_TAGS);
    return $this->data;
  }

  /**
   * Loads the medals: one entry per unique (edition, event, medal).
   *
   * This is where a team medal becomes a single medal.
   *
   * @return array<int, array{edition: int, sport: int, event: string, medal: string}>
   *   The medals.
   */
  protected function loadMedals(): array {
    $rows = $this->nodeStorage()->getAggregateQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'result')
      ->condition('status', 1)
      // One row per node, even if a translation is added later.
      ->condition('default_langcode', 1)
      ->condition('field_medal', self::MEDAL_TYPES, 'IN')
      ->groupBy('field_edition')
      ->groupBy('field_event')
      ->groupBy('field_medal')
      ->groupBy('field_sport')
      ->execute();

    // Column aliases: Drupal drops the "_value" suffix (field_event_value
    // becomes "field_event") but keeps "_target_id".
    $medals = [];
    foreach ($rows as $row) {
      $key = $row['field_edition_target_id'] . '|' . $row['field_event'] . '|' . $row['field_medal'];
      // Grouping by sport too could split one event in two if its players
      // were filed under different sports: the key keeps it as one medal.
      $medals[$key] = [
        'edition' => (int) $row['field_edition_target_id'],
        'sport' => (int) $row['field_sport_target_id'],
        'event' => (string) $row['field_event'],
        'medal' => (string) $row['field_medal'],
      ];
    }
    return array_values($medals);
  }

  /**
   * Published editions, oldest first.
   *
   * @return array<int, array{year: int, season: string, athletes: int}>
   *   Editions keyed by node ID.
   */
  protected function loadEditions(): array {
    $nids = $this->nodeStorage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'edition')
      ->condition('status', 1)
      ->sort('field_year')
      ->sort('field_season')
      ->execute();

    $editions = [];
    /** @var \Drupal\node\NodeInterface $node */
    foreach ($this->nodeStorage()->loadMultiple($nids) as $node) {
      $editions[(int) $node->id()] = [
        'year' => (int) $node->get('field_year')->value,
        'season' => (string) $node->get('field_season')->value,
        'athletes' => (int) $node->get('field_athletes_count')->value,
      ];
    }
    return $editions;
  }

  /**
   * Counts published athletes.
   */
  protected function countAthletes(): int {
    return (int) $this->nodeStorage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'athlete')
      ->condition('status', 1)
      ->count()
      ->execute();
  }

  /**
   * Counts athletes per sport (an athlete in two sports counts in both).
   *
   * @return array<int, int>
   *   Number of athletes keyed by sport node ID.
   */
  protected function loadAthletesBySport(): array {
    $alias = 'athletes';
    $rows = $this->nodeStorage()->getAggregateQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'athlete')
      ->condition('status', 1)
      ->condition('default_langcode', 1)
      ->groupBy('field_sports')
      ->aggregate('nid', 'COUNT', NULL, $alias)
      ->execute();

    $by_sport = [];
    foreach ($rows as $row) {
      if (!empty($row['field_sports_target_id'])) {
        $by_sport[(int) $row['field_sports_target_id']] = (int) $row[$alias];
      }
    }
    return $by_sport;
  }

  /**
   * Title of a node in the current content language.
   */
  protected function title(int $nid): string {
    $node = $this->nodeStorage()->load($nid);
    return $node ? (string) $this->entityRepository->getTranslationFromContext($node)->label() : '';
  }

  /**
   * Shortcut to the node storage.
   */
  protected function nodeStorage() {
    return $this->entityTypeManager->getStorage('node');
  }

}
