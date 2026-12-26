<?php

declare(strict_types=1);

namespace Drupal\maroc_olympique\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Edits the countdown target stored in maroc_olympique.settings.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'maroc_olympique_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['maroc_olympique.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('maroc_olympique.settings');
    $form['games'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Games'),
      '#default_value' => $config->get('countdown.games'),
      '#required' => TRUE,
    ];
    $form['date'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Opening date'),
      '#description' => $this->t('ISO 8601 date with time zone, for example 2028-07-14T00:00:00-07:00.'),
      '#default_value' => $config->get('countdown.date'),
      '#required' => TRUE,
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (strtotime((string) $form_state->getValue('date')) === FALSE) {
      $form_state->setErrorByName('date', $this->t('The date is not valid.'));
    }
    parent::validateForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('maroc_olympique.settings')
      ->set('countdown.games', $form_state->getValue('games'))
      ->set('countdown.date', $form_state->getValue('date'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
