<?php

declare(strict_types=1);

namespace Drupal\discogs_lookup;

use Drupal\musicsearch\MusicProviderInterface;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\key\KeyRepositoryInterface;

use GuzzleHttp\RequestOptions;
use GuzzleHttp\ClientInterface;

/**
 * Provides music information from the Discogs API.
 */
class DiscogsLookupService implements MusicProviderInterface {

  /**
   * Constructs a DiscogsLookupService object.
   */
  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly KeyRepositoryInterface $keyRepository,
    protected readonly ClientInterface $httpClient,
  ) {}

  /**
   * Retrieves the configured Discogs API token.
   */
  protected function getApiToken(): string {


    /*
     * ConfigFactory knows where our settings are and keyId = discogs_api_token
     * The api key's name in settings must match the name we gave the key in the
     * module
     */
    $keyId = $this->configFactory->get('discogs_lookup.settings')->get('api_key');

    /*
     * The Key Repository retrieves the Key object using $keyId
     * and the Key object knows which provider to use and where
     * the token is stored because we configured it in Drupal
     */
    $key = $this->keyRepository->getKey($keyId);

    if ($key === NULL) {
      throw new \RuntimeException('Discogs API key not found.');
    }

    $token = $key->getKeyValue();

    if (empty($token)) {
      throw new \RuntimeException('Discogs API token is missing.');
    }

    /*
     * Get the actual token from the file and return it
     */
    return $token;
  }

  /**
   * Sends an authenticated GET request to the Discogs API.
   */
  protected function request(string $endpoint, array $query = []): array {
    $response = $this->httpClient->request(
      'GET',
      'https://api.discogs.com'. $endpoint,
      [
        RequestOptions::HEADERS => [
          // Ef við eigum að setja API lykilinn í private möppu þá köllum við á
          // getAPIToken()
          'Authorization' => 'Discogs token=GtameCVtCPaBWZJZUpgNFWagiEkeJJsMzIhmnFAV',
          //'Authorization' => 'Discogs token='. $this->getApiToken(),
          'User-Agent' => 'MusicDatabase/1.0',
        ],
        RequestOptions::QUERY => $query,
        RequestOptions::TIMEOUT => 10,
      ],
    );

    return json_decode(
      (string) $response->getBody(),
      TRUE,
      512,
      JSON_THROW_ON_ERROR,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getId(): string {
    return 'discogs';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Discogs';
  }

  /**
   * {@inheritdoc}
   */
  /**
   * {@inheritdoc}
   */
  public function search(
    string $query,
    string $type,
    int $limit = 10,
  ): array {
    if ($type === self::TYPE_SONG) {
      return $this->searchSongs($query, $limit);
    }

    $discogsType = match ($type) {
      self::TYPE_ARTIST => 'artist',
      self::TYPE_ALBUM => 'master',
      default => throw new \InvalidArgumentException('Unsupported music type.'),
    };

    $data = $this->request('/database/search', [
      'q' => $query,
      'type' => $discogsType,
      'per_page' => $limit,
    ]);

    $results = [];

    foreach ($data['results'] as $item) {
      $title = $item['title'];
      $artist = NULL;

      if ($type === self::TYPE_ALBUM) {
        $parts = explode(' - ', $title, 2);

        if (count($parts) === 2) {
          $artist = $parts[0];
          $title = $parts[1];
        }
      }

      $results[] = [
        'id' => (string) $item['id'],
        'provider' => $this->getId(),
        'type' => $type,
        'title' => $title,
        'artist' => $artist,
        'year' => !empty($item['year']) ? (int) $item['year'] : NULL,
        'image_url' => $item['cover_image'] ?? NULL,
      ];
    }

    return $results;
  }

  /**
   * Searches for songs within Discogs releases.
   */
  protected function searchSongs(string $query, int $limit): array {
    $data = $this->request('/database/search', [
      'track' => $query,
      'type' => 'release',
      'per_page' => $limit,
    ]);

    $matches = [];

    foreach ($data['results'] as $item) {
      $release = $this->request('/releases/' . $item['id']);

      foreach ($release['tracklist'] ?? [] as $track) {
        if ($track['type_'] !== 'track') {
          continue;
        }

        if (stripos($track['title'], $query) !== FALSE) {
          $matches[] = [
            'id' => $item['id'] . ':'. $track['position'],
            'provider' => $this->getId(),
            'type' => self::TYPE_SONG,
            'title' => $track['title'],
            'artist' => $track['artists'][0]['name'] ?? $release['artists'][0]['name'] ?? NULL,
            'year' => !empty($release['year']) ? (int) $release['year']: NULL,
            'image_url' => $item['cover_image'] ?? NULL,
          ];

          if (count($matches) >= $limit) {
            return $matches;
          }
        }
      }
    }

    return $matches;
  }

  /**
   * {@inheritdoc}
   */
  public function supportsType(string $type): bool {
    return in_array($type, [
      self::TYPE_ALBUM,
      self::TYPE_ARTIST,
      self::TYPE_SONG,
    ], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function getDetails(string $id, string $type): array {
    return match ($type) {
      self::TYPE_ARTIST => $this->normalizeArtist(
        $this->request('/artists/' . $id),
      ),
      self::TYPE_ALBUM => $this->normalizeAlbum(
        $this->request('/masters/' . $id),
      ),
      self::TYPE_SONG => $this->getSongDetails($id),
      default => throw new \InvalidArgumentException('Unsupported music type.'),
    };
  }
  /**
   * Retrieves song details from a Discogs release.
   */
  protected function getSongDetails(string $id): array {
    $parts = explode(':', $id, 2);

    if (count($parts) !== 2) {
      throw new \InvalidArgumentException('Invalid song ID.');
    }

    $releaseId = $parts[0];
    $position = $parts[1];

    $release = $this->request('/releases/' . $releaseId);

    $trackNumber = 0;

    foreach ($release['tracklist'] ?? [] as $track) {
      if ($track['type_'] !== 'track') {
        continue;
      }

      $trackNumber++;

      if ($track['position'] === $position) {
        return $this->normalizeSong($track, $release, $trackNumber);
      }
    }

    throw new \InvalidArgumentException('Song not found.');
  }

  /**
   * Normalizes artist details from the Discogs API.
   */
  protected function normalizeArtist(array $data): array {
    $members = [];

    foreach ($data['members'] ?? [] as $member) {
      $members[] = [
        'id' => (string) $member['id'],
        'name' => $member['name'],
      ];
    }

    return [
      'id' => (string) $data['id'],
      'provider' => $this->getId(),
      'type' => self::TYPE_ARTIST,
      'title' => $data['name'],
      'release_date' => NULL,
      'description' => NULL,
      'biography' => $data['profile'] ?? NULL,
      'genres' => [],
      'labels' => [],
      'image_url' => $data['images'][0]['uri'] ?? NULL,
      'website' => $data['urls'][0] ?? NULL,
      'url' => $data['uri'] ?? NULL,
      'duration_seconds' => NULL,
      'track_number' => NULL,
      'artists' => [],
      'album' => NULL,
      'tracks' => [],
      'members' => $members,
    ];
  }

  /**
   * Normalizes album details from the Discogs API.
   */
  protected function normalizeAlbum(array $data): array {
    $artists = [];

    foreach ($data['artists'] ?? [] as $artist) {
      $artists[] = [
        'id' => (string) $artist['id'],
        'name' => $artist['name'],
      ];
    }

    $release = [];

    if (!empty($data['main_release'])) {
      $release = $this->request('/releases/' . $data['main_release']);
    }

    $tracks = [];

    foreach ($release['tracklist'] ?? $data['tracklist'] ?? [] as $track) {
      if ($track['type_'] !== 'track') {
        continue;
      }

      $tracks[] = [
        'id' => !empty($release['id']) && ($track['position'] ?? '') !== ''
        ? $release['id'] . ':'. $track['position']: NULL,
        'title' => $track['title'],
        'track_number' => count($tracks) + 1,
        'duration_seconds' => $this->normalizeDuration($track['duration'] ?? NULL),
      ];
    }

    $labels = [];

    foreach ($release['labels'] ?? [] as $label) {
      $labels[] = $label['name'];
    }




    return [
      'id' => (string) $data['id'],
      'provider' => $this->getId(),
      'type' => self::TYPE_ALBUM,
      'title' => $data['title'],
      'release_date' => !empty($data['year']) ? (string) $data['year']: NULL,
      'description' => $data['notes'] ?? NULL,
      'biography' => NULL,
      'genres' => $data['genres'] ?? [],
      'labels' => $labels,
      'image_url' => $data['images'][0]['uri'] ?? NULL,
      'website' => NULL,
      'url' => $data['uri'] ?? NULL,
      'duration_seconds' => NULL,
      'track_number' => NULL,
      'artists' => $artists,
      'album' => NULL,
      'tracks' => $tracks,
      'members' => [],
    ];
  }

  /**
   * Normalizes song details from the Discogs API.
   */
  protected function normalizeSong(array $track, array $release, int $trackNumber,): array {
    $artists = [];

    foreach ($track['artists'] ?? $release['artists'] ?? [] as $artist) {
      $artists[] = [
        'id' => (string) $artist['id'],
        'name' => $artist['name'],
      ];
    }

    $labels = [];

    foreach ($release['labels'] ?? [] as $label) {
      $labels[] = $label['name'];
    }

    return [
      'id' => $release['id'] . ':' . $track['position'],
      'provider' => $this->getId(),
      'type' => self::TYPE_SONG,
      'title' => $track['title'],
      'release_date' => !empty($release['year']) ? (string) $release['year'] : NULL,
      'description' => NULL,
      'biography' => NULL,
      'genres' => $release['genres'] ?? [],
      'labels' => $labels,
      'image_url' => $release['images'][0]['uri'] ?? NULL,
      'website' => NULL,
      'url' => $release['uri'] ?? NULL,
      'duration_seconds' => $this->normalizeDuration($track['duration'] ?? NULL),
      'track_number' => $trackNumber,
      'artists' => $artists,
      'album' => [
        'id' => !empty($release['master_id']) ? (string) $release['master_id'] : NULL,
        'title' => $release['title'],
      ],
      'tracks' => [],
      'members' => [],
    ];
  }

  protected function normalizeDuration(?string $duration): ?int {
    if ($duration === NULL || $duration === '') {
      return NULL;
    }

    $parts = explode(':', $duration);

    $seconds = 0;

    foreach ($parts as $part) {
      $seconds = $seconds * 60 + (int) $part;
    }

    return $seconds;
  }
}
