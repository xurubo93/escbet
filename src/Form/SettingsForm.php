<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Globale ESC-Tippspiel-Einstellungen.
 */
final class SettingsForm extends ConfigFormBase {

  protected function getEditableConfigNames(): array {
    return ['escbet.settings'];
  }

  public function getFormId(): string {
    return 'escbet_settings_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('escbet.settings');

    $form['default_contest'] = [
      '#type'          => 'select',
      '#title'         => $this->t('Standard-Wettbewerb'),
      '#description'   => $this->t('Wird auf der Rangliste und im Tipp-Formular vorausgewählt.'),
      '#options'       => [0 => $this->t('— bitte wählen —')] + $this->getContestOptions(),
      '#default_value' => (int) $config->get('default_contest'),
    ];

    $form['betting_closes_minutes_after_start'] = [
      '#type'          => 'number',
      '#title'         => $this->t('Tipp-Sperre X Minuten NACH Showbeginn'),
      '#description'   => $this->t('Empfehlung: 180 (= 3 Stunden, sperrt zum Start des Votings). 0 = Sperre bereits bei Showbeginn.'),
      '#min'           => 0,
      '#default_value' => (int) $config->get('betting_closes_minutes_after_start'),
    ];

    $form['allow_tipper_self_register'] = [
      '#type'          => 'checkbox',
      '#title'         => $this->t('Selbst-Registrierung als Teilnehmer erlauben'),
      '#default_value' => (bool) $config->get('allow_tipper_self_register'),
    ];

    $form['show_payment_status_in_standings'] = [
      '#type'          => 'checkbox',
      '#title'         => $this->t('Zahlungsstatus in Rangliste anzeigen'),
      '#default_value' => (bool) $config->get('show_payment_status_in_standings'),
    ];

    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('escbet.settings')
      ->set('default_contest',                     (int)  $form_state->getValue('default_contest'))
      ->set('betting_closes_minutes_after_start',  (int)  $form_state->getValue('betting_closes_minutes_after_start'))
      ->set('allow_tipper_self_register',          (bool) $form_state->getValue('allow_tipper_self_register'))
      ->set('show_payment_status_in_standings',    (bool) $form_state->getValue('show_payment_status_in_standings'))
      ->save();

    // Standings-Caches verwerfen, damit Änderungen sofort sichtbar werden.
    \Drupal::service('cache_tags.invalidator')->invalidateTags([
      'config:escbet.settings',
    ]);
    foreach (\Drupal::database()->select('escbet_contest', 'c')->fields('c', ['contest_id'])->execute()->fetchCol() as $cid) {
      \Drupal::service('cache_tags.invalidator')->invalidateTags(['escbet_standings:' . (int) $cid]);
    }

    parent::submitForm($form, $form_state);
  }

  /**
   * @return array<int, string>
   */
  private function getContestOptions(): array {
    $rows = \Drupal::database()->select('escbet_contest', 'c')
      ->fields('c', ['contest_id', 'contest_name'])
      ->orderBy('c.contest_year', 'DESC')
      ->execute()->fetchAll();
    $options = [];
    foreach ($rows as $row) {
      $options[(int) $row->contest_id] = $row->contest_name;
    }
    return $options;
  }

}
