<?php

declare(strict_types=1);

namespace Drupal\musicsearch\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\musicsearch\MusicImportService;
use Drupal\musicsearch\MusicProviderInterface;
use Drupal\musicsearch\MusicSearchService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Provides a music search form.
 */
class MusicSearchForm extends FormBase {

  public function __construct(
    protected MusicImportService $musicImportService,
    protected MusicSearchService $musicSearchService,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(MusicImportService::class),
      $container->get(MusicSearchService::class),
    );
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

      $music = $form_state->get('selected_music');
      if (is_array($music)) {
        // Spotify details fieldset
        $form['music_details'] = [
          '#type' => 'fieldset',
          '#title' => $this->t('Spotify details'),
        ];

        // Title
        $form['music_details']['title'] = [
          '#type' => 'item',
          '#title' => $this->t('Title'),
          '#plain_text' => $music['title'],
        ];

        // Image
        if(!empty($music['image_url'])) {
          $form['music_details']['image'] = [
            '#theme' => 'image',
            '#uri' => $music['image_url'],
            '#alt' => $music['title'],
            '#width' => 100,
          ];
        }

        // Type
        $form['music_details']['type'] = [
          '#type' => 'item',
          '#title' => $this->t('Type'),
          '#plain_text' => $music['type'],
        ];

        // Artist
        if(!empty($music['artists'])) {
          $form['music_details']['artists'] = [
            '#type' => 'item',
            '#title' => $this->t('Artists'),
            '#plain_text' => implode(', ', array_column($music['artists'], 'name')),
          ];
        }

        // Publishing year
        if (!empty($music['release_date'])) {
          $form['music_details']['year'] = [
            '#type' => 'item',
            '#title' => $this->t('Publishing Year'),
            '#plain_text' => substr($music['release_date'], 0, 4),
          ];
        }

        // Spotify URL
        if (!empty($music['url'])) {
          $form['music_details']['spotify_url'] = [
            '#type' => 'link',
            '#title' => $this->t('Spotify Link'),
            '#url' => Url::fromUri($music['url']),
          ];
        }

        // Publisher
        if (!empty($music['labels'])) {
          $form['music_details']['publisher'] = [
            '#type' => 'item',
            '#title' => $this->t('Publisher'),
            '#plain_text' => implode(', ', $music['labels']),
          ];
        }

        // Songs
        if (!empty($music['tracks'])) {
          $tracks = array_column($music['tracks'], 'title');

          $form['music_details']['tracks'] = [
            '#theme' => 'item_list',
            '#title' => $this->t('Songs'),
            '#list_type' => 'ol',
            '#items' => $tracks,
          ];
        }

        // Genres
        if (!empty($music['genres'])) {
          $form['music_details']['genres'] = [
            '#type' => 'item',
            '#title' => $this->t('Genres'),
            '#plain_text' => implode(', ', $music['genres']),
          ];
        }

        // Song duration
        if (isset($music['duration_seconds'])) {
          $seconds = $music['duration_seconds'];

          $form['music_details']['duration'] = [
            '#type' => 'item',
            '#title' => $this->t('Length'),
            '#plain_text' => sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60),
          ];
        }

        // Album
        if (isset($music['album'])) {
          $form['music_details']['album'] = [
            '#type' => 'item',
            '#title' => $this->t('Album'),
            '#plain_text' => $music['album']['title'],
          ];
        }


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

    if (is_array($music)) {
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
    $query = trim((string)$form_state->getValue('query'));
    $type = $form_state->getValue('type');

    $results = [];

    try {
      $results = $this->musicSearchService->searchSpotify($query, $type);
    } catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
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

    $form_state->set('selected_music', NULL);
    $form_state->set('import_preview', []);
    foreach ($form_state->get('results') ?? [] as $result) {
      if ($result['id'] === $selectedId) {
        try {
          $details = $this->musicSearchService->getSpotifyDetails($result['id'], $result['type']);
          $form_state->set('selected_music', $details);
        }
        catch(\RuntimeException $e) {
          $this->messenger()->addError($e->getMessage());
        }

        return;
      }
    }
    $this->messenger()->addWarning($this->t('Choose a search result first.'));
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
