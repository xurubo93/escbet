<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Anlegen / Bearbeiten eines Songs.
 */
final class SongForm extends FormBase {

  public function __construct(
    private readonly ContestManager $contestManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.contest_manager'));
  }

  public function getFormId(): string {
    return 'escbet_song_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $contest_id = NULL, ?int $song_id = NULL): array {
    $song = $song_id ? $this->contestManager->loadSong($song_id) : NULL;
    $cid  = $song ? (int) $song->contest_id : (int) $contest_id;
    $form_state->set('contest_id', $cid);
    if ($song) {
      $form_state->set('song_id', (int) $song->song_id);
    }

    $form['running_order'] = [
      '#type'          => 'number',
      '#title'         => $this->t('Startnummer'),
      '#min'           => 0,
      '#default_value' => $song?->running_order ?? 0,
    ];
    $form['country'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Land'),
      '#required'      => TRUE,
      '#maxlength'     => 64,
      '#default_value' => $song?->country ?? '',
    ];
    $form['country_code'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Ländercode (ISO)'),
      '#description'   => $this->t('Z.B. AT, DE, FR — für die Flaggen-Anzeige.'),
      '#maxlength'     => 10,
      '#default_value' => $song?->country_code ?? '',
    ];
    $form['artist'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Künstler:in'),
      '#required'      => TRUE,
      '#maxlength'     => 128,
      '#default_value' => $song?->artist ?? '',
    ];
    $form['title'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Titel'),
      '#required'      => TRUE,
      '#maxlength'     => 128,
      '#default_value' => $song?->title ?? '',
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type'  => 'submit',
      '#value' => $song ? $this->t('Speichern') : $this->t('Anlegen'),
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $cid    = (int) $form_state->get('contest_id');
    $sid    = $form_state->get('song_id');
    $values = [
      'running_order' => (int) $form_state->getValue('running_order'),
      'country'       => trim((string) $form_state->getValue('country')),
      'country_code'  => strtoupper(trim((string) $form_state->getValue('country_code'))),
      'artist'        => trim((string) $form_state->getValue('artist')),
      'title'         => trim((string) $form_state->getValue('title')),
    ];

    if ($sid) {
      $this->contestManager->updateSong((int) $sid, $values);
      $this->messenger()->addStatus($this->t('Song aktualisiert.'));
    }
    else {
      $this->contestManager->createSong($cid, $values);
      $this->messenger()->addStatus($this->t('Song angelegt.'));
    }

    $form_state->setRedirectUrl(Url::fromRoute('escbet.admin.songs.list', ['contest_id' => $cid]));
  }

}
