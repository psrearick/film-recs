<?php

use App\Actions\Tmdb\DiscoverMovies;
use App\Enums\TitleType;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * @param  list<array<string, mixed>>  $results
 */
function fakeDiscoverMovies(array $results = []): void
{
    Http::preventStrayRequests();
    Http::fake([
        config('services.tmdb.base_url').'/discover/movie?*' => Http::response(['results' => $results]),
    ]);
}

test('each filter is sent to tmdb as a list of alternatives', function () {
    fakeDiscoverMovies();

    app(DiscoverMovies::class)->discover(genres: [28, 878], cast: [6384, 2], crew: [10], keywords: [83, 1612], page: 2);

    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        expect($query)->toEqual([
            'page' => '2',
            'sort_by' => 'popularity.desc',
            'vote_count_gte' => '500',
            'with_genres' => '28|878',
            'with_cast' => '6384|2',
            'with_crew' => '10',
            'with_keywords' => '83|1612',
        ]);

        return true;
    });
});

test('empty filters are left out of the request', function () {
    fakeDiscoverMovies();

    app(DiscoverMovies::class)->discover(genres: [28], cast: [], crew: [], keywords: []);

    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        expect($query)->toHaveKey('with_genres', '28')
            ->not->toHaveKey('with_cast')
            ->not->toHaveKey('with_crew')
            ->not->toHaveKey('with_keywords');

        return true;
    });
});

test('discovered movies are returned as title data', function () {
    fakeDiscoverMovies([[
        'id' => 603,
        'title' => 'The Matrix',
        'release_date' => '1999-03-30',
        'overview' => 'A hacker learns the truth.',
        'poster_path' => '/matrix.jpg',
        'popularity' => 82.5,
        'vote_average' => 8.2,
    ]]);

    $movies = app(DiscoverMovies::class)->discover(genres: [28], cast: [], crew: [], keywords: []);

    expect($movies)->toBe([[
        'tmdb_id' => 603,
        'type' => TitleType::Movie,
        'name' => 'The Matrix',
        'release_year' => 1999,
        'overview' => 'A hacker learns the truth.',
        'poster_path' => '/matrix.jpg',
        'popularity' => 82.5,
        'vote_average' => 8.2,
    ]]);
});
