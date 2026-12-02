# Issues log — 2026-10-09 → 2026-10-20

Collected from Claude Code sessions over the last two weeks, to review after the 2026 contests are over.
Status: **DONE** = fixed and committed · **OPEN** = not fixed yet · **QUESTION** = needs a decision.

---

## Open — scoring / judging (`app/Http/Controllers/Api/ScoreApiController.php`)

### 1. Judging windows don't match between works and scores — DONE 11-10 (`69cdfc4`)
Found 2026-10-20 (evaluators Jure / Katarina couldn't score).

| Endpoint | Window it allows judges in |
|---|---|
| `WorkApiController::index` (judge's works list) | `end_date < now ≤ ceremony_date` |
| `ScoreApiController::index` | `jury_date ≤ now ≤ ceremony_date` |
| `ScoreApiController::store` / `update` / `finalize` | `jury_date ≤ now ≤ ceremony_date` |

Between `end_date` and `jury_date`, judges see the works and the 1–10 scale, but every save returns 403.
**Fix:** one shared window everywhere: `jury_date->startOfDay() ≤ now ≤ ceremony_date->endOfDay()`.

### 2. Ceremony day can be blocked — DONE 11-10 (`69cdfc4`, with #1)
`ceremony_date` is a datetime. If it's stored as midnight, `now > ceremony_date` for the whole ceremony day, even though the window is meant to include it. Covered by the `endOfDay()` fix in #1.

### 3. Only `judge` and `admin` roles can score — DONE 11-10 (`6c62be5`, dam-fe `67e7c57`, `5218ab5`)
**Decided 11-10:** only judges score. Admins and superadmins see exactly what judges see on the rate page, read-only (Rate link in the menu, no score popups or Save button).
`store()`, `update()`, `finalize()` check `in_array($user->role, ['judge', 'admin'])`, and `index()` only uses the judge view for `role === 'judge'`.
A `superadmin` (or `organizer`) acting as an evaluator gets `{"message":"Unauthorized"}` (seen 2026-10-12).
**Decide:** should superadmin / organizer be allowed to score? If yes, add `JUDGING_ROLES = ['judge','admin','superadmin']` and use it in all four methods.

### 4. `show()` returns 403 when the judge hasn't scored a work yet — DONE 11-10 (`9ad3627`)
Found 2026-10-12. Treats "no scores yet" as "not yours". The query is already limited to the user's own scores in their team, so it should return an empty list instead of 403.

### 5. First click fills the other criteria with 1 — DONE 11-10 (`538b516`)
**Data check:** scores saved before this fix may still hold 1s that judges never entered. They can't be told apart from a real 1, so only judges can confirm them before `contest:update-results`.
`store()` creates the score row with the two unscored criteria set to **1**. Clicking creativity = 7 also saves link = 1 and aesthetic = 1, which judges read as scores they "didn't enter".
**Fix:** leave unscored criteria null/0 so they show as empty.

### 6. `finalize` can create locked empty scores — DONE 11-10 (`11d2daf`), data cleanup OPEN
`finalize` uses `firstOrNew`. Finalizing a work that was never scored creates a 0/0/0 row with `is_finalized = true`, which shows as empty and can't be edited.
**Fix:** finalize should refuse to create a score and refuse to finalize an incomplete one.
**Data cleanup (after checking):** find finalized 0/0/0 rows where `created_at = updated_at` and un-finalize/delete them.

### 7. No unique index on `scores (work_id, user_id)` — DONE 11-10 (`675c3e4`), deploy step OPEN
**Deploy:** run `php artisan scores:dedupe` on production, review the list, run it with `--force`, then `php artisan migrate`. The migration stops if duplicates are left.
Two quick clicks can create two rows for the same judge and work. Add a unique index (after de-duplicating existing rows).

### 8. Front end swallows score errors — DONE 11-10 (dam-fe `dab6448`)
When the API returns 403, the click just looks like it does nothing. The rate page should show the API's error message.

### 28. `store()` doesn't validate the score it saves — OPEN
Found 2026-11-10. `ScoreApiController::store` validates `creativity_score` / `link_score` / `aesthetic_score`, which the front end never sends, and saves `attribute` / `score` unchecked. A score of 50, or a missing `attribute`, is accepted (the second creates or saves a row with nothing set). `update()` already validates them.
**Fix:** validate `attribute` (`in:creativity_score,link_score,aesthetic_score`) and `score` (`integer|min:1|max:10`) in `store`, like `update`.

---

## Open — contests / works

### 9. Admin works list (`GET /api/works`) has no contest filter — OPEN
Found 2026-10-20. In `WorkApiController::index`, the admin branch is `Work::with('details')->paginate()`. It is only limited by team, so an admin sees every contest's works mixed together (163 = 100 from 2025 + 63 from 2026 for the SL team).
A fix was written and then reverted (per request) so it can be reviewed later:

```php
if ($user->role === 'admin') {
    // Default to the team's latest contest so past years don't mix in;
    // pass ?contest_id= to view an older contest.
    $contestId = $request->get('contest_id')
        ?? Contest::where('team_id', $user->current_team_id)
            ->orderByDesc('start_date')
            ->value('id');

    $works = Work::where('contest_id', $contestId)
        ->with('details')
        ->paginate($perPage);
```
dam-fe would also need a contest/year selector that sends `contest_id`.

### 10. Judge works list picks a contest without ordering — OPEN
`WorkApiController::index` (judge branch) uses `->firstOrFail()` with no `orderBy`. If two contests of a team overlap the window, which one a judge gets is arbitrary.

### 11. `getContest` returns 404 after submissions close — OPEN (not verified on server)
`ContestApiController::getContest` looks for a contest with `end_date > now`. Once a team's contest has ended (e.g. SL contest 27 ended 2026-10-14) it returns 404. Check what dam-fe does with that response.

### 12. Contests get edited for a new year instead of created — OPEN (process + data)
Found 2026-10-20. SL contest 13 ("Postani Donavski umetnik 2025") had been renamed and re-dated for 2026, so the 2025 and 2026 works were in one contest. The 2025 works showed up in 2026 judging with their locked 2025 scores, and `contest:update-results` would have re-ranked the 2025 works on the 2026 ceremony date.
**Data fix — DONE via SQL on production:** created contest 27 for 2026, moved the 63 works from 2026 (ids 1112–1519) to it, and restored contest 13's 2025 dates (2025-09-24 / 10-27 / 10-28 / 11-07). After the fix, no other contest mixed years.
**Still open:**
- Prevent it from happening again: e.g. a Nova "Duplicate for new year" action, or block date changes on a contest that already has works/diplomas from an earlier year.
- Check that `contest_user` (judges) and `sponsors` were also set up for contest 27.

### 13. Unscored works get total 3 in results — QUESTION
`UpdateContestResults` uses `?: 3` as a fallback total for works with no scores. Confirm this is intended.

### 14. Only `contest:update-results` can be run per country — OPEN
Found 2026-10-19. `app:send-to-international-contest`, `app:notify-contest-end` and `app:notify-new-contest` have no `--team` / `--contest` option and always process every country.

### 15. Pint style issue in `WorkApiController.php` — OPEN (cosmetic)
`./vendor/bin/pint --test` reports `class_attributes_separation` (spacing between class members). Existing issue, not from recent changes.

### 20. Tied scores never share a rank — DONE 10-27 (uncommitted)
Found 2026-10-27. `UpdateContestResults` sorts each `(type, age_group)` group by `total_score` and assigns `rank = index + 1`. Two works with the same total get ranks 1 and 2, and which one wins is arbitrary (SQL row order). Ties are likely, because `works.total_score` is an `unsignedInteger` sum of judges' totals.
`app:send-to-international-contest` now sends **every** rank 1 work (see Done, 10-27), so once this is fixed, works tied for first place all go to the international contest.
**Fix:** standard competition ranking (1, 1, 3…). Keep the previous work's rank when its score equals the current one:

```php
$rankedWorks = $groupedWorks->sortByDesc('total_score')->values();
$previousScore = null;
$previousRank = 0;

foreach ($rankedWorks as $index => $work) {
    $work->rank = $work->total_score === $previousScore ? $previousRank : $index + 1;
    $previousScore = $work->total_score;
    $previousRank = $work->rank;
    $work->save();
}
```
Also check:
- Diploma templates / dam-fe: anything that assumes one work per rank, e.g. "1st place" shown once per category.
- `award_rank`: if prizes are set from `rank`, decide how tied prizes are handled.
- ~~Add a test~~ done: `test_works_with_equal_scores_share_a_rank` (30, 30, 15, 3 → 1, 1, 3, 4).

---

## Feature requests

### 16. Impersonate users on the front end — OPEN
Admins should be able to log into dam-fe as a judge or participant to see exactly what they see. This would have made the 2026-10-20 "judges can't score" report much faster to reproduce.
Nova's built-in impersonation (configured in `config/nova.php` → `impersonation`) only switches the Nova web session. dam-fe authenticates with Sanctum tokens, so it doesn't carry over.
**Idea:** an admin-only endpoint (or Nova action) that issues a short-lived Sanctum token for the target user, marked as an impersonation token. dam-fe shows a "Viewing as X — stop" banner. Log who impersonated whom, and block impersonating superadmins.

### 17. Pseudo role for admins — OPEN
Let an admin temporarily act as another role (e.g. judge or participant) without changing their real `role`, so they can test those views and flows with their own account.
Several API checks compare `role` exactly (`role === 'judge'` in `ScoreApiController::index` and `WorkApiController::index`, `in_array($user->role, ['judge','admin'])` in store/update/finalize). Today an admin follows different code paths from a judge, which is why bugs only judges hit go unnoticed (see #1, #3).
**Idea:** a session/token-level "acting role" that only admins can set, read through one helper (e.g. `$user->effectiveRole()`) instead of `$user->role` in those checks. Related to #16; impersonation may cover most of this need.

### 18. Contest filter for works, diplomas and work details — OPEN (partly there)
With several years per team, every list needs a contest/year filter so past contests don't mix in (see #9, #12).

| Where | Status |
|---|---|
| Nova → Works | has **Contest** and **Contest Year** filters (`app/Nova/Work.php`) |
| Nova → Work Details | has **Contest** filter only (`ContestFilter(throughWork: true)`) — add **Contest Year** |
| Nova → Diplomas | **no filters** (`app/Nova/Diploma.php` `filters()` returns `[]`) — add `ContestFilter()` + `ContestYearFilter()`; `diplomas.contest_id` exists |
| Nova → Scores | **no filters** (`app/Nova/Score.php` `filters()` returns `[]`) — add `ContestFilter(throughWork: true)` + a year filter through work |
| API `GET /api/works` (admin) | no contest filter — see #9 |
| API diplomas / work details | check whether dam-fe lists them per contest; add an optional `?contest_id=` like #9 |

Note: `ContestYearFilter::apply` uses `whereHas('contest')`, so it only works on models with a direct `contest` relation (Work, Diploma). For Work Details and Scores it needs a `throughWork` variant like `ContestFilter`. Its default is the current year, so lists open on this year's contest.

### 19. Update Laravel, Nova and front-end dependencies (security) — OPEN
**Do this last, after all the other fixes (decided 11-10).** Go to the latest stable versions possible of Laravel, Nova, every Composer package and every npm package in all three projects, not just the security fixes.
Audited 2026-10-20 (local `composer.lock` / `package-lock.json`; production should match if deployed from the same lockfiles).

**Backend (`composer audit`): 61 advisories in 16 packages + 1 abandoned package.**

| Package | Installed | Advisories |
|---|---|---|
| laravel/framework | 11.29.0 (latest 13.38) | 8 (2 high, 4 medium) |
| league/commonmark | — | 15 (9 high) |
| guzzlehttp/guzzle / psr7 | — | 9 (1 high) / 4 medium |
| dompdf/dompdf | (via barryvdh/laravel-dompdf 3.0.0 → 3.1.2) | 6 medium/low |
| symfony/* (http-foundation, mime, process, routing, mailer, yaml, polyfill-intl-idn) | — | 15 (3 high) |
| phpunit/phpunit, psy/psysh, nesbot/carbon, league/flysystem | — | 1 each (phpunit high, dev-only) |
| norman-huth/nova-basic-package | — | **abandoned**, no replacement |

Other outdated direct deps: laravel/nova 4.35.4 (5.x available), laravel/sanctum 4.0.3 → 4.3.3, laravel/fortify 1.24.3 → 1.41.0, outl1ne/nova-settings 5.2.4 (6.x), norman-huth/nova-menu 1.8 (2.x), laravel/tinker 2.10 (3.x).

**Plan:**
1. Low risk first: `composer update` within current majors (Laravel 11.x latest, Sanctum, Fortify, Guzzle, Symfony, CommonMark, dompdf). Most advisories should clear here. Run `php artisan test`, then re-run `composer audit`.
2. Then majors as a separate project: Laravel 11 → 12 → 13, and Nova 4 → 5 (paid licence; check `auth.json` is valid). Nova 5 needs compatible versions of `outl1ne/nova-settings`, `norman-huth/nova-menu`, and the custom `nova_settings.team_id` schema (`TeamSettingsRepository`). Also rebuild `nova-components/Running` against Nova 5.
3. Replace `norman-huth/nova-basic-package` (abandoned).

**Front end (`npm audit`):**

| Project | Total | Critical | High | Notes |
|---|---|---|---|---|
| `dam` (Vite admin assets) | 16 | 1 (`form-data`) | 13 (vue, vite, axios, rollup, postcss…) | all fixable with `npm audit fix` |
| `nova-components/Running` (laravel-mix/webpack) | 54 | 7 (`elliptic`, `pbkdf2`, `sha.js`, `cipher-base`, `proxy-addr`, `shell-quote`, `websocket-driver`) | 27 | some have no fix within laravel-mix 6 (webpack-dev-server, chokidar, braces) |
| `dam-fe` (Vue CLI 5 / webpack) | 71 | 5 (`form-data`, `swiper`, `proxy-addr`, `shell-quote`, `websocket-driver`) | 42 | many fixes need major bumps (tailwindcss, postcss, webpack-dev-server) |

**Plan:**
1. `npm audit fix` (no `--force`) in all three, then rebuild and smoke-test. That clears most runtime ones (`axios`, `vue`, `form-data`, `swiper`).
2. Many of the rest are dev/build-server only (webpack-dev-server, chokidar, braces, ws) and don't ship to browsers, but they should still be cleaned up.
3. Longer term: move `dam-fe` off Vue CLI (in maintenance mode) to Vite, as the admin `dam` project already uses. Do the same for `nova-components/Running` if Nova 5's tooling allows it.

Note: `dam-fe` currently has uncommitted changes (`src/config.js`, auth pages, etc.). Commit or stash them before updating dependencies.


### 21. Button to recalculate scores and ranks of a contest — OPEN
Requested 2026-10-27. Today `contest:update-results` only runs from the command line (`--contest=ID`). After 10-27, contests 18, 24 and 26 had to be ranked by hand on the server before they could be sent to the international contest.
**Idea:** a Nova action **Recalculate results** on the contest row and detail page, like **Send winners to international** (`app/Nova/Actions/SendToInternationalContest.php`). It runs the same logic as `contest:update-results --contest=ID`, moved into a shared service the way `InternationalContestSender` was: sum the scores, rank each `(type, age_group)` group with ties sharing a rank (#20), and create the diplomas.

Show it only when results can be calculated:
- admin or superadmin
- judging has ended: `ceremony_date` is today or earlier (the scheduled command runs on `ceremony_date`; ranking during judging would give partial results)
- the contest has works with at least one score
- works for EN (international) contests too: they are ranked the same way

Things to decide or guard:
- **Diplomas make the contest count as ranked** for the international send (`InternationalContestSender::isRanked`), so recalculating during judging would let partial results be sent. That's another reason to wait for `ceremony_date`.
- **Winners already sent:** if the contest was sent to the international contest and recalculation changes who is rank 1, the old clones stay in the EN contest and the send button shows again for the new winners. Options: block recalculation once anything was sent, or warn and list which sent works are no longer rank 1 (e.g. with the **Sent from** filter).
- **Scores not finalized:** show how many scores are not finalized in the confirmation text, or require all to be finalized.
- **Unscored works** get a total of 3 (#13); settle that first, or the button will keep producing it.
- **Diplomas:** `updateOrCreate` uses `description` as part of its key, so changing the contest description and recalculating creates duplicate diplomas. Key on `(contest_id, work_id)` instead.
- Tests: hidden before `ceremony_date` / without scores / for non-admins; ranks and diplomas match the command; running it twice doesn't duplicate diplomas.


### 22. National admins can't see their own works in the EN contest — OPEN
Found 2026-10-27. National admins can't see their team's works once they've been sent to the international contest. The `ContestTeam` global scope on `Work` limits non-superadmins to works of their `current_team_id`, and the copies are in the EN team's contest. So a national admin who clicks **Send winners to international** lands on an empty Works list, and the **Sent from** column and filter (Done, 10-27) only help superadmins and EN-team admins.
**Goal:** a national admin sees the EN copies of **their own team's** works, read-only, and nothing else of the EN contest.

**Fix:**
- `app/Scopes/ContestTeam.php` (used by `Work`): also allow works whose source work is in the user's team:
  ```php
  $builder->where(function (Builder $query) use ($user) {
      $query->whereHas('contest', fn ($q) => $q->where('team_id', $user->current_team_id))
          ->orWhereHas('sourceWork.contest', fn ($q) => $q->withoutGlobalScope(CurrentTeam::class)->where('team_id', $user->current_team_id));
  });
  ```
  `ContestTeam` is also used by `Diploma`, so either add a separate `WorkTeamOrSource` scope for `Work`, or check that `$model` is a `Work` first. EN diplomas should stay hidden.
- `app/Nova/Work.php` `indexQuery` / `detailQuery`: the non-admin branch also filters by `contest.team_id`; apply the same OR there.
- `WorkDetails` (`WorkTeam` scope): allow the details of those copies too, so the Works list shows category and age group.
- **Read-only:** `app/Policies/WorkPolicy.php` doesn't check the team at all today (`update` allows any organizer). Once the copies are visible, `update` / `delete` / `forceDelete` must return false for works whose contest isn't in the user's team, or a national admin could edit or delete the EN entry.
- **Not visible:** EN judges' scores (`Score`, `WorkTeam` scope), EN diplomas, and other countries' EN works stay hidden. The EN contest itself (`CurrentTeam` scope) stays hidden too, apart from its name in the **Contest** column. Check that the BelongsTo link to it doesn't 404 or leak the contest's settings.
- **The redirect after sending** then works for national admins as-is (filter `Sent from` = their contest).
- **API:** `WorkApiController` uses the same scope. Check that dam-fe lists (gallery, the participant's "my works") don't start showing the EN copies twice next to the originals.

**Tests:**
- A national admin sees their team's EN copies in the Works index and with the **Sent from** filter.
- They don't see other countries' EN works, EN scores or EN diplomas.
- They can't update or delete the copies.
- An EN-team admin and a superadmin see everything, as now.

### 23. Missing country email templates — OPEN
Found 2026-11-06. `UserConfirmationMail` and `WorkConfirmationMail` pick a Blade view by team `link`, and some of the newer countries have no template of their own, so they get the default:

| Team `link` | Account confirmation (`user_confirmation_*`) | Artwork confirmation (`work_confirmation_*`) |
|---|---|---|
| `de` | missing → default `user_confirmation` | has its own |
| `md` | missing → default `user_confirmation` | missing → default `work_confirmation_en` |

**Fix:** add the missing views and add `de` / `md` to the `match` in both mail classes. A team can also override both emails today on the Nova **Emails** settings page, so check whether those teams have already done that.
Also check: `work_confirmation_bs` is still mapped, while the landing page uses `bih` for the same country, so `bs` looks unused.

### 24. Same year shown twice on the galleries / videos page — OPEN (dam-fe + API)
Reported 2026-11-07. On the results page (`dam-fe/src/pages/results.vue`), a year heading can appear twice, and works flagged "view on front" can show up twice too.
**Cause:** the page builds its sections from two sources that overlap:
- `GET /api/gallery` (`GalleryApiController::index`) already merges `Gallery` rows **and** works with `view_on_front = 1`, grouped by the contest's `start_date` year.
- The page also calls `GET /api/works-front` and adds those works as one extra section with the year **hard-coded as `2024`** (`orderedSections` in `results.vue`). That section is the only one that renders videos (`item.video_url`).

So any year that comes from `/gallery` and from the `2024` front-works section gets two headings. Front works from 2025/2026 are also labelled 2024.
**Fix:** use one source per year. Either drop the works merge from `GalleryApiController` and group `/works-front` by its contest year in dam-fe, or have `/gallery` return the video fields (`video_url`, type) and remove the separate `works-front` section. Either way, take the year from the contest, never a hard-coded value.

### 25. Bulk ZIP download of artworks with images — OPEN (feature)
Requested 2026-11-07. Admins need to download a contest's artworks in one go: the image files plus their data. Today Nova only has **Export to CSV** (data only) and **Generate diploma PDF**.
**Idea:** a Nova action **Download as ZIP** on Works (selected rows, or all for the current filter / contest). It should:
- add each work's file from the `public` disk (`works/{contest}/...`), named readably, e.g. `{category}/{age_group}/{work_id}_{name}.jpg`
- include a `works.csv` with the same columns as Export to CSV (title, participant, category, age group, score, rank)
- list video works as links in the CSV, since they have no image file
- build the ZIP in a queued job for large contests (hundreds of images), store it on a temp disk, and return a download link; delete old ZIPs on a schedule
- respect team scopes, so national admins only get their own team's works (see #22)

---

## Tests

### 26. Missing backend tests — OPEN
Checked 2026-11-10. `tests/Feature` covers only the results command, the international send, team settings, diploma download/sponsors and `PUT /api/works/{id}`. Everything below has no tests. When fixing an open issue, add its test with the fix.

**Scoring — `ScoreApiController` (no tests at all, and most open bugs are here):**
- Judging window: judges can score from `jury_date` (start of day) to `ceremony_date` (end of day), and get 403 before and after (#1, #2). Works list and scores use the same window.
- Roles: judge / admin can score, participant can't; superadmin / organizer per the decision in #3.
- `show()` returns an empty list, not 403, for a work the judge hasn't scored yet (#4).
- First click only saves the criterion that was clicked (#5).
- `finalize` refuses a work with no score or an incomplete score (#6); a finalized score can't be updated.
- Two quick `store` calls don't create two rows for the same judge and work (#7).
- `total_score` is the sum of the three criteria (`saving` hook); values outside 0–10 are rejected.
- A judge can't score works from another team's contest, or a contest they aren't assigned to (`contest_user`).

**Works — `WorkApiController` (only `update` is tested):**
- `index` per role: admin (contest filter, #9), judge (picks the latest contest in the window, #10), participant (own works only).
- `store`: file goes to the `public` disk under `works/{contest}`, rejected after `end_date`, sends `WorkConfirmationMail`.
- `show` / `destroy`: participants can only see/delete their own works; other teams' works are 404.
- `getUserArtworks`, `getFrontWorks` (only `view_on_front` works, no works of other teams).

**Contests, diplomas, users:**
- `ContestApiController`: `index`, `show`, `getContest` after submissions close (#11).
- `DiplomaApiController::index`: only the user's own diplomas, only the current team's.
- `UserApiController`: login (bad password, unverified email), register (sends `UserConfirmationMail`, joins the right team), `verify-email`, forgot / reset password, `PUT` / `DELETE /api/user`, logout revokes the token.

**Public endpoints:** `/gallery` (one entry per year, no duplicate works, #24), `/blogs`, `/blogs/{id}`, `/content/{link}/{page}`, `/teams/{link}` (unknown link → 404), `/sponsors`, `/testimonials`, `/contact` (sends `ContactMail`, validation, rate limit if any).

**Team isolation and permissions:**
- Global scopes `CurrentTeam`, `ContestTeam`, `WorkTeam`: a user of team A never sees team B's contests, works, scores, work details or diplomas, through the API or Nova; superadmin sees all.
- Policies (`WorkPolicy`, `ScorePolicy`, `ContestPolicy`, `DiplomaPolicy`, `UserPolicy`, `TeamPolicy`, `BlogPolicy`, `SponsorPolicy`): one test per ability and role. `WorkPolicy` has no team check today (#22).
- `viewNova` gate: organizer and above get in, judge and participant don't.

**Commands, mail, Nova actions:**
- `app:notify-contest-end`, `app:notify-new-contest`: who gets the email, sent once, right team (and `--team` once #14 is done).
- `AddWorkToParentContest` command.
- `UserConfirmationMail` / `WorkConfirmationMail` pick the right template for every team `link`, and fall back to the default for unknown ones (#23).
- `UpdateContestResults`: unscored works total (#13); re-running doesn't duplicate diplomas, even after the contest description changes (#21).
- Nova actions `ExportToCsv` (columns, team scope) and `GenerateDiplomaPDF`.
- Tests already listed in #21 and #22.

**Clean-up:** replace the placeholder `tests/Feature/ExampleTest.php` and `tests/Unit/ExampleTest.php`. Run `php artisan test` (and `./vendor/bin/pint --test`) in CI on every push, and before and after the dependency updates in #19.

### 27. Front-end tests (dam-fe) — OPEN
Checked 2026-11-10. dam-fe has no tests and no test runner (`package.json` only has `serve`, `build`, `lint`).

**Setup:**
- Unit/component tests: Vitest + `@vue/test-utils` + jsdom, with axios mocked. Vitest runs from its own config, so it doesn't have to wait for the Vue CLI → Vite move (#19). Add `npm run test`.
- End-to-end: Playwright against a local backend seeded with `php artisan migrate:fresh --seed` and fixed dates (a contest in its submission window, one in its judging window, one finished).
- Run `lint`, `test` and `build` in CI.

**Component / unit tests:**
- `pages/rate.vue`: clicking a score calls the right endpoint; the API's error message is shown on 403 (#8); unscored criteria show empty, not 1 (#5); a finalized score is read-only; finalize is disabled until all three criteria are scored (#6).
- `pages/results.vue`: one heading per year, years come from the contest and are never hard-coded `2024`, no duplicate works, videos render (#24).
- `pages/send-art.vue`: required fields and file type/size validation, API errors shown, closed contest message when `get-contest` returns 404 (#11).
- Auth pages (login, register, verify-email, forgot / reset password): validation, API errors shown, token saved on login and cleared on logout.
- Artwork page (`artwork/:id`): shows `title_en` / `description_en` when present.
- User diplomas page: lists diplomas and downloads the PDF.
- Router (`src/router/index.js`): `/:link` team routes load the right team; pages that need login (rate, send-art, user pages) redirect to login; unknown paths hit the catch-all.
- Vuex store (`src/store/index.js`): login / logout / team state.
- Locales: every `src/locales/*.json` has the same keys as `en.json` (`add-missing-keys.js` already does this by hand).

**End-to-end flows:**
- Participant: register → verify email → log in → submit an artwork → sees it under their works → after results, downloads the diploma.
- Judge: log in → sees only their contest's works → scores all three criteria → finalizes → can't edit afterwards; outside the judging window sees a clear message, not silent failures (#1, #8).
- Visitor: home, results/gallery, blog, sponsors and contact pages load for each team `link` without console errors.
- Run these as the smoke test after `npm audit fix` and the Vite move in #19.

---

## 2027 suggestions from the organizers (checked 2026-12-02)

### Already addressed

| Suggestion | Status |
|---|---|
| "Saved successfully!" after saving scores | DONE: the rate page shows "Score changed" after each score, "Saved!" after finalizing, and the API's message in red when a save fails (#8, dam-fe `dab6448`, `f3805e1`) |
| Some judges couldn't change their scores after submitting | DONE as far as known causes go: saves between `end_date` and `jury_date` returned 403 (#1), a work not yet scored returned 403 (#4), the first click filled the other criteria with 1 (#5), and errors weren't shown (#8). Finalizing now asks for confirmation and says the scores can't be changed afterwards. Admins can untick **Finalized** on a score in Nova. If it still happens in 2027, get the judge, the work and the time |
| Last year's artworks show up in the current contest | DONE: #12 (contests can't be moved to another year once they have works; **Duplicate for new year**), #10 (judges get one contest), #18 (Contest / Contest Year filters). Still to do: the production check of contest 27 (see #12) |
| Same-day results on the ceremony date | PARTLY: **Recalculate results** (#21) can be run in Nova from the morning of the ceremony date. Exact times on the dates are in #50 |
| Duplicate uploads | PARTLY: the Send Art button is disabled while uploading (dam-fe `97aafb0`), and a mail error no longer makes a saved work look failed (`b4c8cdc`). The rest is in #48 |
| Thumbnail in the detail view, email next to the work details | PARTLY: the Nova Work detail page shows the image; the Work Details list has a User Email column (list only). The rest is in #42 |

### 42. Works and Work Details are two separate places — DONE 12-02 (kept separate, details shown inline)
Staff switch between Works (title, image, score, rank), Work Details (author, school, mentor, category) and Users (email).
**To do:** one Works view with the details fields, the submitter's email and the thumbnail on the list and the detail page, so Work Details and Users are no longer needed for daily work. The User Email column is currently `onlyOnIndex` on Work Details; Work has no email and no details columns; Work Details shows no image.

### 43. The export can't be used as it is — DONE 12-02
Export to CSV (`Nova/Work.php` `exportRow()`) is CSV only; teacher, email, phone and school are all in one cell (`work_details_contact`) separated by blank lines. It also leaves out award rank, the scores, school address, school director and the English title.
**To do:** one .xlsx with one field per column, including email, category, age group, every judge's three scores, total, rank and award rank, sorted by category → age group → rank, with a header row and column widths. It should be usable before judging and after the results. Use the same rows for `works.csv` in the ZIP download (#25).

### 44. Search and filters "not reliable" — DONE 12-02 (the obvious ones; still ask for failing cases)
The feedback gives no cases. One known gap is that the Works search only covers the work's own columns (title, description, URL), so author name, school, city and email can't be searched there. Work Details search doesn't cover email.
**To do:** ask the organizers for the searches and filters that failed; add details and email to the Works search with #42.

### 45. Overview of the top three in each category — DONE 12-02
There is nothing like it in Nova (no lenses; the dashboards only count contests, users and works).
**To do:** a lens or page per contest that groups by category + age group and shows award rank 1–3 (tied ranks included) with title, author, school, total and thumbnail.

### 46. Video length limit (1 minute) — LEFT FOR NOW (decided 12-02)
Videos are links (YouTube, Vimeo, Dropbox, Google Drive: `WorkApiController` `video_url` regex), not uploads, so the server can't read their length. Only YouTube and Vimeo can report a length, through their APIs (YouTube needs an API key).
**Decide:** (a) allow YouTube / Vimeo links only and check the length through their APIs; (b) add a required "duration" field that the participant fills in, with the limit checked against it; or (c) take video uploads and read the length (storage and upload size limits).

### 47. Participant names: required, at most three — LEFT FOR NOW (decided 12-02)
There is a single `full_name` field (required, up to 255 characters, free text), so it can hold any number of names.
**To do:** three name fields (first required, two optional) in dam-fe `shop-checkout.vue`, the API and Work Details. Decide how existing `full_name` values are kept (e.g. kept as name 1).

### 48. Duplicate submissions — DONE 12-02
The button fix stops double clicks, but a slow upload can still be sent again after a reload, and nothing on the server catches it.
**To do:** on `POST /api/works`, treat the same user + contest + title within a few minutes as a repeat (answer with the existing work, as `/api/contact` does). In Nova, a **Possible duplicates** filter (same user + contest + title). Deleting a Work already deletes its Work Details (`Work::deleting`), so after #42 staff only need to delete from Works.

### 49. Rate page goes back to page 1 after viewing an artwork — DONE 12-02 (dam-fe)
`rate.vue` keeps the page in `currentPage` only. The artwork page links back to `{ name: 'rate' }` without it, and its previous / next buttons only know page 1 (`artwork.vue` loads `page: 1, per_page: 120`).
**To do:** keep the page in the URL (`?page=`), link back to it, and let previous / next cross page boundaries.

### 50. Times on the contest dates — DONE 12-02
`start_date`, `end_date`, `jury_date` and `ceremony_date` are `date` columns with Nova `Date` fields. Judging stays open until the end of the ceremony date, but the scheduled ranking runs at 05:00 *on* the ceremony date (`routes/console.php`, `whereDate('ceremony_date', today)`). So scores saved later that day aren't counted unless **Recalculate results** is run again.
**To do:** `datetime` columns with DateTime fields, with the existing values moved to start of day / end of day so nothing changes for current contests. Update the windows (`isJudgingOpen`, `isSubmissionOpen`) and schedule `contest:update-results` hourly, or run it when the ceremony time has passed. Until then, use **Recalculate results** (#21).

### 51. Slow pages; very long loading for some judges — DONE 12-02 (measure on production)
The rate page loads 120 works per page (`perPage: 120`) and shows each one at full size (`/storage/{file_path}`). There are no thumbnails anywhere: phone photos and PDFs of several MB each, all loaded at once.
**To do:** make thumbnails when a work is uploaded (and a one-off command for existing works), use them on the rate page and in Nova, add `loading="lazy"`, and drop to around 30 per page. Then measure the works and scores API calls on production.

### 52. Nova tables only scroll sideways at the very bottom — DONE 12-02
Wide lists (Work Details has 15 columns) overflow, and the horizontal scrollbar is at the bottom of the table.
**To do:** fewer list columns (move the rest to the detail page, with #42), and/or a CSS fix in Nova's theme that keeps the scrollbar on screen (a sticky scrollbar or a table with a set height).

### What was done for #42–#52 (12-02)
- **#42** Works list: Participant, Email (mailto), Category, Age Group next to the thumbnail; English title, video URL and User moved to the detail page; "Sent from" only on EN / superadmin lists. Work detail page: participant, email, school, mentor, phone, city, country, plus the Work Details record inline (edit from there). Work Details: thumbnail and email on list and detail; County, Phone, School Address / Director moved to the detail page.
- **#43** **Export to Excel** (replaces Export to CSV on Works; organizers and up): one .xlsx, bold header, sized columns, one field per column (incl. email, phone, school, mentor, award rank, scores given, all finalized), then 4 columns per judge (creativity, link, aesthetic, total), sorted contest → category → age group → rank. The ZIP download now has the same sheet as `works.xlsx` (+ "ZIP file" column) instead of `works.csv`. Fixed on the way: the old export's `user_name` was always empty (users have no `name` column). `app/Services/WorksSpreadsheet.php`, tests in `tests/Feature/WorksSpreadsheetTest.php`.
- **#44** Works search also covers participant name, school, mentor, city, county, country, phone, the account's email and name. Work Details search: work title, account email, school address / director. New filters — Works: Country, Award, Scoring, Possible duplicates; Work Details: Category, Age Group, Country; Scores: Judge, Finalized (search also by judge email); Users: Role, Verified; Contests: Year, Phase. The old Contests "type" filter was broken (filtered `type` = online/offline, which no contest has) and is removed. Tests in `tests/Feature/NovaWorksListTest.php`.
- **#45** Lens **Top 3 per category** on Works: ranks 1–3 (ties included) of ranked contests, by contest → category → age group → rank, with image, participant, school, email; Contest Year / Contest filters.
- **#48** `POST /api/works`: the same participant + contest + title (case and spaces ignored) + author name within 24 h is answered as saved (200, `repeat: true`) without a second work or email. Nova filter **Possible duplicates** (same participant + contest + title, or any title). Tests in `tests/Feature/SubmissionRepeatTest.php`.
- **#49** dam-fe: the rate page keeps its page in the URL (`?page=`); artwork links and the artwork page's "Artworks" link carry it; previous / next on the artwork page follow the rate page's order across all pages (`rateOrder()` in `src/scoring.js`). The works API now has a fixed order (`id`) so pages don't repeat or skip works, and caps `per_page` at 1000.
- **#50** Contest dates are datetime columns with Nova DateTime fields (migration `2026_12_02_120000`: existing end and ceremony dates moved to 23:59:59). A time of exactly 00:00 on End / Ceremony Date still means the whole day. `contest:update-results` now runs every 15 minutes and ranks contests whose judging has closed and that weren't ranked since (`contests.results_calculated_at`, set by the calculator; looks back 2 days; skips contests already sent to international). This also fixes the bug that ranking ran at 05:00 *on* the ceremony date while judging was still open. **Deploy:** run the migration; the cron for `schedule:run` must exist (#29).
- **#51** Thumbnails (600 px JPEG, EXIF-rotated, `works/{contest}/thumbs/`) made on upload and on every image change (`Work::saving`), stored in `works.thumbnail_path`; PDFs have none. The rate page and Nova lists use them; the rate page shows 60 works per page (was 120). **Deploy:** run `php artisan works:thumbnails` once for existing works. Tests in `tests/Feature/WorkThumbnailsTest.php`, dam-fe `tests/unit/rate-paging.spec.js`.
- **Visual check 12-02** (seeded admin, dam_e2e with 75 works and two judges): every item above checked in Nova and dam-fe. Fixed on the way: the Works detail page repeated the participant fields that the Work Details panel shows; Excel and the Top 3 view sorted "12-18" before "6-11" (now youngest first, as on the rate page); the table height left the scrollbar 9 px below the window; "Contest Filter" label → "Contest". **Note #50:** Nova enters contest times in the server's time zone (UTC, shown next to the field), not the admin's: 18:00 typed is 20:00 in Romania (21:00 in summer). The help text says so.
- **#52** `resources/css/nova-tables.css` (loaded with `Nova::style`): Nova lists scroll inside the screen, so the horizontal scrollbar is always visible, and the header row stays on top. Checked in a browser: the table ends inside an 800 px window.

### Deploying #42–#52 (pushed 12-02: dam `985d962`, dam-fe `3d75f07`)

1. **dam:**
   ```bash
   git pull
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force        # contest dates get a time (end/ceremony → 23:59:59), works.thumbnail_path, contests.results_calculated_at
   php artisan works:thumbnails       # thumbnails for works uploaded before
   php artisan optimize:clear
   ```
2. **Cron for the scheduler** (#29), needed for the ranking every 15 minutes: `* * * * * cd /path/to/dam && php artisan schedule:run >> /dev/null 2>&1`. Check with `php artisan schedule:list` (should show `contest:update-results` `*/15 * * * *`).
3. **dam-fe:** `git pull`, `npm ci`, `npm run build`, publish `dist/`.
4. **Check in production:** a contest in Nova shows dates with a time and "UTC"; Works shows participant, email, thumbnails; "Top 3 per category" and "Export to Excel" work; as a judge, rate page → page 2 → an artwork → back stays on page 2.
5. **Tell the organizers:** contest times are UTC, not local (Romania: 18:00 typed = 20:00 local, 21:00 in summer); 00:00 or 23:59 keeps the whole day. Repeated uploads are now caught; older ones can be found with the **Possible duplicates** filter on Works. Ask for concrete examples if a search or filter still fails (#44).
6. **CI:** the GitHub "Tests" workflow fails at `composer install` (Nova download 403) until the repository secrets `NOVA_USERNAME` and `NOVA_LICENSE_KEY` are added.

**Production log:**
- 12-02 `php8.4 artisan works:thumbnails` on app.danubeartmaster.eu: **1517 thumbnails made, 30 skipped** (PDFs, or files missing / unreadable). The `libpng warning: iCCP: known incorrect sRGB profile` lines are harmless (some PNGs carry a broken colour profile; the thumbnail is made anyway). Skipped works show the original file on the rate page and "—" in Nova lists. To see which: `SELECT id, contest_id, file_path FROM works WHERE file_path IS NOT NULL AND thumbnail_path IS NULL AND deleted_at IS NULL;` (PDFs are expected; any image listed there has a missing or broken file).
- Still to confirm: migration run, cron present, dam-fe built, the checks in step 4.

---

## Done

| Date | Issue | Fix | Commit |
|---|---|---|---|
| 10-09 | Front-end images not showing: new `works/{contest}` folders created as 700 (private `local` disk) | Upload to the `public` disk; existing folders chmod'ed 755/644 on the server | `258c691` |
| 10-09 | `Allowed memory size … exhausted` when editing a work detail in Nova (whole images base64-embedded for every work in the dropdown) | `Nova/Work.php` uses `/storage/...` URLs; `Nova/WorkDetails.php` Work field is searchable instead of a full dropdown | `258c691` |
| 10-13 | `PUT /api/works/{id}` ignored `description_en` and `title_en` | Saved when sent; tests in `tests/Feature/WorkUpdateTest.php` | `5eed059` |
| 10-13 | Description not shown in dam-fe (artwork page, rate page tooltip) | Added in dam-fe `artwork.vue` and `rate.vue` | dam-fe repo |
| 10-13 | `contest:update-results` couldn't be limited to one country/contest | Added `--team=` and `--contest=`; tests in `tests/Feature/UpdateContestResultsCommandTest.php` | `5eed059` |
| 10-14 | No category / age-group filters on works in Nova | `app/Nova/Filters/WorkDetailsFilter.php`, registered twice in `Nova/Work.php` | `5eed059` |
| 10-20 | 2025 and 2026 works mixed in SL contest 13 | SQL split into contest 13 (2025) and 27 (2026); see #12 | production DB |
| 10-27 | `app:send-to-international-contest` crashed: filtered on `work_details.rank`, which doesn't exist (`rank` is on `works`) | Filters `works.rank = 1` | uncommitted |
| 10-27 | International send kept only one rank 1 work per category | Sends every rank 1 work, so tied winners all go (ties need #20) | uncommitted |
| 10-27 | International send duplicated works when run twice | New `works.source_work_id` (migration `2026_10_27_120000`); skips works already cloned, including clones deleted from the EN contest. Clone is in a transaction. Tests in `tests/Feature/SendWinnersToInternationalContestTest.php` | uncommitted |
| 10-27 | International send cloned all 110 works of unranked contests 18, 24, 26 (every work defaults to `rank` 1) | Skips contests with no diplomas, with a warning to run `contest:update-results --contest=ID` first. Clones in contest 28 to be force-deleted on production | uncommitted |
| 10-27 | International send could only run for every country at once (#14, partly) | `app:send-to-international-contest --contest=18 --contest=24` sends only those contests; warns about IDs that can't be sent. Logic moved to `app/Services/InternationalContestSender.php` | uncommitted |
| 10-27 | No way to send one contest from Nova | Nova action **Send winners to international** on each contest row and detail page (`app/Nova/Actions/SendToInternationalContest.php`). Shown to admins only, and only when the contest is a non-EN contest of this year, its ceremony has passed, it is ranked, it has winners not sent yet, and an EN contest is open | uncommitted |
| 10-27 | Nova button only reported a count of what it sent | After sending, it opens Works filtered to the sent works. Works get a **Sent from** column (source contest + work #) and a **Sent from** filter (`app/Nova/Filters/SentFromContestFilter.php`). Tests in `SendWinnersToInternationalContestTest` | uncommitted |
| 11-10 | Judges saw works from `end_date` but couldn't score until `jury_date`; ceremony day blocked when stored as midnight (#1, #2) | `Contest::isJudgingOpen()` / `judgingOpen()` scope: `jury_date` start of day → `ceremony_date` end of day, used by the judge works list and all score endpoints. Tests in `tests/Feature/JudgingWindowTest.php` | `69cdfc4` |
| 11-10 | Admins could score, superadmins got 403, admins saw all team works on the rate page (#3) | Only judges score (`User::canScore()`); admins and superadmins get the judge's works and scores lists read-only (`User::seesJudgeView()`). Tests in `tests/Feature/ScoringRolesTest.php`. dam-fe: Rate link for admins; rate and artwork pages read-only for non-judges | `6c62be5`, dam-fe `67e7c57`, `5218ab5` |
| 11-10 | `GET /api/scores/{work}` returned 403 for a work the caller hadn't scored yet (#4) | Returns the caller's own scores, or an empty list. Tests in `tests/Feature/ScoreShowTest.php` | `9ad3627` |
| 11-10 | A judge's first click saved the other two criteria as 1 (#5) | New score rows start at 0 (not scored). Tests in `tests/Feature/ScoreStoreTest.php` | `538b516` |
| 11-10 | Finalizing an unscored work created a locked 0/0/0 score (#6) | `finalize` returns 422 unless all three criteria are scored. Tests in `tests/Feature/ScoreFinalizeTest.php`. Production cleanup of existing rows still to do | `11d2daf` |
| 11-10 | Two quick clicks could create two scores for one judge and work (#7) | Unique index on `scores (work_id, user_id)` (migration `2026_11_10_120000`); `store()` retries a losing insert and revives a soft-deleted score as a fresh one; `scores:dedupe` (dry run, `--force`) to clean up before migrating. Tests in `tests/Feature/ScoreUniquenessTest.php` | `675c3e4` |
| 11-10 | Failed score saves only logged to the console (#8) | Rate and artwork pages show the API's message in a red box | dam-fe `dab6448` |
