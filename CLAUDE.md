# Atelier

L'art du contenu: a content block builder for Filament v5. Blocks are PHP classes with a Filament schema and a Blade view, edited in a slide-over modal and stored against any model that uses `HasAtelierBlocks`.

- Packagist: `blackpig-creatif/atelier`
- Namespace: `BlackpigCreatif\Atelier\`
- Repo: `github.com/Blackpig/atelier` (PRs required, Stuart merges)

## Start here

The v3 work (Truchement translations, JSON storage, audit fixes) is on branch `v3`. Its planning document (locked decisions D1 to D5, step order, things still to prove) is kept in the private maison repo as `planning/atelier-v3.md`. Read it in full before doing anything, and keep it there: this repo is public.

Truchement (`../truchement`, README and `resources/boost/guidelines/core.blade.php`) owns translation. Do not rebuild locale handling here: use `Locales`, `Localised` and `AsLocalised::structure()`. If Atelier needs a Truchement API, add it to Truchement first.

## Rules specific to this repo

- **Atelier 2 lives on the `2.x` branch.** `main` becomes v3. Atelier 2.1.x only receives the CN constraint fix.
- **Never verify in a client project directly.** Use a git worktree with a copy of the database.
- **Destructive operations need explicit confirmation before running anywhere:** `atelier:migrate-to-json --execute` (removes nothing, but after cutover edits go only to JSON, so rolling back loses them), dropping the EAV tables, `migrate:fresh`, anything that rewrites block data. Dry run first, back up first.
- **Block data comes from the browser.** The modal's `open()` arguments, the BlockManager state and `fieldConfigurations` are client-controlled. Validate `blockType` against the registry and field config methods against the allowlist. Never instantiate or call static methods on a class name from client input without that check.
- **No block content in logs.** No `Log::info` or `Log::debug` with block data. `Log::error` carries block id, class and message only. An arch test enforces it.
- **Files are deleted after commit.** Anything that removes uploaded files goes through `Support/BlockFileCleaner` inside `DB::afterCommit`, so a rolled-back save never loses files.
- **`translatable()` is a deprecated alias for `localised()`.** Use `->localised()` in new code. Do not remove the alias before Atelier 4: ChambreNoir's `GalleriesBlock` and client blocks depend on it.
- **EAV is legacy.** `AtelierBlockAttribute`, the `attributes()` relation and `Legacy/EavHydrator` exist only for the migration command. Do not write to them.
- Package artisan commands are `atelier:make-block` style, not `make:filament-thing`.

## Stack

PHP ^8.4, Laravel 12 or 13, Filament ^5, Livewire ^4, Pest ^4, Tailwind v4. Versions live in the BPC core rules. BPC rules win over Boost's generated guidelines (notably: avoid docblocks, comment only the why).

## Tests

- Pest on SQLite in memory (`phpunit.xml`). Truchement's casts and forms work on SQLite, so Atelier does not need MySQL.
- `tests/TestCase.php` registers the Filament providers, Grimoire and Atelier. Add `TruchementServiceProvider` there for v3.
- Modal tests follow Truchement's `tests/Feature/Filament/BlockModalTest.php`: a Livewire test with no record, data in the marked shape (`{"_t": {...}}`).
- Run `vendor/bin/pest` and `vendor/bin/pint --dirty` before every commit.

## Documentation

No em dashes or en dashes in docs or README. Rephrase with periods, commas or parentheses.
