<?php

declare(strict_types=1);

namespace Drupal\discogs_lookup\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\RedundantEditableConfigNamesTrait;

/**
 * Configuration form for the Discogs API.
 */
class DiscogsLookupForm extends ConfigFormBase {

  use RedundantEditableConfigNamesTrait;

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'discogs_lookup_configuration_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['api_key'] = [
      '#type' => 'key_select',
      '#title' => $this->t('Discogs API token'),
      '#description' => $this->t('Enter your Discogs personal access token.'),
      '#config_target' => 'discogs_lookup.settings:api_key',
    ];

    return parent::buildForm($form, $form_state);
  }

}
