<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Anlegen / Bearbeiten eines ESC-Wettbewerbs.
 */
final class ContestForm extends FormBase {

  public function __construct(
    private readonly ContestManager $contestManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.contest_manager'));
  }

  public function getFormId(): string {
    return 'escbet_contest_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $contest_id = NULL): array {
    $contest = $contest_id ? $this->contestManager->load($contest_id) : NULL;

    $form['contest_year'] = [
      '#type'          => 'number',
      '#title'         => $this->t('Jahr'),
      '#min'           => 1956,
      '#max'           => 2100,
      '#required'      => TRUE,
      '#default_value' => $contest?->contest_year ?? (int) date('Y'),
    ];
    $form['contest_name'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Name'),
      '#required'      => TRUE,
      '#maxlength'     => 128,
      '#default_value' => $contest?->contest_name ?? '',
    ];
    $form['host_country'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Austragungsland'),
      '#maxlength'     => 64,
      '#default_value' => $contest?->host_country ?? '',
    ];
    $form['host_city'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Austragungsstadt'),
      '#maxlength'     => 64,
      '#default_value' => $contest?->host_city ?? '',
    ];
    $default_date = NULL;
    if ($contest && $contest->contest_date !== '') {
      $ts = strtotime((string) $contest->contest_date);
      if ($ts !== FALSE) {
        $default_date = \Drupal\Core\Datetime\DrupalDateTime::createFromTimestamp($ts);
      }
    }
    $form['contest_date'] = [
      '#type'          => 'datetime',
      '#title'         => $this->t('Finalshow-Beginn'),
      '#required'      => TRUE,
      '#default_value' => $default_date,
    ];
    $form['is_active'] = [
      '#type'          => 'checkbox',
      '#title'         => $this->t('Als aktuellen Wettbewerb markieren'),
      '#default_value' => $contest?->is_active ?? 0,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type'  => 'submit',
      '#value' => $contest ? $this->t('Speichern') : $this->t('Anlegen'),
    ];

    if ($contest) {
      $form_state->set('contest_id', (int) $contest->contest_id);
    }
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\Core\Datetime\DrupalDateTime $dt */
    $dt = $form_state->getValue('contest_date');
    $values = [
      'contest_year' => (int) $form_state->getValue('contest_year'),
      'contest_name' => trim((string) $form_state->getValue('contest_name')),
      'host_country' => trim((string) $form_state->getValue('host_country')),
      'host_city'    => trim((string) $form_state->getValue('host_city')),
      'contest_date' => $dt instanceof \Drupal\Core\Datetime\DrupalDateTime
        ? $dt->format('Y-m-d\TH:i:sP')
        : '',
      'is_active'    => (int) $form_state->getValue('is_active'),
    ];

    $contest_id = $form_state->get('contest_id');
    if ($contest_id) {
      $this->contestManager->update((int) $contest_id, $values);
      $this->messenger()->addStatus($this->t('Wettbewerb aktualisiert.'));
    }
    else {
      $contest_id = $this->contestManager->create($values);
      $this->messenger()->addStatus($this->t('Wettbewerb angelegt.'));
    }

    // Aktiven Status: höchstens ein Contest darf is_active=1 haben.
    if ($values['is_active']) {
      \Drupal::database()->update('escbet_contest')
        ->fields(['is_active' => 0])
        ->condition('contest_id', $contest_id, '<>')
        ->execute();
      \Drupal::configFactory()
        ->getEditable('escbet.settings')
        ->set('default_contest', (int) $contest_id)
        ->save();
    }

    $form_state->setRedirectUrl(Url::fromRoute('escbet.admin.contest.list'));
  }

}
