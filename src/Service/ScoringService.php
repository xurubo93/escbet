<?php

declare(strict_types=1);

namespace Drupal\escbet\Service;

use Drupal\Core\Database\Connection;

/**
 * Berechnet die ESC-Tippspiel-Rangliste.
 *
 * Scoring: Summe der absoluten Differenzen |predicted_rank − actual_rank|
 * über alle Songs eines Wettbewerbs (Spearman footrule distance).
 * Der Tipper mit der geringsten Summe gewinnt.
 */
final class ScoringService {

  public function __construct(
    private readonly Connection $db,
  ) {}

  /**
   * Liefert die Rangliste eines Wettbewerbs.
   *
   * Solange noch keine Endränge eingetragen sind (actual_rank IS NULL für alle
   * Songs), wird die Liste der Teilnehmer mit total = NULL zurückgegeben.
   *
   * @return list<array{
   *   rank: int,
   *   tipper_id: int,
   *   tipper_name: string,
   *   uid: int,
   *   tipper_has_paid: bool,
   *   total: ?int,
   *   bets_submitted: bool,
   * }>
   */
  public function getRanking(int $contest_id): array {
    // 1) Endränge des Wettbewerbs laden (song_id => actual_rank).
    $actual = $this->db->select('escbet_songs', 's')
      ->fields('s', ['song_id', 'actual_rank'])
      ->condition('s.contest_id', $contest_id)
      ->execute()->fetchAllKeyed();
    $has_results = !empty(array_filter($actual, fn($r) => $r !== NULL));

    // 2) Alle Teilnehmer des Wettbewerbs.
    $tippers_q = $this->db->select('escbet_tippers', 't');
    $tippers_q->fields('t', ['tipper_id', 'tipper_name', 'uid']);
    $tippers_q->fields('ct', ['tipper_has_paid']);
    $tippers_q->join('escbet_contest_tippers', 'ct',
      'ct.tipper_id = t.tipper_id AND ct.contest_id = :cid',
      [':cid' => $contest_id]);
    $tippers_q->orderBy('t.tipper_name');
    $tippers = $tippers_q->execute()->fetchAll();

    if (empty($tippers)) {
      return [];
    }

    // 3) Anzahl abgegebener Tipps pro Tipper für diesen Wettbewerb.
    $submit_q = $this->db->select('escbet_tipps', 'et');
    $submit_q->addField('et', 'tipper_id');
    $submit_q->join('escbet_songs', 's', 's.song_id = et.song_id AND s.contest_id = :cid', [':cid' => $contest_id]);
    $submit_q->addExpression('COUNT(*)', 'cnt');
    $submit_q->groupBy('et.tipper_id');
    $submitted = $submit_q->execute()->fetchAllKeyed();

    // 4) Punkte (Summe |predicted - actual|) pro Tipper, falls Ergebnisse existieren.
    $points_by_tipper = [];
    if ($has_results) {
      $q = $this->db->select('escbet_tipps', 'et');
      $q->fields('et', ['tipper_id']);
      $q->join('escbet_songs', 's', 's.song_id = et.song_id AND s.contest_id = :cid', [':cid' => $contest_id]);
      $q->isNotNull('s.actual_rank');
      $q->addExpression('SUM(ABS(CAST(et.predicted_rank AS SIGNED) - CAST(s.actual_rank AS SIGNED)))', 'total');
      $q->groupBy('et.tipper_id');
      foreach ($q->execute()->fetchAll() as $row) {
        $points_by_tipper[(int) $row->tipper_id] = (int) $row->total;
      }
    }

    // 5) Zusammenführen und nach total (aufsteigend) sortieren.
    $rows = [];
    foreach ($tippers as $t) {
      $tid = (int) $t->tipper_id;
      $rows[] = [
        'tipper_id'       => $tid,
        'tipper_name'     => (string) $t->tipper_name,
        'uid'             => (int) $t->uid,
        'tipper_has_paid' => (bool) $t->tipper_has_paid,
        'total'           => $points_by_tipper[$tid] ?? NULL,
        'bets_submitted'  => ((int) ($submitted[$tid] ?? 0)) > 0,
        'rank'            => 0,
      ];
    }

    if ($has_results) {
      // Tipper ohne Punkte (kein Tipp) hinten anstellen.
      usort($rows, function ($a, $b) {
        $av = $a['total'] ?? PHP_INT_MAX;
        $bv = $b['total'] ?? PHP_INT_MAX;
        return $av <=> $bv;
      });
      $rank = 0;
      $prev = NULL;
      foreach ($rows as $i => &$row) {
        if ($row['total'] === NULL) {
          $row['rank'] = 0;
          continue;
        }
        if ($prev === NULL || $row['total'] !== $prev) {
          $rank = $i + 1;
        }
        $row['rank'] = $rank;
        $prev = $row['total'];
      }
      unset($row);
    }

    return $rows;
  }

  /**
   * Liefert das Sieger-Trio (1.-3. Platz) eines abgeschlossenen Wettbewerbs.
   *
   * @return array{1?: int, 2?: int, 3?: int}  Rang => tipper_id
   */
  public function getPodium(int $contest_id): array {
    $ranking = $this->getRanking($contest_id);
    $podium  = [];
    foreach ($ranking as $row) {
      if ($row['rank'] === 1 && !isset($podium[1])) {
        $podium[1] = $row['tipper_id'];
      }
      elseif ($row['rank'] === 2 && !isset($podium[2])) {
        $podium[2] = $row['tipper_id'];
      }
      elseif ($row['rank'] === 3 && !isset($podium[3])) {
        $podium[3] = $row['tipper_id'];
      }
    }
    return $podium;
  }

}
