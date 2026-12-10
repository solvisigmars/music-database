<?php

declare(strict_types=1);

namespace Drupal\musicsearch\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element\Search;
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

    // Get the active provider and its details.
    $provider = $form_state->get('active_provider') ?? 'spotify';
    $music = $form_state->get($provider . '_details');

    $options = [];
    foreach ($form_state->get('results') ?? [] as $result) {
      $options[$result['id']] = $result['title'];
    }

    // Display provider button
    if ($form_state->get('results') !== NULL) {
      $form['providers'] = [
        '#type' => 'container',
      ];

      $form['providers']['spotify'] = [
        '#type' => 'submit',
        '#value' => $this->t('Spotify'),
        '#submit' => ['::switchProviderSubmit'],
        '#provider' => 'spotify',
        '#limit_validation_errors' => [[$provider . '_import_fields']],
      ];

      $form['providers']['discogs'] = [
        '#type' => 'submit',
        '#value' => $this->t('Discogs'),
        '#submit' => ['::switchProviderSubmit'],
        '#provider' => 'discogs',
        '#limit_validation_errors' => [[$provider . '_import_fields']],
      ];
    }

    // Display Spotify search results.
    if ($provider === 'spotify' && $options !== []) {
      $form['selected_result'] = [
        '#type' => 'radios',
        '#title' => $this->t('Spotify search results'),
        '#options' => $options,
      ];
    }

    // Display Discogs search results
    if ($provider === 'discogs' && !is_array($music)) {
      $discogsOptions = [];

      foreach ($form_state->get('discogs_results') ?? [] as $result) {
        $discogsOptions[$result['id']] = $result['title'];
      }

      if ($discogsOptions != []) {
        $form['selected_discogs_result'] = [
          '#type' => 'radios',
          '#title' => $this->t('Discogs search results'),
          '#options' => $discogsOptions,
        ];

        $form['discogs_details_button'] = [
          '#type' => 'submit',
          '#value' => $this->t('View Discogs details'),
          '#submit' => ['::viewDiscogsDetailsSubmit'],
          '#limit_validation_errors' => [
            ['selected_discogs_result'],
          ],
        ];
      }
      else {
        $form['discogs_message'] = [
          '#type' => 'item',
          '#markup' => $this->t('No Discogs results found.'),
        ];
      }
    }

    // Display music details.
    if (is_array($music)) {
      $form['music_details'] = $this->buildMusicDetails($music);

      $fieldLabels = [
        'album' => [
          'title' => $this->t('Title'),
          'year' => $this->t('Publishing year'),
          'description' => $this->t('Description'),
          'artists' => $this->t('Artist'),
          'labels' => $this->t('Publisher'),
          'genres' => $this->t('Genre'),
          'tracks' => $this->t('Songs'),
          'image_url' => $this->t('Album image'),
        ],
        'artist' => [
          'title' => $this->t('Name'),
          'biography' => $this->t('Biography'),
          'website' => $this->t('Website'),
          'image_url' => $this->t('Profile picture'),
          'members' => $this->t('Members'),
        ],
        'song' => [
          'title' => $this->t('Title'),
          'duration_seconds' => $this->t('Length'),
        ],
      ];
      $fieldLabels = $fieldLabels[$music['type']] ?? [];

      // Only include Spotify media for Spotify.
      if ($provider === 'spotify') {
        $fieldLabels['url'] = $this->t('Spotify media');
      }

      // Extract the publishing year.
      if (!empty($music['release_date'])) {
        $music['year'] = (int) substr($music['release_date'], 0, 4);
      }

      // Keep all field labels for the combined import preview.
      $previewLabels = $fieldLabels;
      $previewLabels['url'] = $this->t('Spotify media');

      // Only display fields that contain data.
      foreach ($fieldLabels as $field => $label) {
        if (empty($music[$field])) {
          unset($fieldLabels[$field]);
        }
      }

      $form[$provider . '_import_fields'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t('Fields to import'),
        '#options' => $fieldLabels,
        '#default_value' => $form_state->get($provider . '_selected_fields') ?? [],
      ];

      $preview = $form_state->get('import_preview') ?? [];
      if ($preview !== []) {
        $form['import_preview'] = [
          '#type' => 'fieldset',
          '#title' => $this->t('Import preview'),
        ];
        foreach ($preview as $field => $value) {
          $displayValue = match ($field) {
            'artists' => implode(', ', array_column($value, 'name')),
            'tracks' => implode(', ', array_column($value, 'title')),
            'labels', 'genres' => implode(', ', $value),
            default => (string) $value,
          };
          $form['import_preview'][$field] = [
            '#type' => 'item',
            '#title' => $previewLabels[$field] ?? $field,
            '#plain_text' => $displayValue,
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

    if ($provider === 'spotify' && $options !== []) {
      $form['actions']['details'] = [
        '#type' => 'submit',
        '#value' => $this->t('View Spotify details'),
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
          '#value' => $this->t('Continue'),
          '#submit' => ['::continueImportSubmit'],
        ];
      }
    }

    return $form;
  }

  /**
   * Builds the details for a selected music result.
   */
  private function buildMusicDetails(array $music): array {
    $details = [
      '#type' => 'fieldset',
      '#title' => $this->t('@provider details', [
        '@provider' => ucfirst($music['provider']),
      ]),
    ];

    // Title.
    $details['title'] = [
      '#type' => 'item',
      '#title' => $this->t('Title'),
      '#plain_text' => $music['title'],
    ];

    // Image.
    if (!empty($music['image_url'])) {
      $details['image'] = [
        '#theme' => 'image',
        '#uri' => $music['image_url'],
        '#alt' => $music['title'],
        '#width' => 100,
      ];
    }

    // Music type.
    $details['type'] = [
      '#type' => 'item',
      '#title' => $this->t('Type'),
      '#plain_text' => $music['type'],
    ];

    // Artists.
    if (!empty($music['artists'])) {
      $details['artists'] = [
        '#type' => 'item',
        '#title' => $this->t('Artists'),
        '#plain_text' => implode(', ', array_column($music['artists'], 'name')),
      ];
    }

    // Publishing year.
    if (!empty($music['release_date'])) {
      $details['year'] = [
        '#type' => 'item',
        '#title' => $this->t('Publishing Year'),
        '#plain_text' => substr($music['release_date'], 0, 4),
      ];
    }

    // Provider link.
    if (!empty($music['url'])) {
      $details['url'] = [
        '#type' => 'link',
        '#title' => $music['url'],
        '#url' => Url::fromUri($music['url']),
      ];
    }

    // Publishers.
    if (!empty($music['labels'])) {
      $details['publisher'] = [
        '#type' => 'item',
        '#title' => $this->t('Publisher'),
        '#plain_text' => implode(', ', $music['labels']),
      ];
    }

    // Songs.
    if (!empty($music['tracks'])) {
      $details['tracks'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Songs'),
        '#list_type' => 'ol',
        '#items' => array_column($music['tracks'], 'title'),
      ];
    }

    // Genres.
    if (!empty($music['genres'])) {
      $details['genres'] = [
        '#type' => 'item',
        '#title' => $this->t('Genres'),
        '#plain_text' => implode(', ', $music['genres']),
      ];
    }

    // Song length.
    if (isset($music['duration_seconds'])) {
      $seconds = $music['duration_seconds'];

      $details['duration'] = [
        '#type' => 'item',
        '#title' => $this->t('Length'),
        '#plain_text' => sprintf(
          '%d:%02d',
          intdiv($seconds, 60),
          $seconds % 60
        ),
      ];
    }

    // Album.
    if (!empty($music['album'])) {
      $details['album'] = [
        '#type' => 'item',
        '#title' => $this->t('Album'),
        '#plain_text' => $music['album']['title'],
      ];
    }

    // Description.
    if (!empty($music['description'])) {
      $details['description'] = [
        '#type' => 'item',
        '#title' => $this->t('Description'),
        '#plain_text' => $music['description'],
      ];
    }

    // Artist biography.
    if (!empty($music['biography'])) {
      $details['biography'] = [
        '#type' => 'item',
        '#title' => $this->t('Biography'),
        '#plain_text' => $music['biography'],
      ];
    }

    // Artist website.
    if (!empty($music['website'])) {
      $details['website'] = [
        '#type' => 'link',
        '#title' => $music['website'],
        '#url' => Url::fromUri($music['website']),
      ];
    }

    // Band members.
    if (!empty($music['members'])) {
      $details['members'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Members'),
        '#items' => array_column($music['members'], 'name'),
      ];
    }

    // Track number.
    if (isset($music['track_number'])) {
      $details['track_number'] = [
        '#type' => 'item',
        '#title' => $this->t('Track number'),
        '#plain_text' => (string) $music['track_number'],
      ];
    }

    return $details;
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
    $discogsResults =[];

    // Search Spotify
    try {
      $results = $this->musicSearchService->searchSpotify($query, $type);
    } catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
    }

    // Search Discogs
    try {
      $discogsResults = $this->musicSearchService->searchDiscogs($query, $type);
    }
    catch (\Exception $e) {
      $this->messenger()->addWarning($this->t('Discogs search failed.'));
    }

    $form_state->set('spotify_details', NULL);
    $form_state->set('discogs_details', NULL);
    $form_state->set('active_provider', 'spotify');
    $form_state->set('spotify_selected_fields', []);
    $form_state->set('discogs_selected_fields', []);
    $form_state->set('import_preview', []);

    $form_state->set('results', $results);
    $form_state->set('discogs_results', $discogsResults);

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
        try {
          $details = $this->musicSearchService->getSpotifyDetails($result['id'], $result['type']);
          $form_state->set('spotify_details', $details);
          $form_state->set('import_preview', []);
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
   * Retrieves details for the selected Discogs result.
   */
  public function viewDiscogsDetailsSubmit(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $selectedId = $form_state->getValue('selected_discogs_result');
    $form_state->setRebuild();

    foreach ($form_state->get('discogs_results') ?? [] as $result) {
      if ((string) $result['id'] === (string) $selectedId) {
        try {
          $details = $this->musicSearchService->getDiscogsDetails(
            $result['id'],
            $result['type'],
          );

          $form_state->set('discogs_details', $details);
        }
        catch (\Exception $e) {
          $this->messenger()->addError($this->t('Could not retrieve Discogs details.'));
        }

        return;
      }
    }

    $this->messenger()->addWarning($this->t('Choose a Discogs result first.'));
  }

  /**
   * Switches between Spotify and Discogs.
   */
  public function switchProviderSubmit(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $provider = $form_state->get('active_provider') ?? 'spotify';

    // Save the current provider's selected fields.
    $selectedFields = $form_state->getValue($provider . '_import_fields');

    if (is_array($selectedFields)) {
      $form_state->set(
        $provider . '_selected_fields',
        array_filter($selectedFields)
      );
    }

    // Switch provider
    $button = $form_state->getTriggeringElement();

    $form_state->set('active_provider', $button['#provider']);
    $form_state->set('import_preview', []);
    $form_state->setRebuild();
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
    $type = $form_state->getValue('type');

    $url = Url::fromRoute('node.add', [
      'node_type' => $type,
    ]);

    if (!$url->access()) {
      throw new AccessDeniedHttpException();
    }

    $preview = $form_state->get('import_preview') ?? [];
    if ($preview === [] || $preview !== $this->getCheckedAlbumFields($form_state)) {
      $this->messenger()->addWarning($this->t('Review your field choices before continuing.'));
      $form_state->setRebuild();
      return;
    }

    // Include the provider IDs.
    $spotify = $form_state->get('spotify_details');
    $discogs = $form_state->get('discogs_details');

    $preview['spotify_id'] = $spotify['id'] ?? NULL;
    $preview['discogs_id'] = $discogs['id'] ?? NULL;

    $importId = $this->musicImportService->stageImport($preview);
    $url->setOption('query', ['musicsearch_import' => $importId]);
    $form_state->setRedirectUrl($url);
  }

  /**
   * Returns the values for the album fields currently checked in the form.
   */
  private function getCheckedAlbumFields(
    FormStateInterface $form_state,
  ): array {
    $activeProvider = $form_state->get('active_provider') ?? 'spotify';

    // Save the current provider's selections.
    $selectedFields = $form_state->getValue(
      $activeProvider . '_import_fields'
    );

    if (is_array($selectedFields)) {
      $form_state->set(
        $activeProvider . '_selected_fields',
        array_filter($selectedFields)
      );
    }

    $importFields = [];

    // Collect selected fields from both providers.
    foreach (['spotify', 'discogs'] as $provider) {
      $album = $form_state->get($provider . '_details') ?? [];
      $checkedFields = $form_state->get($provider . '_selected_fields') ?? [];

      // Extract the publishing year.
      if (!empty($album['release_date'])) {
        $album['year'] = (int) substr($album['release_date'], 0, 4);
      }

      // Combine selected fields.
      $importFields = array_merge(
        $importFields,
        array_intersect_key($album, $checkedFields)
      );
    }

    return $importFields;
  }

}
