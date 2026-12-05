# Rerail rules

[Rerail](https://neralabs.github.io/rerail/) checks the code a coding agent
writes against these rules while it works, and steers the agent back in the same
session. A steer is advice: no rule here blocks an edit. Rerail judges only the
lines the agent changed, so existing code that predates a rule is not reported.

- `rules/` holds the rules Rerail runs, one JSON file each. It runs them for
  everyone who has Rerail started in this repository.
- `drafts/` holds the same rule with the `caught` and `passed` cases it was
  proven with. `server/tests/RerailRulesTest.php` fails when a draft and its
  rule differ, when one has no partner, or when a rule is set to block.
- `packs.json` lists the rule packs Rerail runs here, each at one exact
  version, so every computer and CI run the same packs for the same commit.
- `.npmignore` keeps this folder out of the published package.

## Rules

| Rule | Keeps |
| --- | --- |
| `qb-quickbooks-spelling` | "QuickBooks" in docs, translations and templates |
| `qb-renamed-package-names` | the old `quickbooks-engine` name out |
| `qb-no-embedded-credentials` | no 32+ character secret or token in a file |
| `qb-no-unsafe-php-functions` | no eval, shell or unserialize in `server/src` |
| `qb-translate-http-text` | controller text is a translation key |
| `qb-explicit-boolean-checks` | `=== false`, not `!`, in `server/src` |
| `qb-no-short-ternary` | no `?:` in PHP (Squiz) |
| `qb-php-120-columns` | PHP lines within 120 columns (PHPCS) |
| `qb-markdown-80-columns` | Markdown wrapped at 80 columns (MD013) |
| `qb-no-functions-in-pest-files` | helpers live in `server/tests/Support` |
| `qb-no-unconditional-test-skip` | no test skipped to get green |
| `qb-no-console-debugging` | no `console.log` or `debugger` in the engine |

Each rule's conventions are written down in `CONTRIBUTING.md` and
`.codacy/instructions/review.md`. Rerail covers only what a pattern can see.
Review, Codacy and CI still decide whether tests exist, a change touches every
artifact (config, docs, lock files, licenses), tenant scoping is right and a PR
is minimal.

## Add or change a rule

Start with the cases, as with any test.

1. Write `drafts/<name>.json`: the rule plus at least one file it must catch and
   one near miss it must pass. `rerail rules test --help` prints the format.
2. Run `rerail rules test .rerail/drafts/<name>.json`. Every case must match,
   and the repository matches should be real violations, a handful at most.
3. Copy the draft's `rule` into `rules/<name>.json`. The file name is the rule
   id without `local:`.
4. Run the drift test: `php scripts/pest-runner.php --exclude-group=sandbox
   --filter=RerailRules`.

A rule with many matches in the existing code is still fine when the new code
should follow it, because only changed lines are reported. A rule that steers
over and over on code that must stay as it is should become `"mode": "log"`.

## Packs

`packs.json` holds what was set up on a computer for this repository: `php`,
`javascript` and `complexity` for the whole repository, and `python-practice`
and `python-security` for `.github/workflows`. That is 52 rules on by default.
Rerail's set-up also turned on three `php` rules that match `phpstan.neon.dist`
(`phpstan-if-always-false`, `phpstan-missing-function-return-type`,
`phpstan-random-int-parameters`). An on/off choice is a setting in Rerail's own
database, not a file, so a new computer gets them by running
`rerail packs calibrate` in the repository.

To change a pack, edit `packs.json` (exact versions only), then run
`rerail scan --repo . --scope git-diff --base origin/main` to check it loads.
While the file exists, `rerail packs add` and the dashboard refuse to change
the repository's packs.

## Per computer

Rerail is installed under `~/.rerail`. Run `rerail start` in the repository
once.
