<?php

declare(strict_types=1);

namespace Drupal\spotify_lookup\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;


/**
 * Provides a configuration form for Spotify API credentials.
 */
class SpotifySettingsForm extends ConfigFormBase {
  public function getFormId(): string {
    return 'spotify_lookup_settings';
  }

  public function getEditableConfigNames(): array {
    return ['spotify_lookup.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    // Creates the form for client id in spotify setting
    $form['client_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Client ID'),
      '#description' => $this->t('Enter the Client ID of the Spotify lookup service.'),
      '#config_target' => 'spotify_lookup.settings:client_id',
      '#required' => TRUE,
    ];

    // Creates the form for client secret in spotify settings
    $form['client_secret'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Client Secret'),
      '#description' => $this->t('Enter the Client Secret of the Spotify lookup service.'),
      '#config_target' => 'spotify_lookup.settings:client_secret',
      '#required' => TRUE,
    ];
    return parent::buildForm($form, $form_state);
  }
}



