<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Drupal\escbet\Service\TipperManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Drag-and-Drop-Formular für die Tipp-Abgabe.
 *
 * Wird von zwei Routen verwendet:
 * - /escbet/tipps                           (eigene Tipps)
 * - /escbet/admin/contest/{cid}/tipper/{tid}/tipps  (Admin bearbeitet andere)
 */
final class PlaceBetsForm extends FormBase {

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
    return 'escbet_place_bets_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $contest_id = NULL, ?int $tipper_id = NULL): array {
    // Wettbewerb bestimmen.
    $contest = $contest_id
      ? $this->contestManager->load($contest_id)
      : $this->contestManager->loadActive();

    if ($contest === NULL) {
      $form['msg'] = ['#markup' => '<p>' . $this->t('Aktuell ist kein ESC-Wettbewerb konfiguriert.') . '</p>'];
      return $form;
    }

    // Tipper bestimmen.
    $is_admin_edit = $tipper_id !== NULL;
    if ($is_admin_edit) {
      $tipper = $this->tipperManager->load($tipper_id);
    }
    else {
      $uid = (int) $this->currentUser()->id();
      $tipper = $this->tipperManager->loadByUid($uid);
      if ($tipper === NULL) {
        $form['msg'] = [
          '#markup' => '<p>' . $this->t('Du bist noch nicht als Teilnehmer registriert. Bitte beim Administrator melden.') . '</p>',
        ];
        return $form;
      }
    }

    $songs = $this->contestManager->loadSongs((int) $contest->contest_id);
    if (empty($songs)) {
      $form['msg'] = ['#markup' => '<p>' . $this->t('Für diesen Wettbewerb sind noch keine Songs erfasst.') . '</p>'];
      return $form;
    }

    // Lock-Status (für Nicht-Admin).
    $lock = $this->contestManager->getLockState($contest);
    $locked = !$is_admin_edit && $lock['locked'];

    // Existierende Tipps laden -> song_id => rank/note.
    $tipps    = $this->tipperManager->loadTipps((int) $tipper->tipper_id, (int) $contest->contest_id);
    $rank_map = [];
    $note_map = [];
    foreach ($tipps as $song_id => $tipp) {
      $rank_map[(int) $song_id] = (int) $tipp->predicted_rank;
      $note_map[(int) $song_id] = (string) ($tipp->note ?? '');
    }

    // Songs in Tipp-Reihenfolge bringen (vorhandene Tipps an Position rank, neue ans Ende).
    $ordered = [];
    $unranked = [];
    foreach ($songs as $song) {
      if (isset($rank_map[(int) $song->song_id]) && $rank_map[(int) $song->song_id] > 0) {
        $ordered[$rank_map[(int) $song->song_id]] = $song;
      }
      else {
        $unranked[] = $song;
      }
    }
    ksort($ordered);
    $ordered_songs = array_values($ordered);
    foreach ($unranked as $song) {
      $ordered_songs[] = $song;
    }

    $form['#theme'] = 'escbet_place_bets';
    $form['#songs']       = $ordered_songs;
    $form['#contest']     = $contest;
    $form['#locked']      = $locked;
    $form['#lock_reason'] = $lock['reason'];
    $form['#notes']       = $note_map;

    // Pro-Song Notizfelder (werden im Template hinter dem 📝-Icon ausgeklappt).
    $form['notes'] = ['#tree' => TRUE];
    foreach ($ordered_songs as $song) {
      $sid = (int) $song->song_id;
      $form['notes'][$sid] = [
        '#type'          => 'textarea',
        '#title'         => $this->t('Notiz zu @c – @t', ['@c' => $song->country, '@t' => $song->title]),
        '#title_display' => 'invisible',
        '#default_value' => $note_map[$sid] ?? '',
        '#rows'          => 3,
        '#maxlength'     => 500,
        '#attributes'    => [
          'class'       => ['escbet-note__textarea'],
          'maxlength'   => 500,
          'placeholder' => (string) $this->t('Deine Notiz (max. 500 Zeichen)…'),
        ],
        '#disabled'      => $locked,
      ];
    }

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
    $form['tipper_id'] = [
      '#type'  => 'value',
      '#value' => (int) $tipper->tipper_id,
    ];

    if (!$locked) {
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['submit'] = [
        '#type'  => 'submit',
        '#value' => $this->t('Tipps speichern'),
        '#attributes' => ['class' => ['button', 'button--primary', 'escbet-save']],
      ];
    }

    // SortableJS-Bibliothek + Wrapper anhängen.
    $form['#attached']['library'][] = 'escbet/place-bets';

    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $contest_id = (int) $form_state->getValue('contest_id');
    $raw        = (string) $form_state->getValue('song_order');
    $song_ids   = array_filter(array_map('intval', explode(',', $raw)));

    if (empty($song_ids)) {
      $form_state->setErrorByName('song_order', $this->t('Reihenfolge konnte nicht ermittelt werden.'));
      return;
    }

    // Sanity-Check: gehören die IDs zum Wettbewerb und sind alle Songs enthalten?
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
    $tipper_id  = (int) $form_state->getValue('tipper_id');
    $contest_id = (int) $form_state->getValue('contest_id');
    $raw        = (string) $form_state->getValue('song_order');
    $song_ids   = array_values(array_filter(array_map('intval', explode(',', $raw))));

    // Reihenfolge -> predicted_rank (1-basiert).
    $tipps = [];
    foreach ($song_ids as $idx => $song_id) {
      $tipps[$song_id] = $idx + 1;
    }

    $notes_raw = $form_state->getValue('notes') ?? [];
    $notes = [];
    foreach ($notes_raw as $song_id => $note) {
      $notes[(int) $song_id] = trim((string) $note);
    }

    $this->tipperManager->saveTipps($tipper_id, $tipps, $notes);

    $this->messenger()->addStatus($this->t('Deine Tipps wurden gespeichert.'));

    \Drupal::service('cache_tags.invalidator')
      ->invalidateTags(['escbet_standings:' . $contest_id]);

    $form_state->setRedirectUrl(Url::fromRoute('escbet.standings', ['contest_id' => $contest_id]));
  }

}
