<?php

use App\Jobs\UpdateWatchProviders;
use App\Models\WatchProvider;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * @param  list<mixed>  $movieProviders
 * @param  list<mixed>  $seriesProviders
 */
function fakeAllWatchProviders(array $movieProviders = [], array $seriesProviders = [], int $seriesStatus = 200): void
{
    Http::fake([
        config('services.tmdb.base_url').'/watch/providers/movie?watch_region=US' => Http::response(['results' => $movieProviders]),
        config('services.tmdb.base_url').'/watch/providers/tv?watch_region=US' => Http::response(['results' => $seriesProviders], $seriesStatus),
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
});

test('saves movie and series providers, storing one offered for both only once', function () {
    $netflix = ['provider_id' => 8, 'provider_name' => 'Netflix', 'logo_path' => '/netflix.jpg'];
    fakeAllWatchProviders(
        movieProviders: [$netflix, ['provider_id' => 2, 'provider_name' => 'Apple TV', 'logo_path' => '/appletv.jpg']],
        seriesProviders: [$netflix, ['provider_id' => 15, 'provider_name' => 'Hulu', 'logo_path' => null]],
    );

    UpdateWatchProviders::dispatch();

    expect(WatchProvider::query()->orderBy('tmdb_id')->get(['tmdb_id', 'name', 'logo_path'])->toArray())->toBe([
        ['tmdb_id' => 2, 'name' => 'Apple TV', 'logo_path' => '/appletv.jpg'],
        ['tmdb_id' => 8, 'name' => 'Netflix', 'logo_path' => '/netflix.jpg'],
        ['tmdb_id' => 15, 'name' => 'Hulu', 'logo_path' => null],
    ]);
});

test('updates a known provider in place and keeps providers tmdb no longer lists', function () {
    $renamed = WatchProvider::factory()->create(['tmdb_id' => 1899, 'name' => 'HBO Max', 'logo_path' => '/old.jpg']);
    $unlisted = WatchProvider::factory()->create(['tmdb_id' => 500]);
    fakeAllWatchProviders(movieProviders: [['provider_id' => 1899, 'provider_name' => 'Max', 'logo_path' => '/new.jpg']]);

    UpdateWatchProviders::dispatch();

    $this->assertDatabaseCount('watch_providers', 2);
    $this->assertDatabaseHas('watch_providers', ['id' => $renamed->id, 'tmdb_id' => 1899, 'name' => 'Max', 'logo_path' => '/new.jpg']);
    $this->assertModelExists($unlisted);
});

test('drops malformed results while saving valid ones', function () {
    fakeAllWatchProviders(movieProviders: ['not-a-provider', ['provider_id' => 8, 'provider_name' => 'Netflix', 'logo_path' => '/netflix.jpg']]);

    UpdateWatchProviders::dispatch();

    expect(WatchProvider::query()->pluck('tmdb_id')->all())->toBe([8]);
});

test('saves nothing when one of the provider requests fails', function () {
    Sleep::fake();
    fakeAllWatchProviders(
        movieProviders: [['provider_id' => 8, 'provider_name' => 'Netflix', 'logo_path' => '/netflix.jpg']],
        seriesStatus: 500,
    );

    expect(fn () => UpdateWatchProviders::dispatch())->toThrow(RequestException::class);

    $this->assertDatabaseEmpty('watch_providers');
});
