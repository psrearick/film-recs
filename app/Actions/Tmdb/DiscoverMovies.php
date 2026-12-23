<?php

namespace App\Actions\Tmdb;

use App\Actions\Tmdb\Traits\GetsMovies;
use App\Integrations\TmdbClient;
use Illuminate\Http\Client\ConnectionException;

readonly class DiscoverMovies
{
    use GetsMovies;

    public function __construct(private TmdbClient $tmdb) {}

    /**
     * @param  array<int>  $genres
     * @param  array<int>  $cast
     * @param  array<int>  $crew
     * @param  array<int>  $keywords
     * @return array<int, array<string, mixed>>
     *
     * @throws ConnectionException
     */
    public function discover(array $genres, array $cast, array $crew, array $keywords, int $page = 1): array
    {
        $filters = [];

        if (! empty($genres)) {
            $filters['with_genres'] = implode('|', $genres);
        }

        if (! empty($cast)) {
            $filters['with_cast'] = implode('|', $cast);
        }

        if (! empty($crew)) {
            $filters['with_crew'] = implode('|', $crew);
        }

        if (! empty($keywords)) {
            $filters['with_keywords'] = implode('|', $keywords);
        }

        return $this->getMovies($this->tmdb->discoverMovies($filters, $page));
    }
}
