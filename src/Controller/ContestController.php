<?php

declare(strict_types=1);

namespace Drupal\escbet\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Admin-Liste der ESC-Wettbewerbe.
 */
final class ContestController extends ControllerBase {

  public function __construct(
    private readonly ContestManager $contestManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.contest_manager'));
  }

  public function list(): array {
    $contests = $this->contestManager->loadAll();

    $rows = [];
    foreach ($contests as $c) {
      $ops = [
        '#type' => 'operations',
        '#links' => [
          'edit' => [
            'title' => $this->t('Bearbeiten'),
            'url'   => Url::fromRoute('escbet.admin.contest.edit', ['contest_id' => $c->contest_id]),
          ],
          'songs' => [
            'title' => $this->t('Songs'),
            'url'   => Url::fromRoute('escbet.admin.songs.list', ['contest_id' => $c->contest_id]),
          ],
          'members' => [
            'title' => $this->t('Teilnehmer'),
            'url'   => Url::fromRoute('escbet.admin.contest.members', ['contest_id' => $c->contest_id]),
          ],
          'results' => [
            'title' => $this->t('Ergebnis eintragen'),
            'url'   => Url::fromRoute('escbet.admin.contest.results', ['contest_id' => $c->contest_id]),
          ],
          'delete' => [
            'title' => $this->t('Löschen'),
            'url'   => Url::fromRoute('escbet.admin.contest.delete', ['contest_id' => $c->contest_id]),
          ],
        ],
      ];

      $status = $c->is_completed
        ? $this->t('Abgeschlossen')
        : ($c->is_active ? $this->t('Aktiv') : $this->t('Geplant'));

      $rows[] = [
        $c->contest_year,
        $c->contest_name,
        $c->host_city ? "{$c->host_city}, {$c->host_country}" : (string) $c->host_country,
        $c->contest_date,
        $status,
        \Drupal::service('renderer')->render($ops),
      ];
    }

    return [
      'add' => [
        '#type'  => 'link',
        '#title' => $this->t('Neuen Wettbewerb anlegen'),
        '#url'   => Url::fromRoute('escbet.admin.contest.create'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'table' => [
        '#type'   => 'table',
        '#header' => [
          $this->t('Jahr'),
          $this->t('Name'),
          $this->t('Austragungsort'),
          $this->t('Show-Termin'),
          $this->t('Status'),
          $this->t('Aktionen'),
        ],
        '#rows'  => $rows,
        '#empty' => $this->t('Noch keine Wettbewerbe angelegt.'),
      ],
    ];
  }

}
