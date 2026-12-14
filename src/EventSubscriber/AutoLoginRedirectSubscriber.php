<?php

namespace Drupal\penn403\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\EventSubscriber\HttpExceptionSubscriberBase;
use Drupal\Core\PageCache\ResponsePolicy\KillSwitch;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Sends anonymous users straight to the login route on a 403.
 *
 * Runs before core's 403 page handling, so the redirect goes through the
 * normal kernel response path instead of being sent from the 403 controller.
 * When auto-redirect is off, or the redirect cannot be built, it does nothing
 * and the 403 page from PennAccessDeniedController is shown as before.
 */
class AutoLoginRedirectSubscriber extends HttpExceptionSubscriberBase {

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountInterface
   */
  protected $currentUser;

  /**
   * The route provider.
   *
   * @var \Drupal\Core\Routing\RouteProviderInterface
   */
  protected $routeProvider;

  /**
   * The page cache kill switch.
   *
   * @var \Drupal\Core\PageCache\ResponsePolicy\KillSwitch
   */
  protected $pageCacheKillSwitch;

  public function __construct(ConfigFactoryInterface $config_factory, AccountInterface $current_user, RouteProviderInterface $route_provider, KillSwitch $page_cache_kill_switch) {
    $this->configFactory = $config_factory;
    $this->currentUser = $current_user;
    $this->routeProvider = $route_provider;
    $this->pageCacheKillSwitch = $page_cache_kill_switch;
  }

  /**
   * {@inheritdoc}
   */
  protected function getHandledFormats() {
    return ['html'];
  }

  /**
   * {@inheritdoc}
   *
   * Core's custom 403 page subscriber runs at -50 and the default one at
   * -128; this must run before both.
   */
  protected static function getPriority() {
    return -40;
  }

  /**
   * Redirects anonymous users to the configured login route.
   *
   * The event is left untyped because its class differs between Drupal 8
   * (GetResponseForExceptionEvent) and Drupal 9+ (ExceptionEvent).
   *
   * @param \Symfony\Component\HttpKernel\Event\ExceptionEvent $event
   *   The exception event.
   */
  public function on403($event) {
    if (!$this->currentUser->isAnonymous()) {
      return;
    }

    $config = $this->configFactory->get('penn403.settings');
    if ($config->get('auto_redirect') != 1) {
      return;
    }

    $login_route = $config->get('auth_login_route');
    if (!$login_route) {
      return;
    }

    try {
      // Throws if the route does not exist; Url::fromRoute() needs the name.
      $this->routeProvider->getRouteByName($login_route);

      $current_uri = $event->getRequest()->getRequestUri();
      $current_path = Url::fromUserInput($current_uri, ['absolute' => FALSE])->toString();

      $login_url = Url::fromRoute($login_route, [], [
        'query' => ['destination' => $current_path],
      ])->toString();
    }
    catch (\Exception $e) {
      // Leave the exception for core's 403 handling, which shows the
      // 'login required' page.
      return;
    }

    $response = new TrustedRedirectResponse($login_url, 307, [
      'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
    $response->headers->setCookie(new Cookie('simplesamlphp_auth_returnto', $current_path, time() + (60 * 60)));

    // The redirect and its cookie are specific to this request.
    $this->pageCacheKillSwitch->trigger();

    $event->setResponse($response);
  }

}
