<?php

declare(strict_types=1);

namespace Drupal\lab_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;

/**
 * The access denied page, which offers visitors to log in.
 */
class AccessDeniedController extends ControllerBase {

  /**
   * Explains the denial; a visitor gets a login link back to the page.
   */
  public function page(): array {
    $build = ['#cache' => ['contexts' => ['user.roles:anonymous']]];
    if ($this->currentUser()->isAuthenticated()) {
      $build['text'] = ['#markup' => $this->t('You are not authorized to access this page.')];
      return $build;
    }
    $build['text'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('This page is only for logged-in users.'),
    ];
    // core sets the destination of this subrequest to the denied page
    $build['login'] = [
      '#type' => 'link',
      '#title' => $this->t('Log in'),
      '#url' => Url::fromRoute('user.login', [], ['query' => $this->getDestinationArray()]),
      '#attributes' => ['class' => ['button', 'button--primary']],
    ];
    return $build;
  }

}
