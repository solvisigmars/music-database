<?php

declare(strict_types=1);

namespace Drupal\musicsearch;

/**
 * Defines a common interface for music lookup providers.
 */
interface MusicProviderInterface {

  /**
   * The supported music types.
   */
  public const TYPE_ALBUM = 'album';
  public const TYPE_SONG = 'song';
  public const TYPE_ARTIST = 'artist';

  /**
   * Returns the machine name of the provider.
   *
   * @return string
   *   The provider ID, for example 'spotify' or 'discogs'.
   */
  public function getId(): string;

  /**
   * Returns the human-readable name of the provider.
   *
   * @return string
   *   The provider name.
   */
  public function getLabel(): string;

  /**
   * Checks whether the provider supports a music type.
   *
   * @param string $type
   *   The music type: album, song or artist.
   *
   * @return bool
   *   TRUE if the music type is supported.
   */
  public function supportsType(string $type): bool;

  /**
   * Searches the provider for music.
   *
   * @param string $query
   *   The search string entered by the user.
   * @param string $type
   *   The music type: album, song or artist.
   * @param int $limit
   *   The maximum number of results to return.
   *
   * @return array<int, array{
   *   id: string,
   *   provider: string,
   *   type: string,
   *   title: string,
   *   artist: string|null,
   *   year: int|null,
   *   image_url: string|null
   * }>
   *   A list of normalized search results.
   *   An empty array if no results are found.
   */
  public function search(
    string $query,
    string $type,
    int $limit = 10,
  ): array;

  /**
   * Retrieves detailed information about a music item.
   *
   * Missing scalar values must be NULL.
   * Missing collections must be empty arrays.
   * External identifiers must be strings when available.
   * Durations must be expressed in seconds.
   * Release dates must use YYYY-MM-DD, YYYY-MM or YYYY.
   *
   * @param string $id
   *   The external identifier used by the provider.
   * @param string $type
   *   The music type: album, song or artist.
   *
   *
   *   The normalized mu@return array{
   *    id: string,
   *    provider: string,
   *    type: string,
   *    title: string,
   *    release_date: string|null,
   *    description: string|null,
   *    biography: string|null,
   *    genres: string[],
   *    labels: string[],
   *    image_url: string|null,
   *    website: string|null,
   *    url: string|null,
   *    duration_seconds: int|null,
   *    track_number: int|null,
   *    artists: array<int, array{
   *      id: string|null,
   *      name: string
   *    }>,
   *    album: array{
   *      id: string|null,
   *      title: string
   *    }|null,
   *    tracks: array<int, array{
   *      id: string|null,
   *      title: string,
   *      track_number: int|null,
   *      duration_seconds: int|null
   *    }>,
   *    members: array<int, array{
   *      id: string|null,
   *      name: string
   *    }>
   *  }sic information.
   */
  public function getDetails(string $id, string $type): array;

}
