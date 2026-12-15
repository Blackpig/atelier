# Atelier v3 planning

Block translations move onto Truchement, and block storage moves from EAV rows to one JSON column.

The approved plan is at `~/.claude/plans/curious-scribbling-boot.md`. This file is the in-repo record. If the two disagree, fix both.

## Why

Paula Koning (en/fr/nl) needs Truchement, ChambreNoir 3.0 and Atelier v3 in production before the client starts populating the site on 2026-12-28. Go/no-go is 2026-12-23. Atelier v3 work is scheduled Sat 2026-12-19 to Tue 2026-12-22. Truchement v1.0.0 is tagged 2026-12-22, so any API Atelier needs from it must land before then.

Atelier 2 has EAV storage (one row per field per locale), its own `translatable` macro, `app.locales` and a session locale, and almost no tests. The audit (`~/Clients/Sites/filament-packages/AUDIT-2026-12-05.md`, sections 3 and 6) found data loss, a file leak and two security holes in it.

## Decisions

- **D1. ChambreNoir does not wait for Atelier 3 and there is no CN 4.0 for the switch.** Atelier 3 ships a deprecated `Field::macro('translatable')` that calls `->localised()`, and keeps `BaseBlock::getTranslatableFields()` as a deprecated, ignored method. CN's `GalleriesBlock` then runs unchanged on Atelier 2 and 3. CN 3.0 (already merged to CN main as PR #12, untagged) tags with no `conflict` on Atelier. The later switch of `GalleriesBlock` to `->localised()` requires `atelier: ^3.0` and is a CN major (4.0). Backlog item.
- **D2. CN's raw SQL on EAV tables is descoped for go-live.** `BlockImageDiscoverer` and `ImageRegenerationService` read and write `atelier_block_attributes`. CN 3.0 gets a guard in the regenerate command: if `atelier_blocks.data` exists, stop with a clear message. Proper fix is an `ImageSourceDiscoverer` contract, later.
- **D3. Storage is Truchement's marker shape in `atelier_blocks.data`.** JSON, nullable, cast with `AsLocalised::structure()`. Translated leaves are `{"_t": {"en": "..."}}`. The data describes itself, which removes the `getTranslatableFields()` drift, both schema scanners and the repeater heuristic.
- **D4. The migration reads the EAV `translatable` and `locale` columns, not the block schema.** Schema scanning would reproduce the drift bug. Legacy plain values in fields that are now localised are tolerated by Truchement (a plain value belongs to the default locale).
- **D5. Atelier 3.0.0 requires** PHP ^8.4, `blackpig-creatif/truchement: ^1.0` (path repo `../truchement` with a `versions` pin during development, as CN does) and `blackpig-creatif/chambre-noir: ^3.0`. EAV tables and `AtelierBlockAttribute` stay, deprecated, until 3.1 or later.

## Findings that shaped the plan

