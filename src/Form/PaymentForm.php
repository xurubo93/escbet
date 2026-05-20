<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\escbet\Service\ContestManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Zahlungsstatus pro Teilnehmer eines Wettbewerbs verwalten.
 */
final class PaymentForm extends FormBase {

  public function __construct(
    private readonly ContestManager $contestManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.contest_manager'));
  }

  public function getFormId(): string {
    return 'escbet_payment_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, int $contest_id = 0): array {
    if ($contest_id === 0) {
      $contest = $this->contestManager->loadActive();
      if ($contest === NULL) {
        $form['msg'] = ['#markup' => '<p>' . $this->t('Kein aktiver Wettbewerb.') . '</p>'];
        return $form;
      }
      $contest_id = (int) $contest->contest_id;
    }
    else {
      $contest = $this->contestManager->load($contest_id);
    }
    $form_state->set('contest_id', $contest_id);

    $tippers = $this->contestManager->loadTippers($contest_id);

    $form['info'] = ['#markup' => '<h2>' . $this->t('Zahlungen – @n', ['@n' => $contest->contest_name]) . '</h2>'];

    $form['rows'] = ['#type' => 'table', '#header' => [
      $this->t('Teilnehmer'),
      $this->t('Bezahlt'),
      $this->t('Notiz'),
    ]];

    foreach ($tippers as $t) {
      $form['rows'][(int) $t->tipper_id]['name'] = ['#markup' => $t->tipper_name];
      $form['rows'][(int) $t->tipper_id]['paid'] = [
        '#type'          => 'checkbox',
        '#default_value' => (int) $t->tipper_has_paid,
      ];
      $form['rows'][(int) $t->tipper_id]['note'] = [
        '#type'          => 'textfield',
        '#maxlength'     => 255,
        '#default_value' => $t->payment_note ?? '',
      ];
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Speichern')];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $contest_id = (int) $form_state->get('contest_id');
    $rows = $form_state->getValue('rows') ?? [];
    foreach ($rows as $tipper_id => $row) {
      $this->contestManager->setPaymentStatus(
        $contest_id,
        (int) $tipper_id,
        (bool) ($row['paid'] ?? FALSE),
        (string) ($row['note'] ?? ''),
      );
    }
    $this->messenger()->addStatus($this->t('Zahlungen aktualisiert.'));
  }

}
