<?php

use App\Actions\Tmdb\DiscoverSeries;
use App\Enums\TitleType;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * @param  list<array<string, mixed>>  $results
 */
function fakeDiscoverSeries(array $results = []): void
{
    Http::preventStrayRequests();
    Http::fake([
        config('services.tmdb.base_url').'/discover/tv?*' => Http::response(['results' => $results]),
    ]);
}

test('each filter is sent to tmdb as a list of alternatives', function () {
    fakeDiscoverSeries();

    app(DiscoverSeries::class)->discover(genres: [18, 80], keywords: [83, 1612], page: 2);

    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        expect($query)->toEqual([
            'page' => '2',
            'sort_by' => 'popularity.desc',
            'vote_count_gte' => '500',
            'with_genres' => '18|80',
            'with_keywords' => '83|1612',
        ]);

        return true;
    });
});

test('empty filters are left out of the request', function () {
    fakeDiscoverSeries();

    app(DiscoverSeries::class)->discover(genres: [18], keywords: []);

    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        expect($query)->toHaveKey('with_genres', '18')
            ->not->toHaveKey('with_keywords');

        return true;
    });
});

test('discovered series are returned as title data', function () {
    fakeDiscoverSeries([[
        'id' => 1396,
        'name' => 'Breaking Bad',
        'first_air_date' => '2008-01-20',
        'overview' => 'A teacher turns to crime.',
        'poster_path' => '/breakingbad.jpg',
        'popularity' => 90.5,
        'vote_average' => 8.9,
    ]]);

    $series = app(DiscoverSeries::class)->discover(genres: [18], keywords: []);

    expect($series)->toBe([[
        'tmdb_id' => 1396,
        'type' => TitleType::Tv,
        'name' => 'Breaking Bad',
        'release_year' => 2008,
        'overview' => 'A teacher turns to crime.',
        'poster_path' => '/breakingbad.jpg',
        'popularity' => 90.5,
        'vote_average' => 8.9,
    ]]);
});
