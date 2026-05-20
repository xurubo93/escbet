<?php

declare(strict_types=1);

namespace Drupal\escbet\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\escbet\Service\ContestManager;
use Drupal\escbet\Service\ScoringService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Rangliste eines ESC-Wettbewerbs.
 */
final class StandingsController extends ControllerBase {

  public function __construct(
    private readonly ContestManager $contestManager,
    private readonly ScoringService $scoring,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('escbet.contest_manager'),
      $container->get('escbet.scoring'),
    );
  }

  public function standings(int $contest_id = 0): array {
    if ($contest_id === 0) {
      $contest = $this->contestManager->loadActive();
    }
    else {
      try {
        $contest = $this->contestManager->load($contest_id);
      }
      catch (\Exception) {
        $contest = NULL;
      }
    }

    if ($contest === NULL) {
      return [
        '#markup' => '<p>' . $this->t('Aktuell ist kein ESC-Wettbewerb konfiguriert.') . '</p>',
      ];
    }

    $rows  = $this->scoring->getRanking((int) $contest->contest_id);
    $songs = $this->contestManager->loadSongs((int) $contest->contest_id);
    $show_payment = (bool) $this->config('escbet.settings')
      ->get('show_payment_status_in_standings');

    return [
      '#theme'        => 'escbet_standings',
      '#rows'         => $rows,
      '#contest'      => $contest,
      '#is_complete'  => (bool) $contest->is_completed,
      '#songs'        => $songs,
      '#show_payment' => $show_payment,
      '#cache'        => [
        'tags'    => [
          'escbet_standings:' . (int) $contest->contest_id,
          'config:escbet.settings',
        ],
        'max-age' => 60,
      ],
    ];
  }

}
