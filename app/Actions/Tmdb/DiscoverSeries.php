<?php

namespace App\Actions\Tmdb;

use App\Actions\Tmdb\Traits\GetsSeries;
use App\Integrations\TmdbClient;
use Illuminate\Http\Client\ConnectionException;

readonly class DiscoverSeries
{
    use GetsSeries;

    public function __construct(private TmdbClient $tmdb) {}

    /**
     * @param  array<int>  $genres
     * @param  array<int>  $keywords
     * @return array<int, array<string, mixed>>
     *
     * @throws ConnectionException
     */
    public function discover(array $genres, array $keywords, int $page = 1): array
    {
        $filters = [];

        if (! empty($genres)) {
            $filters['with_genres'] = implode('|', $genres);
        }

        if (! empty($keywords)) {
            $filters['with_keywords'] = implode('|', $keywords);
        }

        return $this->getSeries($this->tmdb->discoverSeries($filters, $page));
    }
}
