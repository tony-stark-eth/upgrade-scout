# End-to-end scenarios

The scenarios in `scenarios/` describe what the system does today, in a form the person who
tests it by hand can read. One generic Playwright test (`tests/scenarios.spec.ts`) runs
them. Nobody writes test code per scenario.

## Life cycle of a scenario

1. **proposed**: written by an AI agent (or a developer) that explored the running system
   and the code. Not trusted yet, does not run in CI.
2. **approved**: a human tester read it, confirmed that it describes real, wanted behaviour
   and filled in `reviewed_by`. Runs in CI and gates merges.
3. **retired**: the behaviour was removed on purpose. Kept for the record, never runs.

Agents never set `approved`.

## Format

```yaml
id: login-valid-user            # unique, also the file name: login-valid-user.scenario.yaml
title: A registered user can log in
area: authentication
status: proposed                # proposed | approved | retired
reviewed_by: ""                 # name of the tester who approved it
source:                         # where this behaviour comes from in the code
    - {{legacy_dir}}/Controller/LoginController.php
preconditions:                  # plain language, checked by the reviewer
    - A user "demo@example.com" with the password "demo" exists
steps:
    - say: Open the login page
      goto: /login
    - say: Enter the e-mail address
      fill: { label: E-Mail, value: demo@example.com }
    - say: Enter the password
      fill: { label: Password, value: demo }
    - say: Submit the form
      click: { role: button, name: Log in }
    - say: The dashboard greets the user
      expect: { text: Welcome, url: /dashboard }
```

Every step should carry a `say` line: it is what the reviewer reads.

### Actions

| Action | Meaning |
|---|---|
| `goto: /path` | Open a page, relative to `E2E_BASE_URL` |
| `fill: { <target>, value }` | Type into a field |
| `click: { <target> }` | Click |
| `select: { <target>, option }` | Choose an option of a select box by its label |
| `check: { <target> }` / `uncheck: { <target> }` | Tick or untick a checkbox |
| `press: Enter` | Press a key |
| `expect: { ... }` | Assert, see below |

### Targets

Use what a human sees, in this order of preference: `label`, `role` with `name`, `text`,
`placeholder`, `testId`, and `css` only as a last resort.

### Expectations

`text` (visible on the page), `noText` (not visible), `url` (the address contains it),
`title` (page title contains it), `visible: { <target> }`, `hidden: { <target> }`,
`value: { <target>, value }`.

## Running

```sh
cd e2e
npm install
npx playwright install chromium
E2E_BASE_URL=http://localhost:8080 npx playwright test             # approved scenarios
E2E_INCLUDE_PROPOSED=1 E2E_BASE_URL=... npx playwright test        # also try the proposed ones
```

Test data that scenarios rely on belongs into one place that resets it before a run
(`globalSetup` in `playwright.config.ts`), never into single scenarios.

## Brief for an agent that writes scenarios

> You have the code of this application and a browser pointed at a running test instance.
> Find the user journeys that matter (start with the routes, controllers and forms in
> `{{legacy_dir}}`), walk through each one in the browser, and write one scenario file per
> journey in `e2e/scenarios/` using the format in `e2e/README.md`. Describe what the system
> does today, including behaviour that looks wrong: note doubts in a `notes` field instead of
> "fixing" the expectation. Set `status: proposed`, list the code files you read in `source`,
> and run each scenario with `E2E_INCLUDE_PROPOSED=1` until it passes three times in a row.
> Never set `approved`.
