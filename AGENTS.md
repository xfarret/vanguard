# AGENTS.md

This is a Symfony application. `composer.json` gives the versions of Symfony and
PHP. `symfony.lock` lists the recipes that ran. Check both before you assume
that a package is installed.

## This project

This is the Symfony 8 port of Vanguard, a backup application written with
Laravel. Read these files before you change anything:

- `docs/migration-symfony.md`: the study, and the reasons for each choice;
- `docs/migration-symfony-todo.md`: the plan, step by step, with the decisions;
- `docs/inventaire-laravel.md`: what the Laravel code does that is not obvious;
- `docs/matrice-parite.md`: the Laravel tests, and the step that ports each one.

The Laravel code stays the reference. It is in `laravel-legacy/`, a detached
git worktree of the `upgrade13` branch that is never committed. Read it to check
that the port behaves the same way. Never modify it, and never modify the
`main` or `upgrade13` branches: only the `symfony` branch changes.

`src/BackupEngine/` must not depend on any other class of `App\`, so that it
can become a bundle. Deptrac checks this rule.

The application code is split this way:

- `src/Service/`: the business functions (`BackupTaskService::start()`,
  `UserService::register()`...). A service reads and writes through managers.
- `src/Manager/`: the link with the repositories, one manager per entity. A
  manager extends `AbstractManager` (`save()`, `remove()`, `flush()`) and calls
  its repository for the reads.
- `src/Repository/`: the Doctrine queries, and nothing else.
- `src/Helper/`: utility classes with static methods only, without
  dependencies (`UserDateHelper`, `ScheduleHelper`...).
- Entry points are glue code: controllers, Live components
  (`src/Twig/Components/`), the API (`src/Api/`), commands and Messenger
  handlers call services and managers, never a repository, the `EntityManager`
  or a Twig extension. Twig extensions delegate to services and helpers.
  Services, security classes (`src/Security/`) and validators never call a
  repository or the `EntityManager` either. Deptrac checks these rules.

Run the local services with `docker compose up -d --wait`, then use the Symfony
CLI (`symfony serve -d`, `symfony console`). The web server listens on port 8010.

Code style is PSR-12 (`vendor/bin/php-cs-fixer fix`), and every PHP file starts
with `declare(strict_types=1)`. The pre-commit hook checks both rules, then runs
PHPStan (never below level 3), Rector (`vendor/bin/rector process --dry-run`) and
all the PHPUnit tests: run them before you
commit. `sh bin/install-git-hooks` installs the hook.

## Installing packages

Before writing infrastructure code or adding a third-party library, check
whether a Symfony component does the job: Lock, Cache, HttpClient, Mailer,
Messenger, Scheduler, RateLimiter, Workflow... Usually there is one, and
`composer require` installs it.

## Configuration

- Since Symfony 8.2, each component is configured at its own root key:
  `messenger:`, `cache:`, `mailer:`, `validation:`... not under `framework:` as
  in older versions.
- `config/reference.php` describes every option of the installed bundles, and
  `config/schema.json` is their JSON schema, which editors use and `lint:yaml`
  checks when `opis/json-schema` is installed. Both are regenerated when the
  container is rebuilt in debug mode. Read them instead of guessing an option.
- Prefer attributes to configuration files: `#[Route]`, `#[IsGranted]`,
  `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`, `#[Autowire]`,
  `#[Target]`... Services are autowired and autoconfigured, so a service
  definition in YAML is the last resort.
- Map request data with `#[MapRequestPayload]` and `#[MapQueryString]` on the
  arguments of an action. These attributes deserialize and validate the data,
  unlike `json_decode()`.
- `.env` is committed and contains default values only. Secrets go in
  `.env.local`, which is ignored by git, or in the vault
  (`bin/console secrets:set`).

## Running the app

