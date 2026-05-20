<?php

declare(strict_types=1);

namespace Drupal\escbet\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\escbet\Service\TipperManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Admin-Liste der ESC-Tipper.
 */
final class TipperController extends ControllerBase {

  public function __construct(
    private readonly TipperManager $tipperManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.tipper_manager'));
  }

  public function list(): array {
    $tippers = $this->tipperManager->loadAll();
    $rows = [];
    foreach ($tippers as $t) {
      $ops = [
        '#type'  => 'operations',
        '#links' => [
          'edit'   => ['title' => $this->t('Bearbeiten'), 'url' => Url::fromRoute('escbet.admin.tippers.edit', ['tipper_id' => $t->tipper_id])],
          'delete' => ['title' => $this->t('Löschen'),    'url' => Url::fromRoute('escbet.admin.tippers.delete', ['tipper_id' => $t->tipper_id])],
        ],
      ];
      $rows[] = [
        $t->tipper_id,
        $t->tipper_name,
        $t->uid ?: '–',
        \Drupal::service('renderer')->render($ops),
      ];
    }

    return [
      'add' => [
        '#type'  => 'link',
        '#title' => $this->t('Teilnehmer hinzufügen'),
        '#url'   => Url::fromRoute('escbet.admin.tippers.create'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'table' => [
        '#type'   => 'table',
        '#header' => [$this->t('ID'), $this->t('Name'), $this->t('Drupal-UID'), $this->t('Aktionen')],
        '#rows'   => $rows,
        '#empty'  => $this->t('Noch keine Teilnehmer.'),
      ],
    ];
  }

}
