# upgrade-scout

A first look at a legacy PHP project, and a safe way to start modernising it.

upgrade-scout runs the tools an experienced developer would reach for on day one
(PHPStan, Rector, Psalm taint analysis, phpat, the ShipMonk tools) against a project it has
never seen, in a sandbox, and gives you two things:

- **`scan`**: one report that says where the project stands and what to do first.
- **`init`**: a starter kit for replacing the legacy code step by step while it stays in
  production: a legacy zone under moderate rules, a strict new zone with the same
  namespace, quality gates, and working rules for AI agents and humans.

The project you point it at is never modified. It is mounted read-only, and the container
has no network.

## Quick start

You need Docker and `make`.

```sh
git clone https://github.com/tony-stark-eth/upgrade-scout.git && cd upgrade-scout

# 1. Diagnose
make scan PROJECT=/path/to/legacy-project OUT=/path/to/report
#    -> report.md, report.json and the raw tool output in OUT/

# 2. Generate the starter kit
make init PROJECT=/path/to/legacy-project OUT=/path/to/report
#    -> OUT/kit/, start with KIT.md
```

For useful results the project's dependencies should be installed
(`composer install --no-scripts --no-plugins`). Without `vendor/` the scan still runs, but
the analysers cannot resolve library classes.

## What `scan` reports

| Check | Tool | Question it answers |
|---|---|---|
| Inventory | built in | How big is it, which PHP does it claim, which tooling exists already? |
| Lifecycle | built in, data from endoflife.date | Which PHP and framework versions are end-of-life, which packages are abandoned? |
| Replaceable patterns | built in (nikic/php-parser) | Which hand-rolled patterns (raw SQL, superglobals, `mail()`, cURL, `exec()` ...) can a Symfony component replace, and where are they concentrated? |
| Composer dependencies | shipmonk/composer-dependency-analyser | Which dependencies are unused, undeclared or misplaced? |
| PHPStan | phpstan, deprecation rules, shipmonk/dead-code-detector | How many errors at level 0, 5 and max, how many deprecated usages, how much dead code? |
| Rector (dry run) | rector | How much of the PHP upgrade is mechanical, and through which rules? |
| Psalm taint analysis | vimeo/psalm | Where does user input reach SQL, HTML, the shell or the filesystem? |

Every check is independent. A tool that crashes on a strange code base shows up as
`failed` in the report and does not cost you the other results.

Options (pass them after `--` when you call the image directly):

```
--target-php=8.5          PHP version the upgrade aims for (default: newest release that is a year old)
--phpstan-levels=0,5,max  levels to measure
--only=phpstan,rector     run a subset of the checks
--timeout=1800            seconds per tool run
```

## What `init` generates

The kit implements one opinionated way of modernising legacy code:

1. **Two zones, one namespace.** The existing code stays in its directory (say `src/app`).
   A second directory (`src/app2026`) serves the same namespace and is resolved first by
   the autoloader. A legacy class is replaced by writing the new implementation under the
   same name in the new zone and deleting the old file. Callers do not change.
2. **Different rules per zone.** Legacy zone: PHPStan at a moderate level with a baseline
   that may only shrink, Rector for mechanical PHP upgrades one rule at a time, no unit
   tests. New zone: PHPStan max with bleeding edge, strict rules, ShipMonk, Symplify and
   Tomas Votruba's rules, Rector quality sets, unit tests verified by Infection.
   A phpat rule keeps the new zone from depending on the legacy zone.
3. **End-to-end scenarios are the safety net.** Scenarios are YAML data a manual tester can
   read. An AI agent with access to code and browser proposes them, a human approves them,
   and one generic Playwright test runs the approved ones.
4. **AI refactoring with discipline.** Frontier model, plan first and get it approved, then
   implement. At most 50 changed files per merge request, commits a human can review one
   by one. `AGENTS.md` spells it out, two small scripts enforce the limits in CI.
5. **Pattern by pattern.** `docs/strangler-candidates.md` lists the fixed patterns found in
   your project and the component that replaces each.

`init` options: `--legacy-dir`, `--new-dir`, `--namespace`, `--legacy-level` (default 5),
`--max-files` (default 50), `--min-model`, `--target-php`.

## Safety model

- The project is mounted read-only. Reports go to a separate output directory.
- The container runs without network (`--network none`) and as your user, not root.
- PHPStan and Rector use static reflection: they read the project's code, they do not run
  it. Psalm and the dependency analyser load the project's Composer autoloader, which
  executes the files listed under `autoload.files`. That is why the sandbox matters: scan
  code you do not trust only through `make scan` or with the same `docker run` flags.
- Each tool lives in its own Composer project under `tools/`, so the scanner's own
  dependencies never leak into the analysis of your code.

## Limits

- The image runs PHP 8.5. Psalm and the dependency analyser cannot load the autoloader of
  a project that requires a newer PHP; those two checks then report `failed`.
- Numbers are a first reading, not a verdict. PHPStan sees no framework container, so
  dynamic service access shows up as errors, and dead-code candidates include every entry
  point the tool cannot know about.
- The dependency check sees PHP code only. Packages a framework loads through
  configuration (bundles, plugins) show up as unused. Check before you remove one.
- Psalm's taint analysis does not know framework request objects out of the box. It finds
  flows from superglobals reliably, flows through a framework only with the matching Psalm
  plugin.
- The end-of-life data is a snapshot (`resources/lifecycle.json`). Refresh it with
  `make lifecycle`.

## Development

```sh
make install   # dependencies of the scanner and of every tool
make qa        # coding standard, PHPStan max, Rector, unit tests
make e2e       # scan the fixture project in the sandbox and generate its kit
make help      # everything else
```

There is no PHP on the host: every target runs in Docker.

The scanner is small on purpose. A check is one class implementing
`UpgradeScout\Scan\Check`; a replaceable pattern is one entry in `resources/patterns.php`;
a kit file is one template in `resources/kit/`.

## License

MIT
