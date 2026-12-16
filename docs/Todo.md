# Todo

Design and reasoning live in `docs/plan.md`. This file is the to-do list. Tick or delete tasks when they're done; git keeps the history.

## Where I left off

_Rewrite this whenever you stop for a while._

Phases 0–3 are done: TMDb sync, search, ratings, streaming services, and the taste profile (`UpdateAttributeAffinities` plus the `/taste-profile` page). Phase 4 has started: `FetchGenericCandidatePool` runs daily and fills `generic_pool_titles`. Next up is personalized candidate generation (the first task under "Now").

## Now: Phase 4, recommendations

Build these in order. Each one builds on the one before.

- [ ] **Add TMDb discover methods to `TmdbClient`**
    - What: Add `discoverMovies(array $filters, int $page = 1)` and `discoverSeries(...)`. Pass through `with_genres`, `with_cast`, `with_crew`, `with_people`, `with_keywords`, `sort_by` and a `vote_count.gte` floor. Reuse `cachedDiscover()` with the cache key built from the query string. Add matching actions in `app/Actions/Tmdb/` (like `GetPopularMovies`) that map results to the same shape (`tmdb_id`, etc.).
    - Where: `app/Integrations/TmdbClient.php`, `app/Actions/Tmdb/`
    - Done when: a feature test with `Http::fake()` shows the filters reach the request and the results map correctly.
    - Notes: TV discover has no `with_cast`/`with_crew`. Only genres and keywords filter TV, and people-based queries can only target movies. Look at what `/discover/tv` supports before deciding.

- [ ] **Personalized candidate generation**
    - What: A new action, e.g. `BuildCandidatePool`, that:
        1. Reads the user's strongest positive affinities from `attribute_affinities`, skipping low-confidence ones (`AttributeAffinity::isLowConfidence()`). Weight by `affinity_score * confidence`. Take the top 5 genres, 10 people and 10 keywords. Make the limits config values in `config/recommendations.php`.
        2. Runs one discover call per attribute (or small combinations), for both movie and TV where it applies.
        3. Unions the results with `GenericPoolTitle`, dedupes, and drops titles the user has rated.
        4. Lazily syncs each new title through `GetMovie` / `GetSeries` so genres, credits and keywords exist locally for scoring.
    - Where: `app/Actions/`, `config/recommendations.php`
    - Done when: tests show (a) the pool includes discover results and generic titles, (b) rated titles are excluded, (c) low-confidence and negative affinities don't drive queries, and (d) a user with no affinities gets just the generic pool (cold start).
    - Notes: Syncing a new title makes several TMDb calls. Running this per user inside a web request will be slow, so plan to run it in a queued job (next task).

- [ ] **Store each user's candidate pool and keep it fresh**
    - What: A `user_candidate_titles` table (`user_id`, `title_id`, `source`: personalized/generic, timestamps), filled by a queued job, e.g. `BuildUserCandidatePool`. Replace the user's rows in one transaction, the same way `FetchGenericCandidatePool` does. Trigger it:
        - after `UpdateAttributeAffinities` finishes (dispatch at the end of `handle()`, or chain it from `RatingObserver`)
        - daily, for users whose pool is older than the time limit
    - Where: migration + model via `make:model`, `app/Jobs/`, `routes/console.php`
    - Done when: tests show the job replaces the pool, a recompute triggers a rebuild, and the daily schedule only rebuilds stale pools.
    - Notes: Use a table rather than the cache store so scoring can join against it in SQL. Also drop a title from the user's pool when they rate it, or filter rated titles out when reading. Filtering at read time is simpler.

- [ ] **Scoring service (match score)**
    - What: An action, e.g. `ScoreCandidates`, that gives each title in the user's pool the sum of `affinity_score * confidence` over every attribute it carries: genres, keywords, people (using the same `ConstrainToCountedCredits` rules as the affinity job, so a bit-part actor doesn't count) and decade. Normalize to 0–100 against the pool (start with min-max). Return the score and the top contributing attributes, so the UI can say why ("Because you like: Sci-Fi, Denis Villeneuve").
    - Where: `app/Actions/`
    - Done when: tests show a title sharing strong positive attributes outscores one sharing negative ones, a title sharing nothing scores at the bottom, the scores cover 0–100, and the "because" attributes are the biggest contributors.
    - Notes: Low-confidence affinities have small weights anyway, thanks to `confidence`, so including them is fine here. Decide whether to use TMDb `vote_average` as a tie-breaker.

