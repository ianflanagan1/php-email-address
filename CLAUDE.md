# php-email-address

An email address value, `EmailAddress::parse($text)`, which returns the address, or a [php-result-object](https://github.com/ianflanagan1/php-result-object) `Failure` holding an `EmailAddressError`. It is the value object to copy when writing another.

## Checks

Every linter, analyzer and unit test runs from the git pre-commit hook,
`.githooks/pre-commit`, which `task setup` turns on. It runs `task
pre-commit`, the fast local gate, which adds what the fixers changed to the
commit. That task refuses to run while the working tree has unstaged changes
or untracked files, so commit with `git add -A && git commit -m "…"`, and
stage everything before running it by hand. No Claude
Code hook checks this project.

Run each as `devbox run -- task <name>`:

| Task | Runs |
|---|---|
| `fix` | Every fixer, fixes applied: `composer install`, Rector (the PHP-version set and name-all-arguments) and Pint. Fails only when a tool errors, never on a finding it can't fix |
| `fix:check` | The same without fixing: Rector `--dry-run` and Pint `--test`; fails if either would change a file |
| `lint` | The project's own rules: `composer validate`, the pinned PHP, `php-ianf-strict-baseline verify`, no comment that turns a check off, no tool settings of the project's own, and `coupled` |
| `analyze` | PHPStan (level 10, with php-ianf-strict-baseline's rules), deptrac and `composer audit` |
| `test:unit` | PHPUnit, every test not in the `integration` group |
| `test:all` (alias `test`) | PHPUnit, every test |
| `test:mutation` | Infection over `src/`, at 100% MSI and 100% covered MSI |
| `pre-commit` | Refuses unless everything is staged, then `fix`, `lint`, `analyze`, `test:unit`, in that order, then `git add -A`; the hook and `task agent:land` run it |
| `check` | `fix:check`, `lint`, `analyze`, `test:all`, `test:mutation`; for CI, and changes nothing |

## Tools

The tools, tasks and settings come from php-preset-ianf-strict-2
(`~/projects/php/presets/php-preset-ianf-strict-2`): `composer.json` requires it in
`require-dev`, `devbox.json` includes its `plugin.json`, and each task in
`Taskfile.yml` runs the preset's task of the same name from its
`Taskfile.project.yml`. The architecture, PHPStan and Pint rules are
php-ianf-strict-baseline's, which the preset requires; its README sets out the
roles and the rules. Change a check there, not here: the project has no
`phpstan.neon`, `deptrac.yaml`, `pint.json` or `phpunit.xml`, and `lint` refuses
them. The tools keep their caches in `cache/`, which `.gitignore` ignores;
`php-ianf-strict-baseline verify` fails without the line.

The preset isn't published yet, so `composer.json` names its checkout through
`$HOME` in a path repository, which Composer expands, and Composer links it
into `vendor/`: a change to the preset takes effect here at once.
`composer.lock` records the expanded path.

The libraries it requires aren't published yet either, so `composer.json` names
each one's checkout under `$HOME/projects/php/` in a path repository too, the
libraries they require among them, since Composer reads path repositories only
from the root package.

## Layout

- `src/Core/`: `EmailAddress` and `EmailAddressError`, value code
- `tests/Core/EmailAddressTest.php`: its tests, which compare with php-value-equality's `EqualityAssertion`, a `require-dev` package

## Decisions made

- `Core\EmailAddress` is the value object to copy when writing another: a `final readonly class` that implements `Value`, public promoted properties in a private constructor, one `#[NoDiscard]` factory method named for its input that returns a `ResultUnion` of the value and an error enum, private static methods that each check one part, and a `text()` method for its written form. It normalises in the factory method so that equal addresses have equal properties, and declares no `equals()`.
- `EmailAddress` normalises with PHP's intl extension, which `composer.json` requires: the global `Normalizer` for NFC and `idn_to_ascii()` for the domain. Symfony's polyfills for both are out, and `composer.json` replaces `symfony/polyfill-intl-normalizer` so that no dev tool installs it either: the polyfill's `Normalizer` caches its tables in static properties, which makes every core call that reaches it impure, and php-ianf-strict-baseline reports it. The results come from the machine's ICU, so they can differ between machines with different ICU releases, but never within one run.
- This project's tests compare with `EqualityAssertion::assertEqual()`, never `assertEquals()`, or `assertSame()` on an object or an array that holds one.
- Every function that can fail, private helpers among them, returns a php-result-object's `ResultUnion<T, E>`, `Success::of($value)` or `Failure::of($error)`, and is marked `#[NoDiscard]`; none returns `T|SomeError`. A caller tells the two apart with `Results::isSuccess()`, never `instanceof Success`, which drops the type arguments, and passes a `Failure` on as it is. An error type implements `ResultErrorInterface`, which extends `Value`: an enum implements it, and a sealed union's interface extends it. Tests assert a failure with `EqualityAssertion::assertEqual(Failure::of(...), ...)`, and unwrap a success by failing the test when `Results::isSuccess()` is false.

Parallel agent sessions each work in a slot of the agent worktree pool
(`task agent:start`; see `~/projects/go/agent-worktrees/README.md`), configured by
`.config/agent-worktrees.toml`. A slot is at `~/agent-worktrees/php/php-email-address/slot-NN`,
so a path to anything outside the repository must not be relative:
`devbox.json` and `composer.json` both name the preset through `$HOME`, as `composer.json` does the libraries it requires, and each slot installs its own `vendor/` from `composer.lock`.

@~/projects/go/agent-worktrees/AGENT.md

## Depends on a repository being phased out

php-ianf-strict-baseline is being phased out, replaced by the PHP preset. This project still depends on it through the preset: `lint` runs `php-ianf-strict-baseline verify`, PHPStan runs its rules, and `composer.json` lists its GitHub repository, which Composer needs to install it. When its rules move into the preset or a package of their own, drop the repository entry here and follow the preset's new release.
