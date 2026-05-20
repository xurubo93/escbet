<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Drupal\escbet\Service\TipperManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Teilnehmer eines Wettbewerbs verwalten (Multi-Checkbox-Liste).
 */
final class ContestMembersForm extends FormBase {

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

  public function getFormId(): string {
    return 'escbet_contest_members_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $contest_id = NULL): array {
    $contest = $this->contestManager->load((int) $contest_id);
    $form_state->set('contest_id', (int) $contest->contest_id);

    $all     = $this->tipperManager->loadAll();
    $current = array_map(
      fn($t) => (int) $t->tipper_id,
      $this->contestManager->loadTippers((int) $contest->contest_id),
    );

    $form['info'] = [
      '#markup' => '<p>' . $this->t('Teilnehmer für "@n":', ['@n' => $contest->contest_name]) . '</p>',
    ];

    $form['tippers'] = [
      '#type'   => 'table',
      '#header' => [
        $this->t('Teilnehmer'),
        $this->t('Name'),
        $this->t('Aktionen'),
      ],
      '#empty' => $this->t('Es sind noch keine Tipper angelegt.'),
    ];

    foreach ($all as $t) {
      $tid = (int) $t->tipper_id;
      $is_member = in_array($tid, $current, TRUE);

      $form['tippers'][$tid]['enabled'] = [
        '#type'          => 'checkbox',
        '#default_value' => $is_member ? 1 : 0,
        '#title'         => $t->tipper_name,
        '#title_display' => 'invisible',
      ];
      $form['tippers'][$tid]['name'] = [
        '#markup' => $t->tipper_name . ($t->uid ? " <small>(uid: {$t->uid})</small>" : ''),
      ];
      if ($is_member) {
        $form['tippers'][$tid]['actions'] = [
          '#type'  => 'link',
          '#title' => $this->t('Tipps bearbeiten'),
          '#url'   => Url::fromRoute('escbet.admin.tipps.edit', [
            'contest_id' => (int) $contest->contest_id,
            'tipper_id'  => $tid,
          ]),
          '#attributes' => ['class' => ['button', 'button--small']],
        ];
      }
      else {
        $form['tippers'][$tid]['actions'] = [
          '#markup' => '<span class="description">' . $this->t('— erst aktivieren —') . '</span>',
        ];
      }
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type'  => 'submit',
      '#value' => $this->t('Teilnehmerliste speichern'),
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $contest_id = (int) $form_state->get('contest_id');
    $rows       = $form_state->getValue('tippers') ?? [];

    $selected = [];
    foreach ($rows as $tipper_id => $row) {
      if (!empty($row['enabled'])) {
        $selected[] = (int) $tipper_id;
      }
    }

    $existing = array_map(
      fn($t) => (int) $t->tipper_id,
      $this->contestManager->loadTippers($contest_id),
    );

    foreach (array_diff($selected, $existing) as $tipper_id) {
      $this->contestManager->addTipper($contest_id, (int) $tipper_id);
    }
    foreach (array_diff($existing, $selected) as $tipper_id) {
      $this->contestManager->removeTipper($contest_id, (int) $tipper_id);
    }

    $this->messenger()->addStatus($this->t('Teilnehmer aktualisiert.'));
    $form_state->setRedirectUrl(Url::fromRoute('escbet.admin.contest.members', ['contest_id' => $contest_id]));
  }

}
