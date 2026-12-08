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
}
