<?php

declare(strict_types=1);

namespace Drupal\Tests\maroc_olympique\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\maroc_olympique\StatsService;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the statistics computed by maroc_olympique.stats.
 *
 * Kernel tests boot a minimal Drupal with a real database, without the
 * full site: the test builds only the content types and fields it needs.
 */
#[Group('maroc_olympique')]
#[RunTestsInSeparateProcesses]
class StatsServiceTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'filter',
    'text',
    'options',
    'maroc_olympique',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'filter', 'node']);

    foreach (['edition', 'sport', 'athlete', 'result'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }
    $this->createField('edition', 'field_year', 'integer');
    $this->createField('edition', 'field_season', 'list_string', [
      'allowed_values' => ['ete' => 'Été', 'hiver' => 'Hiver'],
    ]);
    $this->createField('edition', 'field_athletes_count', 'integer');
    $this->createField('athlete', 'field_sports', 'entity_reference', ['target_type' => 'node'], -1);
    $this->createField('result', 'field_athlete', 'entity_reference', ['target_type' => 'node']);
    $this->createField('result', 'field_edition', 'entity_reference', ['target_type' => 'node']);
    $this->createField('result', 'field_sport', 'entity_reference', ['target_type' => 'node']);
    $this->createField('result', 'field_event', 'string');
    $this->createField('result', 'field_medal', 'list_string', [
      'allowed_values' => ['gold' => 'Or', 'silver' => 'Argent', 'bronze' => 'Bronze'],
    ]);
  }

  /**
   * A team gold medal (three players, one event) counts as ONE medal.
   */
  public function testTeamGoldCountsAsOneMedal(): void {
    $edition = $this->createEdition(2024, 3);
    $football = $this->createNode('sport', 'Football');
    foreach (['Player A', 'Player B', 'Player C'] as $name) {
      $athlete = $this->createAthlete($name, [$football]);
      $this->createResult($athlete, $edition, $football, "Football Men's Football", 'gold');
    }

    $stats = $this->stats();
    $this->assertSame(['gold' => 1, 'silver' => 0, 'bronze' => 0, 'total' => 1], $stats->getMedalTotals());
    $this->assertSame(1, $stats->getMedalsByEdition()[(int) $edition->id()]['gold']);
    $this->assertSame(1, $stats->getMedalsBySport()[(int) $football->id()]);
  }

  /**
   * Two golds in two different events are two medals.
   */
  public function testIndividualMedalsAreCountedSeparately(): void {
    $edition = $this->createEdition(2004, 1);
    $athletics = $this->createNode('sport', 'Athlétisme');
    $runner = $this->createAthlete('Runner', [$athletics]);
    $this->createResult($runner, $edition, $athletics, "Athletics Men's 1,500 metres", 'gold');
    $this->createResult($runner, $edition, $athletics, "Athletics Men's 5,000 metres", 'gold');
    // A result without a medal is ignored.
    $this->createResult($runner, $edition, $athletics, "Athletics Men's 800 metres", NULL);

    $this->assertSame(2, $this->stats()->getMedalTotals()['gold']);
    $this->assertSame(2, $this->stats()->getMedalTotals()['total']);
  }

  /**
   * Best Games follow the Olympic order: gold first, then silver, bronze.
   */
  public function testBestEditionAndParticipations(): void {
    $sport = $this->createNode('sport', 'Boxe');
    $athlete = $this->createAthlete('Boxer', [$sport]);
    $one_gold = $this->createEdition(1984, 34);
    $three_bronze = $this->createEdition(2000, 61);
    $no_medal = $this->createEdition(1964, 20);

    $this->createResult($athlete, $one_gold, $sport, 'Event 1', 'gold');
    foreach (['Event 2', 'Event 3', 'Event 4'] as $event) {
      $this->createResult($athlete, $three_bronze, $sport, $event, 'bronze');
    }

    $stats = $this->stats();
    $this->assertSame(3, $stats->getParticipationsCount());
    $this->assertSame((int) $one_gold->id(), $stats->getBestEdition()['nid']);
    $this->assertSame(0, $stats->getMedalsByEdition()[(int) $no_medal->id()]['total']);

    // Chart data is ordered by year: 1964, 1984, 2000.
    $chart = $stats->getChartData();
    $this->assertSame([20, 34, 61], $chart['athletes']);
    $this->assertSame([0, 1, 3], $chart['medals']);
  }

  /**
   * Athletes are counted per sport; an athlete in two sports counts twice.
   */
  public function testAthletesBySport(): void {
    $judo = $this->createNode('sport', 'Judo');
    $wrestling = $this->createNode('sport', 'Lutte');
    $this->createAthlete('A', [$judo]);
    $this->createAthlete('B', [$judo, $wrestling]);

    $stats = $this->stats();
    $this->assertSame(2, $stats->getAthletesCount());
    $by_sport = $stats->getAthletesBySport();
    $this->assertSame(2, $by_sport[(int) $judo->id()]);
    $this->assertSame(1, $by_sport[(int) $wrestling->id()]);
  }

  /**
   * Cached statistics are refreshed when a node is saved (node_list tag).
   */
  public function testCacheIsInvalidatedWhenContentChanges(): void {
    $edition = $this->createEdition(2016, 49);
    $boxing = $this->createNode('sport', 'Boxe');
    $boxer = $this->createAthlete('Boxer', [$boxing]);

    $this->assertSame(0, $this->stats()->getMedalTotals()['total']);
    $this->createResult($boxer, $edition, $boxing, "Boxing Men's Welterweight", 'bronze');
    // A new service instance reads the cache bin: the entry must be gone.
    $this->assertSame(1, $this->stats()->getMedalTotals()['total']);
  }

  /**
   * Returns a fresh stats service (no request-level copy of the data).
   */
  protected function stats(): StatsService {
    return new StatsService(
      $this->container->get('entity_type.manager'),
      $this->container->get('cache.default'),
      $this->container->get('entity.repository'),
    );
  }

  /**
   * Creates a field storage and attaches the field to a bundle.
   */
  protected function createField(string $bundle, string $name, string $type, array $settings = [], int $cardinality = 1): void {
    if (!FieldStorageConfig::loadByName('node', $name)) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $settings,
        'cardinality' => $cardinality,
      ])->save();
    }
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => $bundle,
      'label' => $name,
    ])->save();
  }

  /**
   * Creates a published node.
   */
  protected function createNode(string $type, string $title, array $values = []): NodeInterface {
    $node = Node::create(['type' => $type, 'title' => $title, 'status' => 1] + $values);
    $node->save();
    return $node;
  }

  /**
   * Creates an edition.
   */
  protected function createEdition(int $year, int $athletes): NodeInterface {
    return $this->createNode('edition', "Games $year", [
      'field_year' => $year,
      'field_season' => 'ete',
      'field_athletes_count' => $athletes,
    ]);
  }

  /**
   * Creates an athlete practising the given sports.
   */
  protected function createAthlete(string $name, array $sports): NodeInterface {
    return $this->createNode('athlete', $name, [
      'field_sports' => array_map(fn(NodeInterface $sport) => ['target_id' => $sport->id()], $sports),
    ]);
  }

  /**
   * Creates a result.
   */
  protected function createResult(NodeInterface $athlete, NodeInterface $edition, NodeInterface $sport, string $event, ?string $medal): NodeInterface {
    return $this->createNode('result', $athlete->label() . ' — ' . $event, [
      'field_athlete' => $athlete->id(),
      'field_edition' => $edition->id(),
      'field_sport' => $sport->id(),
      'field_event' => $event,
      'field_medal' => $medal,
    ]);
  }

}