- If `compose.yaml` runs services (database, mailer...), run commands through
  the Symfony CLI: `symfony console ...`, `symfony php bin/phpunit`. The CLI
  exposes the env vars of the running containers, and `bin/console` alone
  doesn't see them. `symfony serve -d` starts a web server.
- There's no need to clear the cache in dev: the kernel rebuilds what changed.
- When something fails, read `var/log/dev.log` and the profiler (`/_profiler`
  lists the last requests) before changing code.
- Makers (`bin/console make:*`) ask for missing arguments, and a
  non-interactive shell then waits forever. Pass all the arguments, with
  `--no-interaction`.

## Tests

`symfony/test-pack` provides PHPUnit: run `php bin/phpunit`. Extend
`WebTestCase` to test HTTP requests and `KernelTestCase` to test services. These
helpers replace a lot of setup code:

- `$client->loginUser($user)` instead of submitting a login form;
- `MessengerAssertionsTrait`: a message sent to an async transport isn't handled
  during a test. Call `consumeQueuedMessages()` and check what the handler did,
  such as the email it sent, or the handler stays untested;
- `#[UseRecord]` to record HTTP exchanges once and replay them, instead of
  calling real APIs;
- `ClockSensitiveTrait::mockTime()` to control the time.

## Writing

These rules apply to comments, commit messages, docs and anything written for
the team:

- Write in French: the team, the docs and the commit messages of this project
  are in French. Keep the text plain and factual. Write one idea per sentence
  and use verbs in their everyday sense. Repeat the noun instead of using a
  pronoun that makes the reader look back.
- State facts, not how good they are. Avoid words like "robust", "seamless",
  "powerful" or "simply", exclamation marks and emoji.
- Start with what changes for the reader, then explain why. Don't repeat what
  the code or the diff already shows.
- Use commas, colons and parentheses, not em-dashes.
- A commit message says what changed in one line, plus a sentence or two when
  the reason isn't obvious.

## Code

- Write a comment only for what the code can't say, such as a reason, a
  reference to a spec or a non-obvious constraint. Don't narrate the code.
- Don't set an option to its default value. `config/reference.php` shows the
  defaults.
- Fix a bug by writing a test that reproduces it first.
- Keep the diff to what the task needs: no unrelated renames, reformatting or
  refactoring.

## When a package gets in the way

These rules apply to bugs, missing features, slow code paths and APIs that make
the app write boilerplate, in Symfony or in any other package:

- Before you write a workaround, check that the problem is real. Reproduce it in
  a few lines, compare the installed version with the latest release, and
  search the issues and pull requests of the project.
- For a performance issue, measure it first, with the profiler or a benchmark,
  and keep the numbers.
- Keep the workaround small. Link the workaround to the upstream issue or pull
  request in a comment, so that it can be removed after the fix is released.
- Offer to report it upstream. Draft the issue with the reproduction or the
  numbers, or a pull request with a test when the fix is clear. Ask before
  posting anything, since it is published under the name of the person you
  work for.
- Report security issues privately, as the security policy of the project says,
  never in a public issue. For Symfony, see
  https://symfony.com/doc/current/contributing/code/security.html.

## Look it up

Symfony's APIs change between versions, and what you remember may be outdated.
The application can tell what exists:

- `bin/console debug:autowiring <keyword>`: the services you can type-hint;
- `bin/console debug:autoconfiguration <keyword>`: the attributes and interfaces
  that make a class a command, a listener, a voter, a message handler...;
- `bin/console debug:config <root key>`: the configuration as resolved;
- `bin/console debug:router`, `debug:container --env-vars`, `debug:messenger`,
  `debug:event-dispatcher`...;
- `bin/console lint:container`, `lint:yaml config/`, `lint:twig templates/`: to
  catch errors before running;
- `vendor/symfony/<package>/CHANGELOG.md`: what each version added, deprecated
  or removed. Read the sections of the recent versions before you use a
  component;
- the source and the docblocks in `vendor/`;
- https://symfony.com/doc/current/, switched to the version of `composer.json`
  when it differs.
