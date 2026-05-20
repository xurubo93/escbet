<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Paste-Import: Songs als TSV/CSV einlesen.
 *
 * Erwartetes Format pro Zeile (Trennzeichen Tab oder Semikolon):
 *   Startnr  Ländercode  Land  Künstler:in  Titel
 *
 * Optional: 4 Spalten ohne Startnummer (Startnr wird per Zeilenindex vergeben).
 * Leerzeilen und Kommentarzeilen (mit "#") werden ignoriert.
 */
final class SongImportForm extends FormBase {

  public function __construct(
    private readonly ContestManager $contestManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.contest_manager'));
  }

  public function getFormId(): string {
    return 'escbet_song_import_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $contest_id = NULL): array {
    $contest = $this->contestManager->load((int) $contest_id);
    $form_state->set('contest_id', (int) $contest->contest_id);

    $existing = count($this->contestManager->loadSongs((int) $contest->contest_id));

    $form['info'] = [
      '#markup' =>
        '<h2>' . $this->t('Songs importieren – @n', ['@n' => $contest->contest_name]) . '</h2>' .
        '<p>' . $this->t('Aktuell sind <strong>@n</strong> Songs in diesem Wettbewerb erfasst.', ['@n' => $existing]) . '</p>',
    ];

    $form['help'] = [
      '#type'  => 'details',
      '#title' => $this->t('Format-Hinweise'),
      '#open'  => $existing === 0,
    ];
    $form['help']['text'] = [
      '#markup' =>
        '<p>' . $this->t('Eine Zeile pro Song. Trennzeichen: Tab (z. B. aus Excel/Google Sheets) oder Semikolon.') . '</p>' .
        '<p><strong>' . $this->t('5 Spalten (mit Startnummer):') . '</strong><br>' .
        '<code>Startnr&nbsp;&nbsp;Ländercode&nbsp;&nbsp;Land&nbsp;&nbsp;Künstler:in&nbsp;&nbsp;Titel</code></p>' .
        '<p><strong>' . $this->t('4 Spalten (Startnr automatisch vom Zeilenindex):') . '</strong><br>' .
        '<code>Ländercode&nbsp;&nbsp;Land&nbsp;&nbsp;Künstler:in&nbsp;&nbsp;Titel</code></p>' .
        '<p>' . $this->t('Beispiel:') . '</p>' .
        '<pre>1' . "\t" . 'NO' . "\t" . 'Norway' . "\t" . 'Kyle Alessandro' . "\t" . 'Lighter
2' . "\t" . 'LU' . "\t" . 'Luxembourg' . "\t" . 'Laura Thorn' . "\t" . 'La poupée monte le son</pre>',
    ];

    $form['data'] = [
      '#type'        => 'textarea',
      '#title'       => $this->t('Song-Daten'),
      '#rows'        => 16,
      '#required'    => TRUE,
      '#attributes'  => ['style' => 'font-family: monospace;'],
      '#description' => $this->t('Pro Zeile ein Song. Leerzeilen und Zeilen, die mit # beginnen, werden ignoriert.'),
    ];

    $form['replace_existing'] = [
      '#type'          => 'checkbox',
      '#title'         => $this->t('Bestehende Songs vor Import löschen'),
      '#description'   => $this->t('Achtung: löscht auch alle bisherigen Tipps zu diesen Songs.'),
      '#default_value' => 0,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type'  => 'submit',
      '#value' => $this->t('Importieren'),
    ];
    $form['actions']['cancel'] = [
      '#type'  => 'link',
      '#title' => $this->t('Abbrechen'),
      '#url'   => Url::fromRoute('escbet.admin.songs.list', ['contest_id' => $contest->contest_id]),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $rows = $this->parse((string) $form_state->getValue('data'));
    if (empty($rows)) {
      $form_state->setErrorByName('data', $this->t('Keine gültigen Zeilen erkannt.'));
      return;
    }
    foreach ($rows as $i => $row) {
      if (trim((string) $row['country']) === '' || trim((string) $row['artist']) === '' || trim((string) $row['title']) === '') {
        $form_state->setErrorByName('data', $this->t('Zeile @n: Land, Künstler:in und Titel sind Pflicht.', ['@n' => $i + 1]));
        return;
      }
    }
    $form_state->set('parsed_rows', $rows);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $contest_id = (int) $form_state->get('contest_id');
    $rows       = $form_state->get('parsed_rows') ?? [];
    $replace    = (bool) $form_state->getValue('replace_existing');

    if ($replace) {
      foreach ($this->contestManager->loadSongs($contest_id) as $s) {
        $this->contestManager->deleteSong((int) $s->song_id);
      }
    }

    foreach ($rows as $row) {
      $this->contestManager->createSong($contest_id, [
        'running_order' => (int) $row['running_order'],
        'country'       => trim((string) $row['country']),
        'country_code'  => strtoupper(trim((string) $row['country_code'])),
        'artist'        => trim((string) $row['artist']),
        'title'         => trim((string) $row['title']),
      ]);
    }

    $this->messenger()->addStatus($this->t('@n Songs importiert.', ['@n' => count($rows)]));
    $form_state->setRedirectUrl(Url::fromRoute('escbet.admin.songs.list', ['contest_id' => $contest_id]));
  }

  /**
   * Zerlegt den eingegebenen Text in strukturierte Song-Zeilen.
   *
   * @return list<array{
   *   running_order: int,
   *   country_code: string,
   *   country: string,
   *   artist: string,
   *   title: string,
   * }>
   */
  private function parse(string $input): array {
    $rows = [];
    $idx  = 0;
    foreach (preg_split("/\r\n|\n|\r/", $input) as $line) {
      $line = trim($line);
      if ($line === '' || str_starts_with($line, '#')) {
        continue;
      }
      // Erkenne Trennzeichen: Tab bevorzugt, sonst Semikolon.
      $delim = str_contains($line, "\t") ? "\t" : ';';
      $cols  = array_map('trim', explode($delim, $line));

      if (count($cols) === 5) {
        $rows[] = [
          'running_order' => (int) $cols[0],
          'country_code'  => $cols[1],
          'country'       => $cols[2],
          'artist'        => $cols[3],
          'title'         => $cols[4],
        ];
      }
      elseif (count($cols) === 4) {
        $idx++;
        $rows[] = [
          'running_order' => $idx,
          'country_code'  => $cols[0],
          'country'       => $cols[1],
          'artist'        => $cols[2],
          'title'         => $cols[3],
        ];
      }
      // Zeilen mit anderer Spaltenzahl werden stillschweigend ignoriert.
    }
    return $rows;
  }

}
