<?php

declare(strict_types=1);

namespace Drupal\musicsearch;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\node\NodeInterface;

/**
 * Carries reviewed music data into Drupal's content forms.
 */
final class MusicImportService {

  public function __construct(
    private readonly PrivateTempStoreFactory $tempStoreFactory,
    private readonly UuidInterface $uuid,
  ) {}

  /**
   * Stores the reviewed album fields for the current user's form.
   */
  public function stageAlbum(array $fields): string {
    $importId = $this->uuid->generate();
    $this->tempStoreFactory->get('musicsearch.album_import')->set($importId, $fields);
    return $importId;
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
  }

}
