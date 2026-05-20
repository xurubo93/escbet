<?php

declare(strict_types=1);

namespace Drupal\escbet\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\escbet\Exception\EscbetNotFoundException;

/**
 * CRUD-Service für ESC-Wettbewerbe und deren Songs.
 */
final class ContestManager {

  public function __construct(
    private readonly Connection $db,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  // ------------------------------------------------------------------ //
  // Contest                                                             //
  // ------------------------------------------------------------------ //

  public function load(int $contest_id): object {
    $row = $this->db->select('escbet_contest', 'c')
      ->fields('c')
      ->condition('c.contest_id', $contest_id)
      ->execute()->fetchObject();
    if (!$row) {
      throw new EscbetNotFoundException("Wettbewerb #$contest_id nicht gefunden.");
    }
    return $row;
  }

  /**
   * Lädt den aktiven Wettbewerb (laut Settings) oder NULL.
   */
  public function loadActive(): ?object {
    $id = (int) $this->configFactory->get('escbet.settings')->get('default_contest');
    if ($id === 0) {
      // Fallback: jüngsten Wettbewerb laden
      $id = (int) $this->db->select('escbet_contest', 'c')
        ->fields('c', ['contest_id'])
        ->orderBy('c.contest_year', 'DESC')
        ->range(0, 1)
        ->execute()->fetchField();
      if ($id === 0) {
        return NULL;
      }
    }
    try {
      return $this->load($id);
    }
    catch (EscbetNotFoundException) {
      return NULL;
    }
  }

  /**
   * @return object[] Alle Wettbewerbe, neueste zuerst.
   */
  public function loadAll(): array {
    return $this->db->select('escbet_contest', 'c')
      ->fields('c')
      ->orderBy('c.contest_year', 'DESC')
      ->execute()->fetchAll();
  }

  /**
   * @return array<int, string> contest_id => contest_name
   */
  public function getOptions(): array {
    $options = [];
    foreach ($this->loadAll() as $row) {
      $options[(int) $row->contest_id] = $row->contest_name;
    }
    return $options;
  }

  public function create(array $values): int {
    $now = \Drupal::time()->getRequestTime();
    return (int) $this->db->insert('escbet_contest')
      ->fields([
        'contest_year' => (int) $values['contest_year'],
        'contest_name' => (string) $values['contest_name'],
        'host_country' => (string) ($values['host_country'] ?? ''),
        'host_city'    => (string) ($values['host_city'] ?? ''),
        'contest_date' => (string) $values['contest_date'],
        'is_active'    => (int) ($values['is_active'] ?? 0),
        'uid'          => (int) $this->currentUser->id(),
        'created'      => $now,
        'changed'      => $now,
      ])
      ->execute();
  }

  public function update(int $contest_id, array $values): void {
    $this->db->update('escbet_contest')
      ->fields([
        'contest_year' => (int) $values['contest_year'],
        'contest_name' => (string) $values['contest_name'],
        'host_country' => (string) ($values['host_country'] ?? ''),
        'host_city'    => (string) ($values['host_city'] ?? ''),
        'contest_date' => (string) $values['contest_date'],
        'is_active'    => (int) ($values['is_active'] ?? 0),
        'changed'      => \Drupal::time()->getRequestTime(),
      ])
      ->condition('contest_id', $contest_id)
      ->execute();
  }

  public function delete(int $contest_id): void {
    $song_ids = $this->db->select('escbet_songs', 's')
      ->fields('s', ['song_id'])
      ->condition('s.contest_id', $contest_id)
      ->execute()->fetchCol();

    if (!empty($song_ids)) {
      $this->db->delete('escbet_tipps')
        ->condition('song_id', $song_ids, 'IN')
        ->execute();
    }
    $this->db->delete('escbet_songs')->condition('contest_id', $contest_id)->execute();
    $this->db->delete('escbet_contest_tippers')->condition('contest_id', $contest_id)->execute();
    $this->db->delete('escbet_contest')->condition('contest_id', $contest_id)->execute();

    \Drupal::service('cache_tags.invalidator')
      ->invalidateTags(['escbet_standings:' . $contest_id]);
  }

  // ------------------------------------------------------------------ //
  // Songs                                                                //
  // ------------------------------------------------------------------ //

  public function loadSong(int $song_id): object {
    $row = $this->db->select('escbet_songs', 's')
      ->fields('s')
      ->condition('s.song_id', $song_id)
      ->execute()->fetchObject();
    if (!$row) {
      throw new EscbetNotFoundException("Song #$song_id nicht gefunden.");
    }
    return $row;
  }

  /**
   * @return object[]
   */
  public function loadSongs(int $contest_id): array {
    return $this->db->select('escbet_songs', 's')
      ->fields('s')
      ->condition('s.contest_id', $contest_id)
      ->orderBy('s.running_order')
      ->orderBy('s.song_id')
      ->execute()->fetchAll();
  }

  public function createSong(int $contest_id, array $values): int {
    $now = \Drupal::time()->getRequestTime();
    return (int) $this->db->insert('escbet_songs')
      ->fields([
        'contest_id'    => $contest_id,
        'running_order' => (int) ($values['running_order'] ?? 0),
        'country'       => (string) ($values['country'] ?? ''),
        'country_code'  => (string) ($values['country_code'] ?? ''),
        'artist'        => (string) ($values['artist'] ?? ''),
        'title'         => (string) ($values['title'] ?? ''),
        'created'       => $now,
        'changed'       => $now,
      ])
      ->execute();
  }

  public function updateSong(int $song_id, array $values): void {
    $this->db->update('escbet_songs')
      ->fields([
        'running_order' => (int) ($values['running_order'] ?? 0),
        'country'       => (string) ($values['country'] ?? ''),
        'country_code'  => (string) ($values['country_code'] ?? ''),
        'artist'        => (string) ($values['artist'] ?? ''),
        'title'         => (string) ($values['title'] ?? ''),
        'changed'       => \Drupal::time()->getRequestTime(),
      ])
      ->condition('song_id', $song_id)
      ->execute();
  }

  public function deleteSong(int $song_id): void {
    $this->db->delete('escbet_tipps')->condition('song_id', $song_id)->execute();
    $this->db->delete('escbet_songs')->condition('song_id', $song_id)->execute();
  }

  /**
   * Speichert das Endergebnis (actual_rank je Song).
   *
   * @param array<int, int> $ranks  song_id => actual_rank
   */
  public function saveResults(int $contest_id, array $ranks): void {
    foreach ($ranks as $song_id => $rank) {
      $rank = (int) $rank;
      $this->db->update('escbet_songs')
        ->fields([
          'actual_rank' => $rank > 0 ? $rank : NULL,
          'changed'     => \Drupal::time()->getRequestTime(),
        ])
        ->condition('song_id', (int) $song_id)
        ->condition('contest_id', $contest_id)
        ->execute();
    }

    \Drupal::service('cache_tags.invalidator')
      ->invalidateTags(['escbet_standings:' . $contest_id]);
  }

  /**
   * Markiert den Wettbewerb als abgeschlossen und speichert das Sieger-Trio.
   *
   * @param array{1?: int, 2?: int, 3?: int} $podium  Rang => tipper_id
   */
  public function complete(int $contest_id, array $podium): void {
    $this->db->update('escbet_contest')
      ->fields([
        'is_completed'     => 1,
        'winner_tipper_id' => isset($podium[1]) ? (int) $podium[1] : NULL,
        'second_tipper_id' => isset($podium[2]) ? (int) $podium[2] : NULL,
        'third_tipper_id'  => isset($podium[3]) ? (int) $podium[3] : NULL,
        'changed'          => \Drupal::time()->getRequestTime(),
      ])
      ->condition('contest_id', $contest_id)
      ->execute();

    \Drupal::service('cache_tags.invalidator')
      ->invalidateTags(['escbet_standings:' . $contest_id]);
  }

  // ------------------------------------------------------------------ //
  // Teilnehmer                                                           //
  // ------------------------------------------------------------------ //

  /**
   * @return object[]  Felder: tipper_id, tipper_name, uid, tipper_has_paid, payment_note
   */
  public function loadTippers(int $contest_id): array {
    $q = $this->db->select('escbet_tippers', 'et');
    $q->fields('et', ['tipper_id', 'tipper_name', 'uid']);
    $q->fields('ect', ['tipper_has_paid', 'payment_note', 'confirmed_date']);
    $q->join('escbet_contest_tippers', 'ect',
      'ect.tipper_id = et.tipper_id AND ect.contest_id = :cid',
      [':cid' => $contest_id]);
    $q->orderBy('et.tipper_name');
    return $q->execute()->fetchAll();
  }

  public function addTipper(int $contest_id, int $tipper_id): void {
    $this->db->merge('escbet_contest_tippers')
      ->keys(['contest_id' => $contest_id, 'tipper_id' => $tipper_id])
      ->insertFields([
        'contest_id'      => $contest_id,
        'tipper_id'       => $tipper_id,
        'tipper_has_paid' => 0,
        'created'         => \Drupal::time()->getRequestTime(),
      ])
      ->execute();
  }

  public function removeTipper(int $contest_id, int $tipper_id): void {
    $this->db->delete('escbet_contest_tippers')
      ->condition('contest_id', $contest_id)
      ->condition('tipper_id', $tipper_id)
      ->execute();
  }

  public function setPaymentStatus(
    int $contest_id,
    int $tipper_id,
    bool $paid,
    ?string $note = NULL,
  ): void {
    $fields = ['tipper_has_paid' => (int) $paid];
    if ($paid) {
      $fields['confirmed_by_uid'] = (int) $this->currentUser->id();
      $fields['confirmed_date']   = \Drupal::time()->getRequestTime();
    }
    if ($note !== NULL) {
      $fields['payment_note'] = $note;
    }
    $this->db->update('escbet_contest_tippers')
      ->fields($fields)
      ->condition('contest_id', $contest_id)
      ->condition('tipper_id', $tipper_id)
      ->execute();

    \Drupal::service('cache_tags.invalidator')
      ->invalidateTags(['escbet_standings:' . $contest_id]);
  }

  // ------------------------------------------------------------------ //
  // Lockdown                                                             //
  // ------------------------------------------------------------------ //

  /**
   * Prüft, ob der Tipp-Zeitraum für einen Wettbewerb gesperrt ist.
   *
   * @return array{locked: bool, reason: string}
   */
  public function getLockState(object $contest): array {
    if ((int) $contest->is_completed === 1) {
      return ['locked' => TRUE, 'reason' => (string) t('Wettbewerb ist abgeschlossen.')];
    }
    if ($contest->contest_date === '') {
      return ['locked' => FALSE, 'reason' => ''];
    }
    $minutes = (int) $this->configFactory->get('escbet.settings')->get('betting_closes_minutes_after_start');
    $start_ts = strtotime((string) $contest->contest_date);
    if ($start_ts === FALSE) {
      return ['locked' => FALSE, 'reason' => ''];
    }
    $deadline = $start_ts + ($minutes * 60);
    if (\Drupal::time()->getRequestTime() >= $deadline) {
      return [
        'locked' => TRUE,
        'reason' => (string) t('Tipp-Abgabe gesperrt seit @t (Voting läuft).', [
          '@t' => \Drupal::service('date.formatter')->format($deadline, 'short'),
        ]),
      ];
    }
    return ['locked' => FALSE, 'reason' => ''];
  }

}
