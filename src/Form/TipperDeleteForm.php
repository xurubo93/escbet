<?php

declare(strict_types=1);

namespace Drupal\escbet\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\escbet\Service\TipperManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class TipperDeleteForm extends ConfirmFormBase {

  private ?object $tipper = NULL;

  public function __construct(
    private readonly TipperManager $tipperManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('escbet.tipper_manager'));
  }

  public function getFormId(): string {
    return 'escbet_tipper_delete_form';
  }

  public function getQuestion(): \Drupal\Core\StringTranslation\TranslatableMarkup {
    return $this->t('Teilnehmer "@n" wirklich löschen?', ['@n' => $this->tipper?->tipper_name ?? '']);
  }

  public function getDescription(): \Drupal\Core\StringTranslation\TranslatableMarkup {
    return $this->t('Alle Tipps und Teilnahmen dieses Tippers werden ebenfalls entfernt.');
  }

  public function getCancelUrl(): Url {
    return Url::fromRoute('escbet.admin.tippers.list');
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $tipper_id = NULL): array {
    $this->tipper = $this->tipperManager->load((int) $tipper_id);
    $form_state->set('tipper_id', (int) $tipper_id);
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->tipperManager->delete((int) $form_state->get('tipper_id'));
    $this->messenger()->addStatus($this->t('Teilnehmer gelöscht.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
