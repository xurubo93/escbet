<?php

declare(strict_types=1);

namespace Drupal\escbet\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Hall of Fame: Sieger der vergangenen ESC-Tippspiele.
 */
final class HistoryController extends ControllerBase {

  public function __construct(
    private readonly Connection $db,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('database'));
  }

  public function history(): array {
    $rows = $this->db->query("
      SELECT c.contest_id,
             c.contest_year,
             c.contest_name,
             c.host_city,
             c.host_country,
             w1.tipper_name AS winner_name,
             w2.tipper_name AS second_name,
             w3.tipper_name AS third_name
        FROM {escbet_contest} c
        LEFT JOIN {escbet_tippers} w1 ON w1.tipper_id = c.winner_tipper_id
        LEFT JOIN {escbet_tippers} w2 ON w2.tipper_id = c.second_tipper_id
        LEFT JOIN {escbet_tippers} w3 ON w3.tipper_id = c.third_tipper_id
       WHERE c.is_completed = 1
       ORDER BY c.contest_year DESC
    ")->fetchAll();

    return [
      '#theme'    => 'escbet_history',
      '#contests' => $rows,
      '#cache'    => [
        'tags' => ['escbet_history'],
      ],
    ];
  }

}
