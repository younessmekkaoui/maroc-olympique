<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique\Controller;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The home page (/accueil) and the Sources page (/sources).
 *
 * Their texts are interface strings wrapped in $this->t(), so they are
 * translated into French and Arabic by the .po files of the module.
 */
class PageController extends ControllerBase {

  public function __construct(
    protected BlockManagerInterface $blockManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('plugin.manager.block'));
  }

  /**
   * Home page: intro, key figures, chart, countdown and latest Games.
   */
  public function home(): array {
    $build = [
      '#attributes' => ['class' => ['mo-home']],
      'intro' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['mo-intro']],
        '#value' => $this->t('From the silver medal of Rhadi Ben Abdesselam in Rome in 1960 to the gold medals of Soufiane El Bakkali, this site presents every Olympic Games Morocco took part in: its athletes, sports, events, results and medals, built from public data.'),
      ],
    ];

    foreach (['mo_key_stats', 'mo_la2028_countdown', 'mo_medals_chart'] as $weight => $plugin_id) {
      $build[$plugin_id] = $this->renderBlock($plugin_id, $weight + 1);
    }

    $build['latest'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['mo-section']],
      '#weight' => 10,
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Latest Games'),
      ],
      'view' => views_embed_view('mo_editions', 'block_latest') ?? [],
      'more' => Link::fromTextAndUrl($this->t('All the Games'), Url::fromRoute('view.mo_editions.page_1'))->toRenderable(),
    ];
    return $build;
  }

  /**
   * Sources and legal notice.
   */
  public function sources(): array {
    $sections = [
      [
        'title' => $this->t('Data sources'),
        'items' => [
          $this->t('Results from 1896 to 2016: Kaggle dataset <a href=":url">"120 years of Olympic history: athletes and results"</a> by Randi H. Griffin, file athlete_events.csv, compiled from Sports Reference. Only the rows of Morocco (NOC code MAR) are used.', [
            ':url' => 'https://www.kaggle.com/datasets/heesoo37/120-years-of-olympic-history-athletes-and-results',
          ]),
          $this->t('Tokyo 2020 and Paris 2024: entered by hand from the Wikipedia articles <a href=":tokyo">Morocco at the 2020 Summer Olympics</a> and <a href=":paris">Morocco at the 2024 Summer Olympics</a>. Entries that still need checking are flagged in the data file.', [
            ':tokyo' => 'https://en.wikipedia.org/wiki/Morocco_at_the_2020_Summer_Olympics',
            ':paris' => 'https://en.wikipedia.org/wiki/Morocco_at_the_2024_Summer_Olympics',
          ]),
          $this->t('Medal totals are checked against the Wikipedia article <a href=":url">Morocco at the Olympics</a>.', [
            ':url' => 'https://en.wikipedia.org/wiki/Morocco_at_the_Olympics',
          ]),
        ],
      ],
      [
        'title' => $this->t('Licences'),
        'items' => [
          $this->t('The Kaggle dataset is published under the CC0 1.0 licence (public domain dedication).'),
          $this->t('Information taken from Wikipedia is available under the Creative Commons Attribution-ShareAlike licence (<a href=":url">CC BY-SA 4.0</a>). Credit: Wikipedia contributors.', [
            ':url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
          ]),
          $this->t('No photographs from news sites, federations or the National Olympic Committee are used on this site.'),
        ],
      ],
      [
        'title' => $this->t('Limits of the data'),
        'items' => [
          $this->t('The Kaggle dataset gives no rank to athletes who did not win a medal: their rank is left empty rather than guessed.'),
          $this->t('Birth years are approximate (year of the Games minus the age given by the source).'),
          $this->t('In team events, each player is listed, but the team counts as a single medal in all the statistics.'),
        ],
      ],
      [
        'title' => $this->t('Disclaimer'),
        'items' => [
          $this->t('Personal project — not affiliated with the Comité National Olympique Marocain.'),
          $this->t('This site is a portfolio project built by Youness Mekkaoui. It is not an official website and does not speak for any Olympic organisation.'),
        ],
      ],
    ];

    $build = ['#attributes' => ['class' => ['mo-sources']]];
    foreach ($sections as $delta => $section) {
      $build['section_' . $delta] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['mo-section']],
        'title' => [
          '#type' => 'html_tag',
          '#tag' => 'h2',
          '#value' => $section['title'],
        ],
        'list' => [
          '#theme' => 'item_list',
          '#items' => $section['items'],
        ],
      ];
    }
    return $build;
  }

  /**
   * Renders one of the module's block plugins with a heading.
   */
  protected function renderBlock(string $plugin_id, int $weight): array {
    /** @var \Drupal\Core\Block\BlockPluginInterface $block */
    $block = $this->blockManager->createInstance($plugin_id, []);
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['mo-section', 'mo-section--' . str_replace('_', '-', $plugin_id)]],
      '#weight' => $weight,
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $block->label(),
      ],
      'content' => $block->build(),
    ];
  }

}
