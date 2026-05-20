<?php

declare(strict_types=1);

namespace Drupal\escbet\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\escbet\Exception\EscbetNotFoundException;
use Drupal\escbet\Service\ContestManager;
use Drupal\escbet\Service\TipperManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Detailansicht der Tipps eines Teilnehmers für einen Wettbewerb.
 */
final class TipperDetailController extends ControllerBase {

  public function __construct(
    private readonly ContestManager $contestManager,
    private readonly TipperManager $tipperManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('escbet.contest_manager'),
      $container->get('escbet.tipper_manager'),
    );
  }

  public function detail(int $contest_id, int $tipper_id): array {
    try {
      $contest = $this->contestManager->load($contest_id);
      $tipper  = $this->tipperManager->load($tipper_id);
    }
    catch (EscbetNotFoundException $e) {
      throw new NotFoundHttpException($e->getMessage());
    }

    $songs = $this->contestManager->loadSongs($contest_id);
    $tipps = $this->tipperManager->loadTipps($tipper_id, $contest_id);

    $count = count($songs);
    $thr_low  = $count > 0 ? $count / 3 : 0;
    $thr_high = $count > 0 ? 2 * $count / 3 : 0;

    $rows  = [];
    $total = 0;
    $has_results = FALSE;
    foreach ($songs as $song) {
      $song_id   = (int) $song->song_id;
      $predicted = isset($tipps[$song_id]) ? (int) $tipps[$song_id]->predicted_rank : NULL;
      $actual    = $song->actual_rank !== NULL ? (int) $song->actual_rank : NULL;
      $diff      = ($predicted !== NULL && $actual !== NULL) ? abs($predicted - $actual) : NULL;
      $note      = isset($tipps[$song_id]) ? (string) ($tipps[$song_id]->note ?? '') : '';

      if ($actual !== NULL) {
        $has_results = TRUE;
      }
      if ($diff !== NULL) {
        $total += $diff;
      }

      if ($diff === NULL) {
        $color = 'neutral';
      }
      elseif ($diff < $thr_low) {
        $color = 'green';
      }
      elseif ($diff < $thr_high) {
        $color = 'yellow';
      }
      else {
        $color = 'red';
      }

      $rows[] = [
        'song'           => $song,
        'predicted_rank' => $predicted,
        'actual_rank'    => $actual,
        'diff'           => $diff,
        'note'           => $note,
        'color'          => $color,
      ];
    }

    // Sortierung nach Endrang (NULL ans Ende), dann nach Tipp-Rang.
    usort($rows, function ($a, $b) {
      $aa = $a['actual_rank']    ?? PHP_INT_MAX;
      $bb = $b['actual_rank']    ?? PHP_INT_MAX;
      if ($aa !== $bb) {
        return $aa <=> $bb;
      }
      $ap = $a['predicted_rank'] ?? PHP_INT_MAX;
      $bp = $b['predicted_rank'] ?? PHP_INT_MAX;
      return $ap <=> $bp;
    });

    return [
      '#theme'       => 'escbet_tipper_detail',
      '#contest'     => $contest,
      '#tipper'      => $tipper,
      '#rows'        => $rows,
      '#total'       => $has_results ? $total : NULL,
      '#has_results' => $has_results,
      '#attached'    => ['library' => ['escbet/tipper-detail']],
      '#cache'       => [
        'tags' => ['escbet_standings:' . $contest_id],
      ],
    ];
  }

}
