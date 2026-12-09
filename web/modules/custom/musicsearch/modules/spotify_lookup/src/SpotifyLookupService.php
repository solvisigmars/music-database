<?php

declare(strict_types=1);

namespace Drupal\spotify_lookup;

use Drupal\Core\Form\FormStateInterface;
use Drupal\musicsearch\MusicProviderInterface;
use GuzzleHttp\ClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;


class SpotifyLookupService implements MusicProviderInterface {

  public function __construct(
    protected readonly ClientInterface $client,
    protected readonly ConfigFactoryInterface $configFactory,
  ) {}
  /**
   * Retrieve an access token from the Spotify API using the client id and client secret
   */
  private function getAccessToken(): string {
    // Retrieve Spotify credentials from Drupal configuration
    $config = $this->configFactory->get('spotify_lookup.settings');
    $client_id = (string) $config->get('client_id');
    $client_secret = (string) $config->get('client_secret');

    // Send an authentication request to Spotify.
    $response = $this->client->post (
      'https://accounts.spotify.com/api/token',
      [
        'auth' => [$client_id, $client_secret],
        'form_params' => [
          'grant_type' => 'client_credentials',
        ]
      ]
    );
    $data = json_decode((string) $response->getBody(), TRUE);
    return $data['access_token'];
  }
  public function getId(): string {
    return 'spotify';
  }

  public function getLabel(): string
  {
    return 'Spotify';
  }

  public function supportsType(string $type): bool {
    return in_array($type, [
      self::TYPE_ALBUM,
      self::TYPE_SONG,
      self::TYPE_ARTIST,
    ], TRUE);
  }

  public function search(string $query, string $type, int $limit = 10): array {
    return [];
  }
  public function getDetails(string $id, string $type): array
  {
    throw new \LogicException('Not implemented yet.');
  }


}
