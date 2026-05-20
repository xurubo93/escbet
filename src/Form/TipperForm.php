<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\TipperManager;
use Drupal\user\Entity\User;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Anlegen / Bearbeiten eines Tippers.
 */
final class TipperForm extends FormBase {

  public function __construct(
    private readonly TipperManager $tipperManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.tipper_manager'));
  }

  public function getFormId(): string {
    return 'escbet_tipper_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $tipper_id = NULL): array {
    $tipper = $tipper_id ? $this->tipperManager->load($tipper_id) : NULL;
    if ($tipper) {
      $form_state->set('tipper_id', (int) $tipper->tipper_id);
    }

    $default_user = NULL;
    if ($tipper && $tipper->uid > 0) {
      $default_user = User::load((int) $tipper->uid);
    }

    $form['tipper_name'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Anzeigename'),
      '#required'      => TRUE,
      '#maxlength'     => 64,
      '#default_value' => $tipper?->tipper_name ?? '',
    ];
    $form['user'] = [
      '#type'              => 'entity_autocomplete',
      '#title'             => $this->t('Drupal-Benutzer (optional)'),
      '#target_type'       => 'user',
      '#selection_settings' => ['include_anonymous' => FALSE],
      '#default_value'     => $default_user,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type'  => 'submit',
      '#value' => $tipper ? $this->t('Speichern') : $this->t('Anlegen'),
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $name = trim((string) $form_state->getValue('tipper_name'));
    $uid  = (int) ($form_state->getValue('user') ?? 0);

    $tipper_id = $form_state->get('tipper_id');
    if ($tipper_id) {
      $this->tipperManager->update((int) $tipper_id, $name, $uid);
      $this->messenger()->addStatus($this->t('Teilnehmer aktualisiert.'));
    }
    else {
      $this->tipperManager->create($uid, $name);
      $this->messenger()->addStatus($this->t('Teilnehmer angelegt.'));
    }
    $form_state->setRedirectUrl(Url::fromRoute('escbet.admin.tippers.list'));
  }

}
