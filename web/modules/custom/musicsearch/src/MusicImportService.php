<?php

declare(strict_types=1);

namespace Drupal\musicsearch;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\node\NodeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use GuzzleHttp\ClientInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\Core\File\FileExists;

/**
 * Carries reviewed music data into Drupal's content forms.
 */
final class MusicImportService {

  public function __construct(
    private readonly PrivateTempStoreFactory $tempStoreFactory,
    private readonly UuidInterface $uuid,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ClientInterface $httpClient,
    private readonly FileRepositoryInterface $fileRepository,
  ) {}

  /**
   * Stores the reviewed album fields for the current user's form.
   */
  public function stageImport(array $fields): string {
    $importId = $this->uuid->generate();

    $this->tempStoreFactory
      ->get('musicsearch.import')
      ->set($importId, $fields);

    return $importId;
  }

  public function prefillContent(NodeInterface $node, string $importId): void {
    match ($node->bundle()) {
      'album' => $this->prefillAlbum($node, $importId),
      'artist' => $this->prefillArtist($node, $importId),
      'song' => $this->prefillSong($node, $importId),
      default => NULL,
    };
  }

  /**
   * Sets the reviewed fields on an unsaved album.
   */
  public function prefillAlbum(NodeInterface $album, string $importId): void {
    $fields = $this->tempStoreFactory->get('musicsearch.album_import')->get($importId);
    if (!is_array($fields)) {
      return;
    }

    if (isset($fields['title']) && $album->get('title')->access('edit')) {
      $album->setTitle($fields['title']);
    }
    if (isset($fields['year']) && $album->hasField('field_publishing_year') && $album->get('field_publishing_year')->access('edit')) {
      $album->set('field_publishing_year', (int) $fields['year']);
    }
    // Import the description.
    if (
      isset($fields['description']) &&
      $album->hasField('field_description') &&
      $album->get('field_description')->access('edit')
    ) {
      $album->set('field_description', $fields['description']);
    }
    // Import genres.
    if (
      !empty($fields['genres']) &&
      $album->hasField('field_genre') &&
      $album->get('field_genre')->access('edit')
    ) {
      $album->set('field_genre', $this->importGenres($fields['genres']));
    }

    // Import publishers.
    if (
      !empty($fields['labels']) &&
      $album->hasField('field_publisher') &&
      $album->get('field_publisher')->access('edit')
    ) {
      $album->set('field_publisher', $this->importPublishers($fields['labels']));
    }

    // Import artists.
    if (
      !empty($fields['artists']) &&
      $album->hasField('field_artist') &&
      $album->get('field_artist')->access('edit')
    ) {
      $album->set('field_artist', $this->importArtists($fields['artists']));
    }

    // Import songs.
    if (
      !empty($fields['tracks']) &&
      $album->hasField('field_song') &&
      $album->get('field_song')->access('edit')
    ) {
      $album->set('field_song', $this->importSongs($fields['tracks']));
    }

    // Import album image.
    if (
      !empty($fields['image_url']) &&
      $album->hasField('field_image') &&
      $album->get('field_image')->access('edit')
    ) {
      $album->set('field_image', $this->importImage(
        $fields['image_url'],
        $fields['title'] ?? 'Album cover',
      ));
    }

    // Import Spotify media.
    if (
      !empty($fields['url']) &&
      $album->hasField('field_spotify') &&
      $album->get('field_spotify')->access('edit')
    ) {
      $album->set('field_spotify', $this->importSpotifyMedia(
        $fields['url'],
        $fields['title'] ?? 'Spotify album',
      ));
    }

    // Import Spotify ID.
    if (
      !empty($fields['spotify_id']) &&
      $album->hasField('field_spotify_id') &&
      $album->get('field_spotify_id')->access('edit')
    ) {
      $album->set('field_spotify_id', $fields['spotify_id']);
    }
  }

