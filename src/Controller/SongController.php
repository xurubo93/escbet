<?php

declare(strict_types=1);

namespace Drupal\escbet\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Admin-Liste der Songs eines Wettbewerbs.
 */
final class SongController extends ControllerBase {

  public function __construct(
    private readonly ContestManager $contestManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.contest_manager'));
  }

  public function list(int $contest_id = 0): array {
    if ($contest_id === 0) {
      $contest = $this->contestManager->loadActive();
      if ($contest === NULL) {
        return ['#markup' => '<p>' . $this->t('Bitte zuerst einen Wettbewerb anlegen.') . '</p>'];
      }
      $contest_id = (int) $contest->contest_id;
    }
    else {
      try {
        $contest = $this->contestManager->load($contest_id);
      }
      catch (\Exception) {
        return ['#markup' => '<p>' . $this->t('Wettbewerb nicht gefunden.') . '</p>'];
      }
    }

    $songs = $this->contestManager->loadSongs($contest_id);

    $rows = [];
    foreach ($songs as $s) {
      $ops = [
        '#type' => 'operations',
        '#links' => [
          'edit'   => ['title' => $this->t('Bearbeiten'), 'url' => Url::fromRoute('escbet.admin.songs.edit', ['song_id' => $s->song_id])],
          'delete' => ['title' => $this->t('Löschen'),    'url' => Url::fromRoute('escbet.admin.songs.delete', ['song_id' => $s->song_id])],
        ],
      ];
      $rows[] = [
        $s->running_order ?: '–',
        $s->country_code ? "[{$s->country_code}] {$s->country}" : $s->country,
        $s->artist,
        $s->title,
        $s->actual_rank ?: '–',
        \Drupal::service('renderer')->render($ops),
      ];
    }

    return [
      'header' => [
        '#markup' => '<h2>' . $this->t('Songs — @name', ['@name' => $contest->contest_name]) . '</h2>',
      ],
      'add' => [
        '#type'  => 'link',
        '#title' => $this->t('Song hinzufügen'),
        '#url'   => Url::fromRoute('escbet.admin.songs.create', ['contest_id' => $contest_id]),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'import' => [
        '#type'  => 'link',
        '#title' => $this->t('Songs importieren'),
        '#url'   => Url::fromRoute('escbet.admin.songs.import', ['contest_id' => $contest_id]),
        '#attributes' => ['class' => ['button']],
      ],
      'table' => [
        '#type'   => 'table',
        '#header' => [
          $this->t('Startnr.'),
          $this->t('Land'),
          $this->t('Künstler:in'),
          $this->t('Titel'),
          $this->t('Endrang'),
          $this->t('Aktionen'),
        ],
        '#rows'  => $rows,
        '#empty' => $this->t('Noch keine Songs erfasst.'),
      ],
    ];
  }

}
