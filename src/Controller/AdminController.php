<?php

declare(strict_types=1);

namespace Drupal\escbet\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;

/**
 * Admin-Übersicht für das ESC-Tippspiel.
 */
final class AdminController extends ControllerBase {

  public function overview(): array {
    $items = [
      ['route' => 'escbet.admin.contest.list',   'label' => $this->t('Wettbewerbe verwalten')],
      ['route' => 'escbet.admin.songs.list',     'label' => $this->t('Songs verwalten')],
      ['route' => 'escbet.admin.tippers.list',   'label' => $this->t('Teilnehmer verwalten')],
      ['route' => 'escbet.admin.payments',       'label' => $this->t('Zahlungen verwalten')],
      ['route' => 'escbet.settings',             'label' => $this->t('Einstellungen')],
    ];

    $links = [];
    foreach ($items as $item) {
      $links[] = [
        '#type'  => 'link',
        '#title' => $item['label'],
        '#url'   => Url::fromRoute($item['route']),
        '#attributes' => ['class' => ['button']],
      ];
    }

    return [
      '#theme' => 'item_list',
      '#items' => $links,
      '#title' => $this->t('ESC-Tippspiel'),
    ];
  }

}
