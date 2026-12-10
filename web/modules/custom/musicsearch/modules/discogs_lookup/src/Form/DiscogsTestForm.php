<?php

declare(strict_types=1);

namespace Drupal\discogs_lookup\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\discogs_lookup\DiscogsLookupService;
use Drupal\musicsearch\MusicProviderInterface;

/**
 * Provides a temporary form for testing the Discogs API.
 */
class DiscogsTestForm extends FormBase {

  public function __construct(
    protected readonly DiscogsLookupService $discogsLookup,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'discogs_test_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['query'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Search Discogs'),
      '#required' => TRUE,
    ];

    $form['type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Music type'),
      '#options' => [
        MusicProviderInterface::TYPE_ALBUM => $this->t('Album'),
        MusicProviderInterface::TYPE_ARTIST => $this->t('Artist'),
        MusicProviderInterface::TYPE_SONG => $this->t('Song'),
      ],
      '#default_value' => MusicProviderInterface::TYPE_ARTIST,
      '#required' => TRUE,
    ];

    $form['discogs_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Discogs ID'),
      '#description' => $this->t('Enter an ID to retrieve detailed information.'),
    ];

    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Search'),
    ];

    $results = $form_state->get('results');

    if ($results !== NULL) {
      $form['results'] = [
        '#type' => 'item',
        '#title' => $this->t('API response'),
        'data' => [
          '#type' => 'html_tag',
          '#tag' => 'pre',
          '#plain_text' => print_r($results, TRUE),
        ],
      ];
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $query = $form_state->getValue('query');
    $type = $form_state->getValue('type');
    $id = trim($form_state->getValue('discogs_id'));

    if ($id !== '') {
      $results = $this->discogsLookup->getDetails($id, $type);
    }
    else {
      $results = $this->discogsLookup->search($query, $type, 10);
    }

    $form_state->set('results', $results);
    $form_state->setRebuild(TRUE);
  }

}