1. CN PR #12 is merged to CN main. CN main is effectively 3.0: PHP ^8.4, Truchement `^1.0` via path repo. `GalleriesBlock` still uses `->translatable()`.
   **Update (CN PR #13, merged 2026-12-15):** galleries are now opt-in. `ChambreNoirPlugin::make()->withGalleries()` registers `GalleryResource` and appends `GalleriesBlock` to `atelier.blocks` (still a config mutation, now at plugin `register()` time). The gallery migrations are publish-only (`chambre-noir:install-galleries`). Truchement moved from `require` to `suggest` (dev dependency in CN). Consequences for Atelier: (a) Atelier 3 requires Truchement itself, so it is always present; (b) PK must add `->withGalleries()` to its panel or the `GalleriesBlock` and Gallery resource disappear, so add it to the PK conversion checklist and the Atelier 2.1.2 fallback check; (c) CN's own `atelier.blocks` mutation remains one of the copy-pasted config mutations the later registry work replaces.
2. Atelier 2 requires `chambre-noir: ^2.0`, so PK cannot run Atelier 2 with CN 3.0. The go/no-go fallback needs an Atelier 2.1.2 allowing `^2.0|^3.0`, cut from a `2.x` branch.
3. PK app code uses the macro (`PracticesBlock`, `QuoteBlock`, `AtelierServiceProvider` via `BlockConfigurator`). Other client sites will too.
4. The modal's locale switcher is Atelier's `LocaleSelector` (session key `atelier.current_locale`). Truchement's `PageLocaleSwitcher` is a header `ActionGroup`. Whether it works inside a modal is unproven.
5. `BlockFormModal::open()` takes five client-controlled arguments, including `blockType` and `fieldConfigurations`. Closures in `fieldConfigurations` never survived JSON, so per-resource `configureBlock(..., fn)` is silently ignored.
6. `LocalisedSwitcher::getName()` exists, so name-based `BlockConfigurator` operations should still work. Test it.

## Steps

### 0. Scaffolding (Sat 19, morning)
- `2.x` branch from main at v2.1.1. Release 2.1.2: allow `chambre-noir: ^2.0|^3.0`, nothing else. Prove Atelier 2 + CN 3.0 + Truchement installs and edits in the PK worktree.
- `v3` branch for all v3 work, PR into `main`.
- Truchement spike (1.5h timebox, throwaway test):
  1. Can a locale switcher sit in the modal? If not, request a small public API in Truchement.
  2. Does `->localised()` work in container mode on a Repeater inside the real modal, with RetouchMediaUpload siblings skipped?
  3. Do `BlockConfigurator` insert, remove and configure find and apply to `LocalisedSwitcher` by name?
  4. Does the `RichEditor` reflection walk for InternalLinkPlugin reach the per-locale clones?
  5. Is a "flatten structure to one locale" helper needed? Add to Truchement only for three or more Atelier call sites.

#### Step 0 progress (2026-12-15)
- Done: `2.x` branch cut; Atelier PR #18 (CN `^2.0 || ^3.0`) and Sceau PR #13 (same, Sceau 2.0.3) merged. Tags v2.1.2 and v2.0.3 wait for CN 3.0 and Truchement 1.0.0 being published, then `/bpc-package-release` (Stuart).
- Correction found: Sceau 2.0.2 also pinned `chambre-noir ^2.0`, so the fallback needed Sceau 2.0.3 as well. Confessionnal has the same pin; PK does not use it.
- PK worktree: `~/Clients/Sites/paulakoning-atelier-v3` (branch `atelier-v3`, https://paulakoning-atelier-v3.test), DB copy `__paula_koning_atelier_v3__` from `__paula_koning_dev__`, Claude admin user in the copy only. Fallback proven there: Atelier 2.1.2 + CN 3.0.0 + Truchement 1.0.0 + Sceau 2.0.3 install, the homepage lists all 7 blocks and the Hero block opens in the modal. Its `composer.json` uses temporary path repos (`/tmp/cn-main`, `/tmp/sceau-cn3`) until the tags exist.
- PK does not register `ChambreNoirPlugin` and its dev DB has 0 galleries. Check the production dump before treating the CN gallery `nl` wipe as a PK problem.
- The dev DB may not mirror production. The `migrate-to-json` rehearsal needs a production dump, restored into a separate database. Stuart is arranging it.
- Truchement spike done 2026-12-15 (below).

#### Truchement spike results (2026-12-15)
Throwaway branch `spike/truchement` (local only: `tests/Spike`, alias macro, Truchement wired into `tests/TestCase.php`), plus a browser check in the PK worktree.

1. **Locale switcher in the modal: works, one API decision needed.** Plain Blade buttons using `Alpine::setPageLocale($code)` flipped every localised field in the real slide-over (affix and menu labels included). `Alpine` is an internal-looking `final` class. Recommendation: Truchement adds a supported `<x-truchement::locale-switcher />` Blade component (buttons, no props), documented as the way to put a switcher outside a page header. Atelier then deletes `LocaleSelector` and its session key. **Decided: yes. Truchement PR #6 adds `<x-truchement::locale-switcher />`** (tabs, active locale shown, in step with the page switcher). Step 4 uses it in the modal and deletes `LocaleSelector`, its view and the session key. Confirmed in a browser inside the slide-over.
2. **Container mode in the modal: works.** A Repeater with `->localised(except: ['url'])` beside a multiple `RetouchMediaUpload` opens, fills marked data and saves. Bare locale maps (what v2 hydration produces) are accepted. The modal emits `"nl": null` and `"<p></p>"` for untouched locales, so the cast must strip blanks on write: test it in step 1.
3. **`BlockFieldConfig` insert and remove find a `LocalisedSwitcher` by `getName()`: works.** The recursion deliberately skips Groups, and the switcher is a Group, so nothing is matched inside it.
4. **InternalLinkPlugin walk reaches all three RichEditor clones: works**, no change needed.
5. **No flatten helper needed in Truchement.** About five call sites (FAQ view and block, CTA label twice, `itemLabel`), each a one-liner with `Localised::make($v)->in()`, which also accepts plain, marked and bare-map values.

Found on the way (all Atelier-side, step 1 to 4):
- `method_exists($component, $method)` is false for methods the switcher forwards through `__call`, so `BlockFieldConfig` and the modal's `applyConfigurationsToComponents` silently skip config on localised fields (`placeholder`, `helperText`, `maxLength`). Use `is_callable`, and rely on the allowlist for safety because every name is callable on a `__call` object.
- `itemLabel` closures now receive marked state. `HasCallToActions::getRepeaterItemLabel` throws a `TypeError` on it (confirmed), and `FaqsBlock`'s `itemLabel` and its `! empty($item['question'])` filter have the same problem: a `Localised` object is never `empty()`, so blank FAQ items stop being filtered. Use `->isEmpty()` or `in()`.
- With the Truchement macro, Atelier 2's EAV hydration only sees the English value (its scanner looks for `field.en` state paths), so other locales show empty. Expected, and fixed by hydrating from `data` in step 3.

### 1. Storage and model (Sat 19)
- Migration adding nullable JSON `data` to `atelier_blocks` (uses `atelier.table_prefix`, has `down()`). Additive.
- `AtelierBlock`: `data` cast, delete the scanners and EAV hydration, `hydrateBlock()` memoised per request per locale, `clearCache()` via `Locales::codes()`, `attributes()` deprecated, clear exception for an unregistered `block_type`.
- `BaseBlock::getTranslated()` shim over `Localised::in()`, falling back through the default locale (today it falls back to the first key). `getTranslations()` uses `->all()`.
- `HasCallToActions` uses `Localised`; the CTA repeater uses container mode with `except: ['url', 'icon', 'style', 'new_tab']`. Audit the 9 block views and the `MakeAtelierBlockCommand` stubs for direct array access.
- Replace every `app.locales` and `atelier.default_locale` read with `Locales`. Remove the `default_locale` config key.

#### Step 1 progress (2026-12-15)
Done on `v3`: composer wiring (PHP ^8.4, `chambre-noir ^3.0` and `truchement ^1.0` through symlinked path repos with version pins); migration adding nullable JSON `data` (registered in `hasMigrations`, so apps must publish it like the others); `AtelierBlock` casts `data` with `AsLocalised::structure()`, hydrates from it, memoises per locale, clears per `Locales::codes()` and refuses a `block_type` that is not a `BaseBlock` subclass; `BaseBlock::getTranslated()` and `getTranslations()` are shims over `Localised` (default-locale fallback, plain values untouched, marked and bare locale maps accepted); `HasCallToActions` uses container mode and `Localised`, and its `itemLabel` no longer throws on marked state. First real test suite: 31 tests, SQLite.

Deliberately not done yet (their own steps):
- Remaining `app.locales` and `atelier.default_locale` readers (`BlockManager`, `ConfiguresTranslatableFields`, `LocaleSelector`, `translatable-indicator` view) go with steps 2, 3 and 4. The `default_locale` config key is removed once the last reader is gone (step 4).
- `FaqsBlock`'s `itemLabel` and its `! empty($item['question'])` filter move with the FAQ container-mode change (step 2).
- A registry of allowed block classes (steps 3 and 4). Hydration currently checks `is_subclass_of(BaseBlock)`.

The branch is not runnable end to end until step 3: the admin still saves EAV rows while the front end now reads `data`.

Open risk for step 5: a block with EAV rows and a null `data` renders empty. An app that deploys v3 code before running `atelier:migrate-to-json` would show empty blocks in between. Recommendation: step 5's EAV converter also serves as a read fallback while `data` is null, so the order of deploy and command does not matter. **Confirmed by Stuart (2026-12-15): yes.** Step 5 builds the converter once and uses it both for the command and as the read fallback.

### 2. Alias and block schemas (Sat 19 to Sun 20)
- Delete `ConfiguresTranslatableFields`. Register `Field::macro('translatable', fn () => $this->localised())` with a once-per-request deprecation log.
- In-package blocks move to `->localised()` (21 sites). `->required()` now means required in the default locale only (was all locales, including hidden ones): document it.
- `MakeAtelierBlockCommand` stubs generate `->localised()`.

#### Step 2 progress (2026-12-15)
Done: `ConfiguresTranslatableFields` deleted; `Field::macro('translatable')` is now an alias for `->localised()` (registered in `AtelierServiceProvider`, skipped if another package already owns the name). All in-package blocks use `->localised()`, their `getTranslatableFields()` methods are gone, `MakeAtelierBlockCommand` stubs generate `->localised()`. `FaqsBlock` is now container mode: question and answer are localised (they were never translatable before), `getValidFaqPairs()` is public and returns plain strings in the block locale, and the view uses it. 53 tests.

Differences from the plan:
- The deprecation warning is logged once per request only outside production. ChambreNoir's `GalleriesBlock` uses the alias on every modal open, so logging in production would be noise for a year.
- `VideoBlock` also localises `subtitle`, which its old `getTranslatableFields()` omitted: the audit's subtitle drift, now pinned by a test that lists the localised fields of every in-package block.
- `VideoBlock` and `FaqsBlock` import Sceau's `SchemaType`, so they cannot even load without Sceau (audit: undeclared cycle). Sceau is a `require-dev` path repo (`../sceau`, pinned 2.0.3) so the tests can load them. The cycle itself stays in the backlog.
- Behaviour changes to document in `UPGRADING.md` (step 7): `->required()` on a localised field now means the default locale only; FAQ question and answer become per-locale fields, and FAQs saved as plain strings read as the default locale.

### 3. BlockManager and observer (Sun 20)
- Hydrate straight from `data`. Save in one `DB::transaction`: validate every `type` is a registered `BaseBlock` subclass, delete orphans through model `delete()`, one `updateOrCreate` per block.
- Delete the EAV save and extract code, `CustomBuilder`, the unbound `Atelier` facade alias and `registerGlobalBlockConfigurations` after checking nothing references them (PK and CN included).
- `Support/BlockFileCleaner`: walks `data` for files. ChambreNoir image arrays go through `ImageCleanupService::cleanupSingleImage` (guard `class_exists`), plain paths through the configured disk. Runs on `deleting` and as an old-minus-new diff on save, including gallery and carousel image lists. Deletes run in `DB::afterCommit`.
- Remove every `Log::info` and `Log::debug` that carries block content. `Log::error` keeps block id, class and message only.

#### Step 3 progress (2026-12-15)
Done: `BlockManager` hydrates from `data` (marked shape, through `AtelierBlock::getFormData()`) and saves in one transaction: orphans go through model `delete()`, one `updateOrCreate` per block writes `data`, `position` and `is_published`, and `is_published` plus `_`-prefixed keys are stripped from `data`. All EAV save and extract code, both schema scanners and every `Log::info`/`Log::debug` in `BlockManager` are gone (1,242 to about 630 lines). `CustomBuilder`, the `Atelier` facade and its composer alias, and the empty `registerGlobalBlockConfigurations()` hook are deleted (nothing referenced them: PK, LFA, Notoriety, FilamentPHP, CN and Magistere checked; LFA's method of that name is on its own provider). `Support/BlockFileCleaner` and the observer handle files. 86 tests.

How the state is checked: a form rule and `saveBlocks()` share `findStateError()`. Refused: a non-list state, a missing or invalid uuid, duplicate uuids, non-array `data`, a uuid stored on another record, and a type that is not a `BaseBlock` subclass or not offered by this manager. A stored block keeps its type even if the manager no longer offers it, so dropping a class from a collection never blocks editing a page; changing a stored block to an unoffered type is refused. This means `->blocks([...])` restrictions are enforced on save, which narrows the step 4 residual risk to the modal's `open()`.

How files are found and deleted: the walker skips translated values (Truchement refuses upload fields) and takes ChambreNoir arrays (`original` plus `conversions`) and strings that look like relative file paths (a slash, an extension, no scheme, no leading slash, no `..`, no `livewire-tmp`). Removed files are the old-minus-new diff of kept blocks plus everything in deleted blocks, deleted on `DB::afterCommit` from the new `atelier.disk` config key (default `public`, as v2 hard-coded for ChambreNoir). Before deleting, a file still referenced by any block's `data` (a `LIKE` on the raw JSON) is kept, which covers shared uploads and an image moved between blocks. The observer runs on `deleted`, not `deleting`: outside a transaction the block would otherwise count as still using its own files.

Differences from the plan and notes for later steps:
- Step 5: the EAV read fallback must hook into `AtelierBlock::getFormData()` (BlockManager hydration) as well as `resolveBlock()` (front end). Until then a block with EAV rows and null `data` hydrates empty in the admin, and a save writes `[]` over the null, so `migrate-to-json` would skip it without `--force`. The branch is not deployed anywhere, so this only matters if step 5 slips.
- Step 4 residual risk to document: a panel user can put any relative path into block data and later remove it, which deletes that file from the `atelier.disk` disk (Flysystem refuses traversal). Panel auth only, as for `blockType`.
- Step 6: ChambreNoir's `RetouchMediaUpload::getOldImageData()` comment and `ImageCleanupService::cleanupOldImages()` refer to `BlockManager::saveBlockAttributes()`, which no longer exists. `cleanupOldImages` reads EAV rows and is now unused by Atelier.
- Magistere imports `Blackpig\Atelier\Facades\Atelier` (wrong namespace, never existed) and calls `Atelier::registerBlocks()`, behind `class_exists`, so it is dead code. It belongs with the block registry backlog item.
- No arch test yet for `Log::info`/`Log::debug` in `src`: `BlockFormModal` still has five (step 4). Add the arch test in step 4 once they are gone.

### 4. Modal (Sun 20 to Mon 21)
- Use `->localised()` fields. Replace `LocaleSelector` and the session key with the Truchement switcher (spike result).
- Security: `#[Locked]` on `blockType`, `uuid`, `componentStatePath`, `fieldConfigurations`. `open()` rejects any `blockType` outside the server-side registry or not a `BaseBlock` subclass. `fieldConfigurations` accepts only allowlisted methods (list in `BlockFieldConfig`, extendable by config) with scalar or array values; `disk`, `directory`, `acceptedFileTypes`, `visibility` and closure-taking methods are refused. Validate `type` and `uuid` on save.
- Residual risk, documented: `->blocks([...])` restrictions on a single BlockManager are not enforced server-side. Panel auth only.
- Move the preview defaults table into the blocks.

#### Step 4 progress (2026-12-15)
Done: each BlockManager renders its own `BlockFormModal` and hands it, at mount, its state path, the block classes it offers and its per-resource field configurations. Those, plus `blockType` and `uuid`, are `#[Locked]`. `open()` and `openPreview()` answer only the event naming their own state path (the event is global, so two managers on one page both used to open), and refuse a type the manager does not offer, a non-`BaseBlock` class and a malformed uuid, with a notification. Field configurations sent with the open event are ignored. `LocaleSelector`, its view, the `atelier.current_locale` session key, the unused `translatable-indicator` component and the `default_locale` config key are gone; the modal uses `<x-truchement::locale-switcher />`. `save()` lets validation errors reach the fields (it used to catch them and show a toast). No `Log::info`/`Log::debug` left in `src`; an arch test enforces it, plus no `dd`/`dump`/`ray`. 115 tests, including the ported spike checks.

How configuration is applied: per-resource configs go through `BlockFieldConfig::sanitise()` (in `BlockManager::getFieldConfigurations()` and again in the modal): only `BlockFieldConfig::CONFIGURABLE_METHODS` plus `config('atelier.configurable_methods')`, values scalars, null or arrays of them. `disk`, `directory`, `visibility`, `acceptedFileTypes`, the filename and storage callbacks and `preset` are refused even if an app adds them. Global `BlockConfigurator` configs are trusted PHP and are not filtered: PK, LFA and Notoriety rely on `attribution`, `attributionRequired` and `preset` there, and no client app uses per-resource configs. Methods are checked with `BlockFieldConfig::supportsMethod()`, which also looks at a `LocalisedSwitcher`'s first clone, instead of `is_callable` (true for every name on a `__call` object, so a typo in a config would throw instead of being skipped as before).

Differences from the plan:
- The registry check in `open()` uses the manager's own offered classes (locked at mount), not a global registry. That is stricter than planned and closes the residual risk the plan listed: `->blocks([...])` restrictions are now enforced in the modal and on save.
- Preview defaults moved into the blocks as `BaseBlock::getPreviewDefaults()`, using each block's schema defaults. The old shared table contradicted them (TextBlock `columns` 3 instead of 1, ImageBlock `max_width` 3xl instead of 4xl, CarouselBlock `height` from the hero).
- `HasCallToActions` no longer applies `BlockFieldConfig::get()` to `ctas` itself; the modal applies configs by name, so it ran twice.
- The block card's text preview reads marked values (`_t`) in the default locale.
- `BlockManager::configureBlock($class, fn)` (a per-resource schema modifier closure) is still silently ignored: a closure cannot be a Livewire property. Document it (step 7) and point to `BlockConfigurator::modifySchema()`.
- Not checked in a browser yet: the mount wiring, the switcher in the real slide-over with v3 data, and the card preview. Step 7's Playwright pass covers them in the PK worktree.

Residual risks to document (step 7): a panel user can put any relative path into block data and later remove it, deleting that file from the `atelier.disk` disk; panel auth only.

### 5. `atelier:migrate-to-json` (Mon 21)
Signature: `atelier:migrate-to-json {--dry-run} {--execute} {--block=} {--force} {--verify}`.
- No flags means dry run. Writing needs `--execute`.
- Per block report: id, type, blockable, EAV row count, converted keys, translatable keys, locales, collections and item counts, status (`ok`, `empty`, `skipped`, `drift`).
- Writes `data` per block in its own transaction, only where `data` is null (`--force` rewrites). Never deletes EAV rows.
- `--verify` hydrates each block through a retained `Legacy/EavHydrator` and compares with the JSON result. Mismatches fail the block. The legacy hydrator goes when EAV goes.
- Drift report (stored shape against current schema). Report only.
- Console output before each block and a summary. Non-zero exit on any failure.
- **Destructive in effect.** It removes nothing, but after cutover edits go only to JSON, so rolling back to Atelier 2 loses them. Flag before running anywhere. Back up first. Dry run and `--verify` on the PK DB copy first. Any production run needs Stuart's explicit confirmation.

### 6. ChambreNoir (Mon 21)
- Guard in the regenerate command (D2). `GalleriesBlock` untouched. CN CI waits for Truchement on Packagist.

### 7. Tests, docs, PK verification (Mon 21 to Tue 22)
- Pest on SQLite. Cover: model round trip and legacy shapes; the `getTranslated` shim; the French subtitle regression; the migration command (dry run writes nothing, execute, idempotent, `--force`, `--verify` mismatch, EAV untouched); BlockManager save atomicity and file cleanup (orphan, gallery image removal, rollback keeps files); the modal (marked data in and out, default-locale required, forged `blockType` rejected, disallowed config refused, locked props); the alias and `BlockConfigurator` against localised fields; arch rules (no `dd`/`dump`/`ray`, no `Log::info`/`Log::debug` in `src`). Keep the Grimoire tests.
- Docs: `UPGRADING.md`, `CHANGELOG.md`, README, `docs/*.md`, Boost guidelines in `resources/boost`. No em or en dashes.
- PK, worktree with a DB copy only: path-repo Atelier and Truchement, convert `PracticesBlock`, `QuoteBlock` and `AtelierServiceProvider`, dry run, `--verify`, execute on the copy. Playwright as the Claude admin user: edit every block type in en/fr/nl, switch locale in the modal, confirm `nl` survives in the DB, render the front end in all three locales, delete a block and a gallery image and check the files.

### 8. Release (Tue 22 to Wed 23)
After Truchement 1.0.0 is public: swap path repos for `^1.0`, run `/bpc-package-release` for Atelier 3.0.0 and 2.1.2, and CN 3.0.0 with the guard. Update `~/.claude/backlog.md`.

## Handoff (2026-12-15, end of step 4)

State: steps 0 to 4 are done on `v3`. Next is step 5 (`atelier:migrate-to-json`, the retained `Legacy/EavHydrator`, and the EAV read fallback). Atelier PR #18 (2.x) and Sceau PR #13 are merged, Truchement PRs #5 and #6 and CN PRs #12 and #13 are merged. Tags (Atelier 2.1.2, Sceau 2.0.3, Truchement 1.0.0, CN 3.0.0) wait for Stuart, in that dependency order, at step 8.

Environment:
- Atelier `v3` uses symlinked path repos `../chambre-noir` (pinned 3.0.0), `../truchement` (1.0.0) and, dev only, `../sceau` (2.0.3). Keep those checkouts on `main`. `vendor/bin/pest` (115 tests, SQLite) and `vendor/bin/pint --dirty` run from the repo root.
- Test fixtures: `tests/Fixtures/Page` (host model, table from `tests/Fixtures/migrations`), `PlainBlock`, `OtherBlock`, `LocalisedBlock` (localised fields in a Section, a RetouchMediaUpload, a container-mode repeater; view `fixtures::localised-block`), `Livewire/PageForm` (one BlockManager, no view rendered). The modal is tested directly with `Livewire::test(BlockFormModal::class, [mount params])`.
- PK worktree: `~/Clients/Sites/paulakoning-atelier-v3`, branch `atelier-v3`, https://paulakoning-atelier-v3.test, DB copy `__paula_koning_atelier_v3__`, Claude admin user (`claude@blackpig.eu` / `password`, copy only). It runs Atelier 2.1.2 from a vendor copy and has uncommitted `composer.json` and `composer.lock` changes (path repos for the local checkouts). Never touch `~/Clients/Sites/paulakoning`. Its dev DB may not match production; Stuart is arranging a production dump for the migration rehearsal.
- The `spike/truchement` branch and its `/tmp/atelier-spike` worktree were deleted on 2026-12-15 after the spike tests were ported.

Next session, in order:
1. Step 5: `atelier:migrate-to-json` and the shared EAV converter (starting points below). Scheduled Mon 2026-12-21, so this is ahead of plan.
2. Step 6: the ChambreNoir regenerate-command guard (D2), and the stale `saveBlockAttributes` comment and unused `cleanupOldImages()` in CN.
3. Step 7: tests left from the list, docs (README still documents `default_locale`, `UPGRADING.md` collects the behaviour changes recorded in the step 2 to 4 progress), then the PK worktree conversion and the Playwright pass. The browser pass is the first real check of the step 4 modal wiring.
Still waiting on Stuart: the production dump for the migration rehearsal, and the tags at step 8.

Step 5 starting points (read the step 1 to 4 progress above first):
- The EAV read fallback hooks into two places: `AtelierBlock::getFormData()` (admin hydration) and `AtelierBlock::resolveBlock()` (front end). The converter is built once and shared with the command (Stuart confirmed 2026-12-15).
- `git show c3e017b^:src/Forms/Components/BlockManager.php` has the old `extractBlockAttributes` and `extractRepeaterCollection` for reference, but D4 says to read the EAV `translatable` and `locale` columns, not the schema. `AtelierBlockAttribute::getCastedValue()` decodes values.
- Output `{"_t": {...}}` for translatable rows, plain values otherwise, collections as lists by `collection_index`.

## Out of scope for v3

Block registry (`Atelier::registerBlock()`), `HasStructuredData` and the Sceau cycle, moving `GalleriesBlock` into Atelier, `ImageSourceDiscoverer`, a scheduled orphan prune, the rest of the BlockManager slimming. All go in the backlog.

## Fallback at go/no-go

If Atelier 3 is not ready: ship Truchement, CN 3.0, Atelier 2.1.2 and the PK model conversion. That fixes the `nl` wipe on its own.

## Verification

- `vendor/bin/pest` green, `vendor/bin/pint --test`, CI on PHP 8.4 with Laravel 12 and 13.
- Migration `--verify` clean on the PK DB copy; `nl` survives an edit and save of an existing block.
- Playwright pass as in step 7.
- A forged `blockType` and a forged `acceptedFileTypes` config are refused.

## Scratchpad

New ideas go here, not straight into code.

-
