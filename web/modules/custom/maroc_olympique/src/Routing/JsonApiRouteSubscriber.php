<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Exposes only the four Olympic content types through JSON:API.
 *
 * JSON:API creates routes named "jsonapi.{entity_type}--{bundle}.{...}" for
 * every resource type. Instead of removing them (other JSON:API code builds
 * links to them), access to every resource that is not in the allow-list is
 * denied. Writing is already disabled by the "read_only" JSON:API setting.
 */
class JsonApiRouteSubscriber extends RouteSubscriberBase {

  /**
   * Resource types readable through /jsonapi.
   */
  public const ALLOWED = [
    'node--edition',
    'node--sport',
    'node--athlete',
    'node--result',
  ];

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    foreach ($collection->all() as $name => $route) {
      if (preg_match('/^jsonapi\.([a-z0-9_]+--[a-z0-9_]+)\./', $name, $matches)
        && !in_array($matches[1], self::ALLOWED, TRUE)) {
        $route->setRequirement('_access', 'FALSE');
      }
    }
  }

}
