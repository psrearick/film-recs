<?php

use App\Enums\CreditType;
use App\Jobs\UpdateAttributeAffinities;
use App\Models\Genre;
use App\Models\Keyword;
use App\Models\Person;
use App\Models\Rating;
use App\Models\Title;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake([UpdateAttributeAffinities::class]);
});

function rateTitleForProfile(User $user, int $score, array $attributes = []): Title
{
    $title = Title::factory()->movie()->create($attributes);
    Rating::factory()->for($user)->for($title)->create(['score' => $score]);

    return $title;
}

test('a guest cannot list the titles behind an affinity', function () {
    $response = $this->getJson(route('taste-profile.titles', ['type' => 'genre', 'id' => 1]));

    $response->assertUnauthorized();
});

test('genre titles are the user\'s rated titles with that genre, highest rated first', function () {
    $user = User::factory()->create();
    $genre = Genre::factory()->create();
    $okTitle = rateTitleForProfile($user, 6, ['name' => 'Arrival', 'release_year' => 2016, 'poster_path' => '/arrival.jpg']);
    $bestTitle = rateTitleForProfile($user, 9, ['name' => 'Dune']);
    $okTitle->genres()->attach($genre);
    $bestTitle->genres()->attach($genre);
    rateTitleForProfile($user, 10);
    $otherUsersTitle = rateTitleForProfile(User::factory()->create(), 3);
    $otherUsersTitle->genres()->attach($genre);

    $response = $this->actingAs($user)->getJson(route('taste-profile.titles', ['type' => 'genre', 'id' => $genre->id]));

    $response->assertOk()->assertExactJson(['titles' => [
        [
            'id' => $bestTitle->id,
            'tmdb_id' => $bestTitle->tmdb_id,
            'type' => 'movie',
            'name' => 'Dune',
            'release_year' => $bestTitle->release_year,
            'poster_path' => $bestTitle->poster_path,
            'score' => 9,
        ],
        [
            'id' => $okTitle->id,
            'tmdb_id' => $okTitle->tmdb_id,
            'type' => 'movie',
            'name' => 'Arrival',
            'release_year' => 2016,
            'poster_path' => '/arrival.jpg',
            'score' => 6,
        ],
    ]]);
});

test('keyword titles are the user\'s rated titles with that keyword', function () {
    $user = User::factory()->create();
    $keyword = Keyword::factory()->create();
    $title = rateTitleForProfile($user, 8);
    $title->keywords()->attach($keyword);
    rateTitleForProfile($user, 5);

    $response = $this->actingAs($user)->getJson(route('taste-profile.titles', ['type' => 'keyword', 'id' => $keyword->id]));

    $response->assertOk()->assertJsonPath('titles.*.id', [$title->id]);
});

test('person titles match the role and only include credits that count toward the affinity', function () {
    $user = User::factory()->create();
    $person = Person::factory()->create();
    $leadRole = rateTitleForProfile($user, 9);
    $leadRole->people()->attach($person, ['credit_type' => CreditType::Cast, 'billing_order' => 0]);
    $bitPart = rateTitleForProfile($user, 7);
    $bitPart->people()->attach($person, ['credit_type' => CreditType::Cast, 'billing_order' => 40]);
    $directed = rateTitleForProfile($user, 5);
    $directed->people()->attach($person, ['credit_type' => CreditType::Director]);

    $response = $this->actingAs($user)->getJson(route('taste-profile.titles', [
        'type' => 'person',
        'id' => $person->id,
        'value' => 'cast',
    ]));

    $response->assertOk()->assertJsonPath('titles.*.id', [$leadRole->id]);
});

test('decade titles span the ten release years starting at the decade', function () {
    $user = User::factory()->create();
    $first = rateTitleForProfile($user, 9, ['release_year' => 1990]);
    $last = rateTitleForProfile($user, 8, ['release_year' => 1999]);
    rateTitleForProfile($user, 7, ['release_year' => 2000]);
    rateTitleForProfile($user, 7, ['release_year' => 1989]);

    $response = $this->actingAs($user)->getJson(route('taste-profile.titles', ['type' => 'decade', 'value' => '1990']));

    $response->assertOk()->assertJsonPath('titles.*.id', [$first->id, $last->id]);
});

test('score titles are every title the user gave that score', function () {
    $user = User::factory()->create();
    $title = rateTitleForProfile($user, 7, ['name' => 'Alien']);
    $anotherTitle = rateTitleForProfile($user, 7, ['name' => 'Blade Runner']);
    rateTitleForProfile($user, 8);

    $response = $this->actingAs($user)->getJson(route('taste-profile.titles', ['type' => 'score', 'value' => 7]));

    $response->assertOk()->assertJsonPath('titles.*.id', [$title->id, $anotherTitle->id]);
});

test('an unknown type or a person without a role is rejected', function (array $query, string $invalidField) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson(route('taste-profile.titles', $query));

    $response->assertUnprocessable()->assertJsonValidationErrors([$invalidField]);
})->with([
    'unknown type' => [['type' => 'studio', 'id' => 1], 'type'],
    'person without a role' => [['type' => 'person', 'id' => 1], 'value'],
    'person with an unknown role' => [['type' => 'person', 'id' => 1, 'value' => 'grip'], 'value'],
    'score out of range' => [['type' => 'score', 'value' => 11], 'value'],
]);
