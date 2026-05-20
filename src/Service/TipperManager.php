<?php

declare(strict_types=1);

namespace Drupal\escbet\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\escbet\Exception\EscbetNotFoundException;

/**
 * Verwaltet ESC-Tipper und deren Tipps.
 */
final class TipperManager {

  public function __construct(
    private readonly Connection $db,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  // ================================================================== //
  // Tipper                                                               //
  // ================================================================== //

  public function load(int $tipper_id): object {
    $row = $this->db->select('escbet_tippers', 't')
      ->fields('t')
      ->condition('t.tipper_id', $tipper_id)
      ->execute()->fetchObject();
    if (!$row) {
      throw new EscbetNotFoundException("Tipper #$tipper_id nicht gefunden.");
    }
    return $row;
  }

  public function loadByUid(int $uid): ?object {
    if ($uid === 0) {
      return NULL;
    }
    return $this->db->select('escbet_tippers', 't')
      ->fields('t')
      ->condition('t.uid', $uid)
      ->execute()->fetchObject() ?: NULL;
  }

  /**
   * @return object[]
   */
  public function loadAll(): array {
    return $this->db->select('escbet_tippers', 't')
      ->fields('t')
      ->orderBy('t.tipper_name')
      ->execute()->fetchAll();
  }

  /**
   * @return array<int, string>
   */
  public function getOptions(): array {
    $options = [];
    foreach ($this->loadAll() as $row) {
      $options[(int) $row->tipper_id] = $row->tipper_name;
    }
    return $options;
  }

  public function create(int $uid, string $name): int {
    if ($uid > 0) {
      $existing = $this->loadByUid($uid);
      if ($existing) {
        return (int) $existing->tipper_id;
      }
    }
    $now = \Drupal::time()->getRequestTime();
    return (int) $this->db->insert('escbet_tippers')
      ->fields([
        'uid'         => $uid,
        'tipper_name' => $name,
        'created'     => $now,
        'changed'     => $now,
      ])
      ->execute();
  }

  public function update(int $tipper_id, string $name, int $uid): void {
    $this->db->update('escbet_tippers')
      ->fields([
        'tipper_name' => $name,
        'uid'         => $uid,
        'changed'     => \Drupal::time()->getRequestTime(),
      ])
      ->condition('tipper_id', $tipper_id)
      ->execute();
  }

  public function delete(int $tipper_id): void {
    $this->db->delete('escbet_tipps')->condition('tipper_id', $tipper_id)->execute();
    $this->db->delete('escbet_contest_tippers')->condition('tipper_id', $tipper_id)->execute();
    $this->db->delete('escbet_tippers')->condition('tipper_id', $tipper_id)->execute();
  }

  // ================================================================== //
  // Tipps                                                                //
  // ================================================================== //

  /**
   * Tipps eines Tippers für einen Wettbewerb, indiziert nach song_id.
   *
   * @return array<int, object>  song_id => Tipp-Datensatz
   */
  public function loadTipps(int $tipper_id, int $contest_id): array {
    $q = $this->db->select('escbet_tipps', 'et');
    $q->fields('et');
    $q->join('escbet_songs', 's', 's.song_id = et.song_id AND s.contest_id = :cid', [':cid' => $contest_id]);
    $q->condition('et.tipper_id', $tipper_id);
    return $q->execute()->fetchAllAssoc('song_id');
  }

  /**
   * Speichert die komplette Reihenfolge eines Tippers für einen Wettbewerb.
   * Wird als Permutation aller Songs des Wettbewerbs erwartet.
   *
   * @param array<int, int>    $song_id_to_rank  song_id => predicted_rank
   * @param array<int, string> $song_id_to_note  song_id => persönliche Notiz
   */
  public function saveTipps(int $tipper_id, array $song_id_to_rank, array $song_id_to_note = []): void {
    $now = \Drupal::time()->getRequestTime();

    $txn = $this->db->startTransaction();
    try {
      foreach ($song_id_to_rank as $song_id => $rank) {
        $song_id = (int) $song_id;
        $rank    = (int) $rank;
        $note    = (string) ($song_id_to_note[$song_id] ?? '');
        if (mb_strlen($note) > 500) {
          $note = mb_substr($note, 0, 500);
        }
        $this->db->merge('escbet_tipps')
          ->keys(['tipper_id' => $tipper_id, 'song_id' => $song_id])
          ->insertFields([
            'tipper_id'      => $tipper_id,
            'song_id'        => $song_id,
            'predicted_rank' => $rank,
            'note'           => $note,
            'created'        => $now,
            'changed'        => $now,
          ])
          ->updateFields([
            'predicted_rank' => $rank,
            'note'           => $note,
            'changed'        => $now,
          ])
          ->execute();
      }
    }
    catch (\Throwable $e) {
      $txn->rollBack();
      throw $e;
    }
  }

}
