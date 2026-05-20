<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Drupal\escbet\Service\ScoringService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Endergebnis per Drag-and-Drop eintragen.
 *
 * Die Reihenfolge der Songs in der sortierbaren Liste entspricht dem
 * actual_rank (Position 1 = Sieger). Beim Speichern bleibt man auf der
 * gleichen Seite, sodass die Live-Reihenfolge während des Votings
 * mehrfach angepasst werden kann.
 */
final class ResultsForm extends FormBase {

  public function __construct(
    private readonly ContestManager $contestManager,
    private readonly ScoringService $scoring,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('escbet.contest_manager'),
      $container->get('escbet.scoring'),
    );
  }

  public function getFormId(): string {
    return 'escbet_results_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $contest_id = NULL): array {
    $contest = $this->contestManager->load((int) $contest_id);
    $form_state->set('contest_id', (int) $contest->contest_id);

    $songs = $this->contestManager->loadSongs((int) $contest->contest_id);

    // Songs sortieren: bereits gesetzte actual_ranks aufsteigend zuerst,
    // unrangierte Songs danach nach Startnummer.
    $ranked = [];
    $unranked = [];
    foreach ($songs as $song) {
      $rank = (int) ($song->actual_rank ?? 0);
      if ($rank > 0) {
        $ranked[$rank] = $song;
      }
      else {
        $unranked[] = $song;
      }
    }
    ksort($ranked);
    $ordered_songs = array_values($ranked);
    foreach ($unranked as $song) {
      $ordered_songs[] = $song;
    }

    $form['#theme']    = 'escbet_results';
    $form['#songs']    = $ordered_songs;
    $form['#contest']  = $contest;

    // Hidden state: Song-Reihenfolge wird vom JS in dieses Feld geschrieben.
    $initial_order = array_map(fn($s) => (int) $s->song_id, $ordered_songs);
    $form['song_order'] = [
      '#type'          => 'hidden',
      '#default_value' => implode(',', $initial_order),
      '#attributes'    => ['data-escbet-song-order' => 'true'],
    ];

    $form['contest_id'] = [
      '#type'  => 'value',
      '#value' => (int) $contest->contest_id,
    ];

    $form['complete'] = [
      '#type'          => 'checkbox',
      '#title'         => $this->t('Wettbewerb als abgeschlossen markieren (Sieger-Trio in History aufnehmen)'),
      '#default_value' => (int) $contest->is_completed,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type'  => 'submit',
      '#value' => $this->t('Endergebnis speichern'),
      '#attributes' => ['class' => ['button', 'button--primary', 'escbet-save']],
    ];

    $form['#attached']['library'][] = 'escbet/place-bets';

    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $contest_id = (int) $form_state->get('contest_id');
    $raw        = (string) $form_state->getValue('song_order');
    $song_ids   = array_filter(array_map('intval', explode(',', $raw)));

    if (empty($song_ids)) {
      $form_state->setErrorByName('song_order', $this->t('Reihenfolge konnte nicht ermittelt werden.'));
      return;
    }

    $expected_ids = array_map(
      fn($s) => (int) $s->song_id,
      $this->contestManager->loadSongs($contest_id),
    );
    sort($expected_ids);
    $submitted = $song_ids;
    sort($submitted);
    if ($expected_ids !== $submitted) {
      $form_state->setErrorByName('song_order', $this->t('Die abgegebene Reihenfolge passt nicht zur aktuellen Songliste.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $contest_id = (int) $form_state->getValue('contest_id');
    $raw        = (string) $form_state->getValue('song_order');
    $song_ids   = array_values(array_filter(array_map('intval', explode(',', $raw))));

    // Reihenfolge -> actual_rank (1-basiert).
    $ranks = [];
    foreach ($song_ids as $idx => $song_id) {
      $ranks[$song_id] = $idx + 1;
    }

    $this->contestManager->saveResults($contest_id, $ranks);

    if ((bool) $form_state->getValue('complete')) {
      $podium = $this->scoring->getPodium($contest_id);
      $this->contestManager->complete($contest_id, $podium);
      $this->messenger()->addStatus($this->t('Wettbewerb als abgeschlossen markiert.'));
    }
    else {
      $this->messenger()->addStatus($this->t('Endrang-Reihenfolge gespeichert.'));
    }

    \Drupal::service('cache_tags.invalidator')->invalidateTags([
      'escbet_standings:' . $contest_id,
      'escbet_history',
    ]);

    // Bewusst auf derselben Seite bleiben, damit das Live-Voting
    // mehrfach aktualisiert werden kann.
    $form_state->setRedirectUrl(Url::fromRoute('escbet.admin.contest.results', ['contest_id' => $contest_id]));
  }

}
