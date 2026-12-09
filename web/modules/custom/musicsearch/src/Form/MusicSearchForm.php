<?php

declare(strict_types=1);

namespace Drupal\musicsearch\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\musicsearch\MusicImportService;
use Drupal\musicsearch\MusicProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Provides a music search form.
 */
class MusicSearchForm extends FormBase {

  public function __construct(
    protected MusicImportService $musicImportService,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get(MusicImportService::class));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'musicsearch_search_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(
    array $form,
    FormStateInterface $form_state,
  ): array {

    $form['query'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Search for music'),
      '#required' => TRUE,
    ];

    $form['type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Music type'),
      '#options' => [
        MusicProviderInterface::TYPE_ALBUM => $this->t('Album'),
        MusicProviderInterface::TYPE_SONG => $this->t('Song'),
        MusicProviderInterface::TYPE_ARTIST => $this->t('Artist'),
      ],
      '#default_value' => MusicProviderInterface::TYPE_ALBUM,
      '#required' => TRUE,
    ];

    $options = [];
    foreach ($form_state->get('results') ?? [] as $result) {
      $options[$result['id']] = $result['title'];
    }

    if ($options !== []) {
      $form['selected_result'] = [
        '#type' => 'radios',
        '#title' => $this->t('Search results'),
        '#options' => $options,
      ];
    }

    $album = $form_state->get('selected_album');
    if (is_array($album)) {
      $form['album_details'] = [
        '#type' => 'item',
        '#title' => $this->t('Album details'),
        '#markup' => $this->t('@title by @artist (@year)', [
          '@title' => $album['title'],
          '@artist' => $album['artist'],
          '@year' => (string) $album['year'],
        ]),
      ];

      $fieldLabels = [
        'title' => $this->t('Title'),
        'year' => $this->t('Publishing year'),
      ];
      $form['import_fields'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t('Fields to import'),
        '#options' => $fieldLabels,
        '#default_value' => ['title', 'year'],
      ];

      $preview = $form_state->get('import_preview') ?? [];
      if ($preview !== []) {
        $form['import_preview'] = [
          '#type' => 'fieldset',
          '#title' => $this->t('Import preview'),
        ];
        foreach ($preview as $field => $value) {
          $form['import_preview'][$field] = [
            '#type' => 'item',
            '#title' => $fieldLabels[$field],
            '#plain_text' => (string) $value,
          ];
        }
      }
    }

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Search'),
    ];

    if ($options !== []) {
      $form['actions']['details'] = [
        '#type' => 'submit',
        '#value' => $this->t('View details'),
        '#submit' => ['::viewDetailsSubmit'],
      ];
    }

    if (is_array($album)) {
      $form['actions']['review_import'] = [
        '#type' => 'submit',
        '#value' => $this->t('Review import'),
        '#submit' => ['::reviewImportSubmit'],
      ];
      if ($preview !== [] && Url::fromRoute('node.add', ['node_type' => 'album'])->access()) {
        $form['actions']['continue_import'] = [
          '#type' => 'submit',
          '#value' => $this->t('Continue to Album form'),
          '#submit' => ['::continueImportSubmit'],
        ];
      }
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(
    array &$form,
    FormStateInterface $form_state,
  ): void {

    $results = [];
    if ($form_state->getValue('type') === MusicProviderInterface::TYPE_ALBUM) {
      // Use a sample response until the providers are connected.
      $sampleAlbum = [
        'id' => 'demo-album-1',
        'provider' => 'spotify',
        'type' => MusicProviderInterface::TYPE_ALBUM,
        'title' => 'Demo Album',
        'artist' => 'Demo Artist',
        'year' => 2024,
        'image_url' => NULL,
      ];
      $query = trim((string) $form_state->getValue('query'));
      if ($query !== '' && stripos($sampleAlbum['title'], $query) !== FALSE) {
        $results[] = $sampleAlbum;
      }
      else {
        $this->messenger()->addStatus($this->t('No sample albums matched your search.'));
      }
    }
    else {
      $this->messenger()->addStatus($this->t('Choose Album to try the sample result.'));
    }

    $form_state->set('selected_album', NULL);
    $form_state->set('import_preview', []);
    $form_state->set('results', $results);
    $form_state->setRebuild();
  }

  /**
   * Shows the details for the selected search result.
   */
  public function viewDetailsSubmit(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $selectedId = $form_state->getValue('selected_result');
    $form_state->setRebuild();

    foreach ($form_state->get('results') ?? [] as $result) {
      if ($result['id'] === $selectedId) {
        $form_state->set('selected_album', $result);
        $form_state->set('import_preview', []);
        return;
      }
    }

    $this->messenger()->addWarning($this->t('Choose an album first.'));
  }

  /**
   * Builds a preview from the fields checked by the editor.
   */
  public function reviewImportSubmit(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $preview = $this->getCheckedAlbumFields($form_state);

    $form_state->set('import_preview', $preview);
    $form_state->setRebuild();

    if ($preview === []) {
      $this->messenger()->addWarning($this->t('Choose at least one field.'));
    }
  }

  /**
   * Opens the album form with the reviewed values ready to fill in.
   */
  public function continueImportSubmit(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $url = Url::fromRoute('node.add', ['node_type' => 'album']);
    if (!$url->access()) {
      throw new AccessDeniedHttpException();
    }

    $preview = $form_state->get('import_preview') ?? [];
    if ($preview === [] || $preview !== $this->getCheckedAlbumFields($form_state)) {
      $this->messenger()->addWarning($this->t('Review your field choices before continuing.'));
      $form_state->setRebuild();
      return;
    }

    $importId = $this->musicImportService->stageAlbum($preview);
    $url->setOption('query', ['musicsearch_import' => $importId]);
    $form_state->setRedirectUrl($url);
  }

  /**
   * Returns the values for the album fields currently checked in the form.
   */
  private function getCheckedAlbumFields(FormStateInterface $form_state): array {
    $album = $form_state->get('selected_album') ?? [];
    $checkedFields = array_filter($form_state->getValue('import_fields', []));
    return array_intersect_key($album, $checkedFields);
  }

}
