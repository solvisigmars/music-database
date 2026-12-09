<?php

declare(strict_types=1);

namespace Drupal\spotify_lookup;

use Drupal\Core\Form\FormStateInterface;
use Drupal\musicsearch\MusicProviderInterface;
use GuzzleHttp\ClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;


class SpotifyLookupService implements MusicProviderInterface
{

  public function __construct(
    protected readonly ClientInterface        $client,
    protected readonly ConfigFactoryInterface $configFactory,
  )
  {
  }

  /**
   * Retrieve an access token from the Spotify API using the client id and client secret
   */
  private function getAccessToken(): string
  {
    // Retrieve Spotify credentials from Drupal configuration
    $config = $this->configFactory->get('spotify_lookup.settings');
    $client_id = (string)$config->get('client_id');
    $client_secret = (string)$config->get('client_secret');

    // Send an authentication request to Spotify.
    $response = $this->client->post(
      'https://accounts.spotify.com/api/token',
      [
        'auth' => [$client_id, $client_secret],
        'form_params' => [
          'grant_type' => 'client_credentials',
        ]
      ]
    );
    $data = json_decode((string)$response->getBody(), TRUE);
    return $data['access_token'];
  }

  public function getId(): string
  {
    return 'spotify';
  }

  public function getLabel(): string
  {
    return 'Spotify';
  }

  public function supportsType(string $type): bool
  {
    return in_array($type, [
      self::TYPE_ALBUM,
      self::TYPE_SONG,
      self::TYPE_ARTIST,
    ], TRUE);
  }

  public function search(string $query, string $type, int $limit = 10): array
  {
    $spotify_type = match ($type) {
      self::TYPE_ALBUM => "album",
      self::TYPE_ARTIST => "artist",
      self::TYPE_SONG => "track",
      default => throw new \InvalidArgumentException("Unknown spotify type: $type"),
    };
    try {
      $response = $this->client->request(
        'GET',
        'https://api.spotify.com/v1/search',
        [
          'headers' => [
            'Authorization' => 'Bearer ' . $this->getAccessToken(),
          ],
          'query' => [
            'q' => $query,
            'type' => $spotify_type,
            'market' => 'IS',
            'limit' => $limit,
          ]
        ],
      );
      $data = json_decode((string)$response->getBody(), TRUE, flags: JSON_THROW_ON_ERROR);
    } catch (BadResponseException $e) {
      $response = $e->getResponse();
      throw new \RuntimeException("Could not fetch https://api.spotify.com/v1/search: the server answered {$response->getStatusCode()} {$response->getReasonPhrase()}.", previous: $e);

    }
    catch (GuzzleException $e) {
      throw new \RuntimeException("Could not fetch https://api.spotify.com/v1/search: {$e->getMessage()}", previous: $e);

    }
    catch (\JsonException $e) {
      throw new \RuntimeException("The Spotify API response is not valid JSON: {$e->getMessage()}", previous: $e);
    }
    $items = $data[$spotify_type . 's']['items'] ?? [];

    $results = [];
    foreach ($items as $item) {
      $artists = array_column($item['artists'] ?? [], 'name');
      $release_date = $item['release_date'] ?? $item['album']['release_date'] ?? NULL;
      $results[] = [
        'id' => $item['id'],
        'provider' => $this->getId(),
        'type' => $type,
        'title' => $item['name'],
        'artist' => !empty($artists) ? implode(', ', $artists) : NULL,
        'year' => $release_date ? (int)substr($release_date, 0, 4) : NULL,
        'image_url' => $item['images'][0]['url'] ?? $item['album']['images'][0]['url'] ?? NULL,
      ];
    }
    return $results;
  }

  public function getDetails(string $id, string $type): array
  {
    $spotify_type = match ($type) {
      self::TYPE_ALBUM => "album",
      self::TYPE_ARTIST => "artist",
      self::TYPE_SONG => "track",
      default => throw new \InvalidArgumentException("Unknown spotify type: $type"),
    };

    try {
      $response = $this->client->request(
        'GET',
        'https://api.spotify.com/v1/' . $spotify_type . 's/' . $id,
        [
          'headers' => [
            'Authorization' => 'Bearer ' . $this->getAccessToken(),
          ],

          'query' => [
            'market' => 'IS',
          ]
        ],
      );
      $data = json_decode((string)$response->getBody(), TRUE, flags: JSON_THROW_ON_ERROR);
    }
    catch (BadResponseException $e) {
      $response = $e->getResponse();
      throw new \RuntimeException("Could not fetch https://api.spotify.com/v1/' . $spotify_type. 's/' . $id: the server answered {$response->getStatusCode()} {$response->getReasonPhrase()}.", previous: $e);
    }
    catch (GuzzleException $e) {
      throw new \RuntimeException("Could not fetch https://api.spotify.com/v1/' . $spotify_type. 's/' . $id: {$e->getMessage()}", previous: $e);
    }
    catch (\JsonException $e) {
      throw new \RuntimeException("The Spotify API response is not valid JSON: {$e->getMessage()}", previous: $e);
    }

    $artists = [];

    foreach ($data['artists'] ?? [] as $artist) {
      $artists[] = [
        'id' => $artist['id'],
        'name' => $artist['name'],
      ];
    }

    $tracks = [];
    foreach ($data['tracks']['items'] ?? [] as $track) {
      $tracks[] = [
        'id' => $track['id'],
        'title' => $track['name'],
        'track_number' => $track['track_number'],
        'duration_seconds' => (int) round($track['duration_ms'] / 1000),
      ];
    }

    return [
      'id' => $id,
      'provider' => $this->getId(),
      'type' => $type,
      'title' => $data['name'],
      'release_date' => $data['release_date'] ?? $data['album']['release_date'] ?? NULL,
      'description' => NULL,
      'biography' => NULL,
      'genres' => $data['genres'] ?? [],
      'labels' => isset($data['label']) ? [$data['label']] : [],
      'image_url' => $data['images'][0]['url'] ?? $data['album']['images'][0]['url'] ?? NULL,
      'website' => NULL,
      'url' => $data['external_urls']['spotify'] ?? NULL,
      'duration_seconds' => isset($data['duration_ms'])
        ? (int) round($data['duration_ms'] / 1000)
        : NULL,
      'track_number' => $data['track_number'] ?? NULL,
      'artists' => $artists,
      'album' => isset($data['album']) ? [
        'id' => $data['album']['id'],
        'title' => $data['album']['name'],
      ] : NULL,
      'tracks' => $tracks,
      'members' => [],
    ];
  }
}
