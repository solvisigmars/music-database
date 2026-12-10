<?php

declare(strict_types=1);

namespace Drupal\musicsearch;

use Drupal\discogs_lookup\DiscogsLookupService;
use Drupal\spotify_lookup\SpotifyLookupService;

class MusicSearchService {
  public function __construct(
    protected readonly SpotifyLookupService $spotifyLookup,
    protected readonly DiscogsLookupService $discogsLookup,
  ) {}

  /**
   * Searches Spotify for music.
   */
  public function searchSpotify(string $query, string $type, int $limit = 5): array {
    return $this->spotifyLookup->search($query, $type, $limit);
  }

  /**
   * Retrieves detailed information from Spotify.
   */
  public function getSpotifyDetails(string $id, string $type): array
  {
    return $this->spotifyLookup->getDetails($id, $type);
  }
}
