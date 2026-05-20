<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class SongDeleteForm extends ConfirmFormBase {

  private ?object $song = NULL;

  public function __construct(
    private readonly ContestManager $contestManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.contest_manager'));
  }

  public function getFormId(): string {
    return 'escbet_song_delete_form';
  }

  public function getQuestion(): \Drupal\Core\StringTranslation\TranslatableMarkup {
    return $this->t('Song "@a — @t" wirklich löschen?', [
      '@a' => $this->song?->artist ?? '',
      '@t' => $this->song?->title ?? '',
    ]);
  }

  public function getCancelUrl(): Url {
    return Url::fromRoute('escbet.admin.songs.list', [
      'contest_id' => $this->song?->contest_id ?? 0,
    ]);
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $song_id = NULL): array {
    $this->song = $this->contestManager->loadSong((int) $song_id);
    $form_state->set('song_id', (int) $song_id);
    $form_state->set('contest_id', (int) $this->song->contest_id);
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->contestManager->deleteSong((int) $form_state->get('song_id'));
    $this->messenger()->addStatus($this->t('Song gelöscht.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
