# Working rules for this codebase

These rules apply to every contributor, human or AI agent. They exist because this is a
legacy system that is replaced step by step while it stays in production.

## Two zones, one namespace

| | Legacy zone `{{legacy_dir}}` | New zone `{{new_dir}}` |
|---|---|---|
| Purpose | Existing behaviour, kept alive | Everything new and everything replaced |
| Namespace | `{{namespace}}\` | `{{namespace}}\` (same, resolved first by the autoloader) |
| PHPStan | level {{legacy_level}} with a baseline that may only shrink | level max, bleeding edge, strict rules, no baseline |
| Rector, coding standard | mechanical PHP upgrades only, one rule per merge request | all quality sets, must stay clean |
| Unit tests | none: they would cement a structure that is going away | required, verified by mutation testing (Infection) |
| Safety net | end-to-end scenarios | unit tests plus the same end-to-end scenarios |

A class lives in exactly one zone. Replacing a legacy class means: write the new
implementation under the same class name in `{{new_dir}}` and delete the legacy file in the
same merge request. Callers stay untouched because the namespace does not change.

The new zone must not depend on classes of the legacy zone. The allowed exceptions are the
`BRIDGE` list in `tests/Architecture/ZoneBoundaryTest.php`. That list shrinks; it grows only
with an approved plan.

## How legacy code is replaced

1. Pick one fixed pattern from `docs/strangler-candidates.md` (for example raw database
   calls) and one small area of the application.
2. Make sure approved end-to-end scenarios cover the behaviour of that area. If not, write
   them first and get them approved.
3. Write a plan (see below) and get it approved.
4. Build the replacement in `{{new_dir}}` on top of a maintained component
   (Symfony components first) with unit tests.
5. Switch the callers, delete the legacy code, run all gates.

## Working with AI agents

- **Model.** Refactoring and planning are done with a frontier reasoning model:
  {{min_model}} or stronger. Smaller models are fine for mechanical loops only
  (running tests until green, applying a single Rector rule).
- **Plan first, then implement.** Every change starts with a plan in
  `docs/plans/YYYY-MM-DD-topic.md`, written from `docs/plans/_template.md`. A human approves
  the plan before any code changes. If reality differs from the plan, the plan is updated
  first.
- **Small merge requests.** At most {{max_files}} changed files per merge request
  (`bin/check-mr-size` enforces it). One concern per merge request.
- **Commits a human can review one by one.** Each commit does one thing, passes the gates on
  its own and says why in its message. Mechanical changes (Rector, coding standard, renames)
  never share a commit with manual changes.
- **No silent scope growth.** Problems found along the way go into the plan or a new issue,
  not into the current merge request.

## End-to-end scenarios

End-to-end scenarios are the quality gate for the legacy zone.

- Scenarios are data, not code: one YAML file per scenario in `e2e/scenarios/`
  (format: `e2e/README.md`). The person who normally tests the system by hand must be able
  to read and judge them.
- An agent with access to the code and a browser explores the running system, compares it
  with the code and writes scenarios with `status: proposed`. It records in `source` where
  the behaviour comes from.
- A human tester reviews each scenario and sets `status: approved` and `reviewed_by`.
  **An agent never sets `approved`.**
- Only approved scenarios gate a merge. A refactoring of an area without approved scenarios
  does not start.

## Gates

| Gate | Command |
|---|---|
| Merge request size | `bin/check-mr-size` |
| Legacy baseline only shrinks | `bin/check-baseline-shrinks` |
| New zone: coding standard | `vendor/bin/ecs check` |
| New zone: static analysis | `vendor/bin/phpstan analyse` |
| New zone: Rector is clean | `vendor/bin/rector process --dry-run` |
| New zone: unit tests | `vendor/bin/phpunit` |
| New zone: mutation testing | `vendor/bin/infection --threads=max` |
| Legacy zone: static analysis | `vendor/bin/phpstan analyse -c phpstan.legacy.neon` |
| Whole system: end-to-end | `cd e2e && npx playwright test` |

Run them before asking for review. A red gate is fixed, not skipped.