  private function prefillArtist(NodeInterface $artist, string $importId): void {
    $fields = $this->tempStoreFactory
      ->get('musicsearch.import')
      ->get($importId);

    if (!is_array($fields)) {
      return;
    }

    // Import the artist name.
    if (isset($fields['title']) && $artist->get('title')->access('edit')) {
      $artist->setTitle($fields['title']);
    }

    // Import the biography.
    if (
      !empty($fields['biography']) &&
      $artist->hasField('field_bio') &&
      $artist->get('field_bio')->access('edit')
    ) {
      $artist->set('field_bio', $fields['biography']);
    }

    // Import the website.
    if (
      !empty($fields['website']) &&
      $artist->hasField('field_website') &&
      $artist->get('field_website')->access('edit')
    ) {
      $artist->set('field_website', [
        'uri' => $fields['website'],
      ]);
    }

    // Import the profile picture.
    if (
      !empty($fields['image_url']) &&
      $artist->hasField('field_image') &&
      $artist->get('field_image')->access('edit')
    ) {
      $artist->set('field_image', $this->importImage(
        $fields['image_url'],
        $fields['title'] ?? 'Artist picture',
      ));
    }

    // Import Spotify media.
    if (
      !empty($fields['url']) &&
      $artist->hasField('field_spotify') &&
      $artist->get('field_spotify')->access('edit')
    ) {
      $artist->set('field_spotify', $this->importSpotifyMedia(
        $fields['url'],
        $fields['title'] ?? 'Spotify artist',
      ));
    }

    // Import band members.
    if (
      !empty($fields['members']) &&
      $artist->hasField('field_members') &&
      $artist->get('field_members')->access('edit')
    ) {
      $artist->set('field_members', $this->importArtists($fields['members']));
    }
  }

  private function prefillSong(NodeInterface $song, string $importId): void {
    $fields = $this->tempStoreFactory
      ->get('musicsearch.import')
      ->get($importId);

    if (!is_array($fields)) {
      return;
    }

    // Import the song title.
    if (isset($fields['title']) && $song->get('title')->access('edit')) {
      $song->setTitle($fields['title']);
    }

    // Import the song length.
    if (
      isset($fields['duration_seconds']) &&
      $song->hasField('field_length') &&
      $song->get('field_length')->access('edit')
    ) {
      $song->set('field_length', $fields['duration_seconds']);
    }

    // Import Spotify media.
    if (
      !empty($fields['url']) &&
      $song->hasField('field_spotify') &&
      $song->get('field_spotify')->access('edit')
    ) {
      $song->set('field_spotify', $this->importSpotifyMedia(
        $fields['url'],
        $fields['title'] ?? 'Spotify song',
      ));
    }

    // Import Spotify ID.
    if (
      !empty($fields['spotify_id']) &&
      $song->hasField('field_spotify_id') &&
      $song->get('field_spotify_id')->access('edit')
    ) {
      $song->set('field_spotify_id', $fields['spotify_id']);
    }
  }

  private function findOrCreateEntity(
    string $entityType,
    array $properties,
    array $values = [],
  ): int {
    $storage = $this->entityTypeManager->getStorage($entityType);

    $entities = $storage->loadByProperties($properties);
    $entity = reset($entities);

    if (!$entity) {
      $entity = $storage->create($properties + $values);
      $entity->save();
    }

    return (int) $entity->id();
  }
  private function importGenres(array $genres): array {
    $references = [];

    foreach ($genres as $genre) {
      $references[] = $this->findOrCreateEntity('taxonomy_term', [
        'vid' => 'music_genre',
        'name' => $genre,
      ]);
    }

    return $references;
  }

  private function importPublishers(array $labels): array {
    $references = [];

    foreach ($labels as $label) {
      $references[] = $this->findOrCreateEntity('node', [
        'type' => 'publisher',
        'title' => $label,
      ]);
    }
    return $references;
  }



  private function importArtists(array $artists): array {
    $references = [];

    foreach ($artists as $artist) {
      $references[] = $this->findOrCreateEntity('node', [
        'type' => 'artist',
        'title' => $artist['name'],
      ]);
    }

    return $references;
  }

  private function importSongs(array $tracks): array {
    $references = [];

    foreach ($tracks as $track) {
      $references[] = $this->findOrCreateEntity('node', [
        'type' => 'song',
        'field_spotify_id' => $track['id'],
      ], [
        'title' => $track['title'],
        'field_length' => $track['duration_seconds'],
      ]);
    }

    return $references;
  }

  private function importImage(string $url, string $title): int {
    // Download the image.
    $response = $this->httpClient->get($url, [
      'timeout' => 10,
    ]);

    $data = (string) $response->getBody();

    // Save the image as a Drupal file.
    $file = $this->fileRepository->writeData(
      $data,
      'public://album-cover.jpg',
      FileExists::Rename,
    );

    // Create the Media entity.
    $media = $this->entityTypeManager->getStorage('media')->create([
      'bundle' => 'image',
      'name' => $title,
      'field_media_image' => [
        'target_id' => $file->id(),
        'alt' => $title,
      ],
    ]);

    $media->save();

    return (int) $media->id();
  }

  private function importSpotifyMedia(string $url, string $title): int {
    return $this->findOrCreateEntity('media', [
      'bundle' => 'spotify',
      'field_media_spotify' => $url,
    ], [
      'name' => $title,
    ]);
  }
}
