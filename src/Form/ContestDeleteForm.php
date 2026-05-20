<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\ContestManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirm-Form: Wettbewerb löschen.
 */
final class ContestDeleteForm extends ConfirmFormBase {

  private ?object $contest = NULL;

  public function __construct(
    private readonly ContestManager $contestManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.contest_manager'));
  }

  public function getFormId(): string {
    return 'escbet_contest_delete_form';
  }

  public function getQuestion(): \Drupal\Core\StringTranslation\TranslatableMarkup {
    return $this->t('Wettbewerb "@n" wirklich löschen?', ['@n' => $this->contest?->contest_name ?? '']);
  }

  public function getDescription(): \Drupal\Core\StringTranslation\TranslatableMarkup {
    return $this->t('Alle Songs, Tipps und Teilnahmen werden ebenfalls entfernt. Diese Aktion ist nicht umkehrbar.');
  }

  public function getCancelUrl(): Url {
    return Url::fromRoute('escbet.admin.contest.list');
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $contest_id = NULL): array {
    $this->contest = $this->contestManager->load((int) $contest_id);
    $form_state->set('contest_id', (int) $contest_id);
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $contest_id = (int) $form_state->get('contest_id');
    $this->contestManager->delete($contest_id);
    $this->messenger()->addStatus($this->t('Wettbewerb gelöscht.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