- [ ] **Separate, shorter refresh for title watch providers**
    - What: Right now a title's watch providers only re-sync when its metadata goes stale (`Title::isStale`, 30 days). The plan calls for a much shorter time limit for providers. Add `services.tmdb.watch_providers_ttl_hours` (24–48) and an action that re-fetches only providers (`TmdbClient::movieProviders` / `seriesProviders`, then `SyncTitleWatchProviders`) when the oldest `title_watch_provider.fetched_at` for the title is past the limit.
    - Where: `app/Actions/`, `config/services.php`, `app/Models/Title.php`
    - Done when: tests show stale providers re-fetch and fresh ones don't.
    - Notes: A title with no US providers has no pivot rows, so it has no `fetched_at`. You'll need a `titles.watch_providers_fetched_at` column (cleaner) or the stale check will always pass for those titles. Run the refresh for the user's candidate pool in `BuildUserCandidatePool`, not on page load.

- [ ] **Recommendations page**
    - What: A `RecommendationsController@index` route (`/recommendations`, auth, named `recommendations`) that renders `recommendations.tsx`. It lists the scored titles sorted by match score: poster, title, year, type, match score, "because" attributes, and badges for streaming services the user has. Filters, as query params: type (movie/series), genre, and "only on my services". Paginate, or cap at ~50.
    - Where: `app/Http/Controllers/`, `routes/web.php`, `resources/js/pages/recommendations.tsx` (+ `.test.tsx`, like the other pages)
    - Done when: feature tests cover auth, sorting, each filter and rated-title exclusion, and the page component test renders the list and filters.
    - Notes: Follow `ratings.tsx` / `taste-profile.tsx` for layout and components. Score on read for now. Only cache scores if it turns out to be slow.

- [ ] **Empty and pending states for recommendations**
    - What: (a) Below `recommendations.minimum_profile_ratings` ratings, show a "Rate at least N titles" empty state that links to search/home, like the one in `taste-profile.tsx`. (b) If the pool hasn't been built yet, show a "Building your recommendations…" state. Consider an Inertia deferred prop or polling here.
    - Where: `recommendations.tsx`, controller
    - Done when: tests cover both states.

- [ ] **Link to Recommendations from the app**
    - What: Add it to `navbar-account-popover.tsx` (next to Ratings / Taste profile). Consider a "Recommended for you" row on the home page (`HomeController` / `welcome.tsx`) for logged-in users.
    - Done when: the link shows for logged-in users, and the home row renders when there are recommendations.

## Next: Phase 5, polish

- [ ] **Schedule a refresh of stale title metadata**
    - What: `titles:refresh-rated` (`RefreshRatedTitlesCommand`) exists but isn't scheduled. Either schedule it weekly in `routes/console.php`, or replace it with a job that only re-syncs stale titles (`is_stale`) among rated and candidate-pool titles, so it doesn't re-fetch everything every time.
    - Done when: a schedule test, or a check of `schedule:list`, shows it's registered, and the command/job test covers "only stale titles".
    - Notes: The command also recomputes everyone's affinities. Decide whether that's still wanted on a schedule.

- [ ] **Check the empty and loading states across the app**
    - What: Walk through each page as a brand-new user (0 ratings, no services): home, ratings, taste profile, watch providers, recommendations. Add `Empty` states or skeletons where something is missing.
    - Done when: every page reads sensibly with no data.

- [ ] **Update `plan.md` and the README** once Phase 4 ships, so they describe what was built.

## Later / ideas

- [ ] **Similar titles on movie and series pages**
    - What: A "More like this" row on `movie.tsx` / `series.tsx`. Simplest version: TMDb `/movie/{id}/recommendations` (or `/similar`). Personalized version: score those results with the match-score service when logged in, and sort by it.
    - Depends on: the scoring service.

- [ ] **Predicted rating on unrated title pages**
    - What: On a title the user hasn't rated, show "We think you'd rate this ~7/10". Start from the user's mean rating plus the title's weighted affinity sum (the raw, un-normalized score from the scoring service), clamped to 1–10. Show the "because" attributes, and hide it when confidence is too low.
    - Depends on: the scoring service. Worth checking whether the predictions match your real ratings, e.g. by predicting each rated title from all the other ratings.

- [ ] **Open questions from `plan.md`**
    - Is TMDb keywords a good enough stand-in for "themes"?
    - Candidate pool mix (personalized vs. generic counts) and the pool time limit: tune once you're using it.
    - Region is hardcoded to `US` (`SyncTitleWatchProviders::REGION`, `TmdbClient::allMovieProviders`). Only revisit if you need another region.
