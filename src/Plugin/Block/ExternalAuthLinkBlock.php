<?php

namespace Drupal\penn403\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Url;
use Drupal\Core\Link;

/**
 * Provides an external auth login link with a redirect destination
 *
 * @Block(
 *   id = "externalauthlinkblock",
 *   admin_label = @Translation("External Auth Link Block"),
 *   category = @Translation("Penn 403"),
 * )
 */
class ExternalAuthLinkBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    $current_user = \Drupal::currentUser();

    // If user is already logged in, don't show link. An empty render array
    // hides the block.
    if ($current_user->isAnonymous() !== TRUE) {
      return [];
    }

    $config = \Drupal::config('penn403.settings');

    // Get path to external login page
    $login_route = $config->get('auth_login_route');

    // No login route configured: nothing to link to, so hide the block.
    if (!$login_route) {
      return [];
    }

    $route_provider = \Drupal::service('router.route_provider');

    try {
      $current_uri = \Drupal::request()->getRequestUri();
      $current_url = Url::fromUserInput($current_uri, ['absolute' => FALSE]);
      $options = ['query' => ['destination' => $current_url->toString()]];

      // Throws if the route does not exist; Url::fromRoute() needs the name.
      $route_provider->getRouteByName($login_route);
      $login_path = Url::fromRoute($login_route, [], $options);
      $link = Link::fromTextAndUrl($config->get('link_text'), $login_path);
      $link = $link->toString();
    } catch (\Exception $e) {
      // Drupal throws an exception if you try to get a non-existent route,
      // so we trap it here and return an empty render array to hide the block.
      return [];
    }

    return [
      '#markup' => $link,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    // Ensure this particular block isn't cached so that the destination URL is
    // always up-to-date.
    return 0;
  }
}
