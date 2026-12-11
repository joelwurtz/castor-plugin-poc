# Castor plugins POC, the other way

Proof of concept for [jolicode/castor#943](https://github.com/jolicode/castor/issues/943),
built on top of [#948](https://github.com/jolicode/castor/pull/948) (`6ed1f815`), with
the same layout, the same plugins, the same projects and the same `poc:check` as
[the POC of @lyrixx](https://github.com/lyrixx/test/tree/castor-plugin-poc), but with
the other view of what a plugin is.

## The idea

- A plugin is a **PHP library first**, like any other. Its `composer.json` is the
  one of a library: `require`, `autoload`. What it autoloads is what it exposes,
  with plain `#[AsTask]`, `#[AsListener]` and `#[AsContext]`: no new attribute.
- The `castor.php` of a plugin's repository is **its own tooling**, like in any
  other project using Castor. A project registering the plugin never loads it,
  so nothing internal can leak: the author does not need to mark what is
  internal, it just is not autoloaded.
- The tooling of the repository has its own `castor.composer.json`, as in any
  other project: its dev dependencies (`michelf/php-markdown`) and the plugins
  it uses to work on itself. The `require` of the library is not duplicated
  there, and neither is the plugin itself: Castor requires it from its own
  directory (a path repository), because its `composer.json` is a
  `"type": "castor-plugin"`.
- The **project chooses** what it takes from a plugin, with `register_plugin()`:
  the tasks to keep, to exclude or to rename, a prefix, and the directory the
  tasks run in.
- A plugin can be registered **several times**, each time with its own prefix,
  mount and filter. A task name already taken is an error.
- Requiring a package without registering it gives its functions and classes,
  nothing else.
- **Two kinds of repositories**, which a project cannot tell apart:
  - **a library made for Castor** (`"type": "castor-plugin"`) needs a
    `composer.json` only. Without a `castor.composer.json`, Castor reads it
    instead, installs its `require` in `.castor/vendor/`, locks them in
    `castor.composer.lock` and leaves its `require-dev` out (what #934 does).
    The plugin is the root project, so its autoloaded tasks are its own:
    nothing to register, and its `castor.php` is its internal tooling
    (`plugins/lint`);
  - **an existing library that optionally ships Castor tasks**, like
    `doctrine/orm` (no `castor-plugin` type) needs a `castor.composer.json`: its
    `composer.json` is the one of a library, which Castor never reads (a Symfony
    application has one next to its `castor.php` too), and its requirements are
    not meant for Castor. The tooling lists what it needs, and the library
    itself (`plugins/orm`).
  - A library made for Castor can also have a `castor.composer.json`, when its
    tooling needs dependencies that its users must not get, as it leaves its
    `require-dev` out (`plugins/qa`). Castor then requires the plugin from its
    own directory.

```php
// What the plugin autoloads, with the context of the project
register_plugin('acme/docker');

// Patterns: the last one matching a task wins; true keeps, false excludes, a string renames
register_plugin('acme/qa', task_filter: ['qa:*' => true, 'qa:lint' => false, 'qa:cs' => 'check:style']);

// A callback receives each task: modify it, return false to exclude it
register_plugin('acme/docker', task_filter: function (AsTask $task) {
    if ('up' === $task->name) {
        $task->name = 'start';
    }

    return $task;
});

// Once per application of a monorepo
register_plugin('acme/qa', prefix: 'project-a', mount: 'project/a');
register_plugin('acme/qa', prefix: 'project-b', mount: 'project/b', task_filter: ['qa:lint' => false]);
```

A pattern list with only excluding patterns keeps every other task; as soon as
one pattern includes tasks (`true` or a new name), the tasks matching no pattern
are excluded. A rename replaces what is before the `*` of the pattern (or the
whole name when there is none): `'qa:cs:*' => 'project-a:cs'` turns `qa:cs:fix` into
`project-a:cs:fix`.

## Run it

Castor and Composer installed, PHP 8.4 or later:

```bash
castor poc:check   # installs, runs every scenario from a clean state
castor poc:clean   # removes what the scenarios installed
```

`poc:check` runs the Castor copy (`castor/bin/castor`) in each directory:

```text
plugins/qa: its own tooling, its tasks, and the ones of its dev plugin          ✔   docker:down, docker:up, qa:cs, qa:lint, website:build
plugins/qa: composer.json is the library, castor.composer.json the tooling      ✔
plugins/qa: it requires itself without castor.composer.json saying so           ✔
plugins/lint: its tasks and its internal one, with nothing to register          ✔   lint:run, release:prepare
plugins/lint: its composer.json is installed in .castor/vendor, no require-dev  ✔
plugins/qa: its internal listener runs too                                      ✔
plugins/qa: an internal task uses a dev package of castor.composer.json         ✔
apps/shop: the tasks of acme/docker, none of acme/qa                            ✔   deploy, docker:down, docker:up
apps/shop: the context of acme/docker                                           ✔
apps/shop: the functions of a required package, not registered                  ✔
apps/shop: the dev tooling of acme/qa is not installed                          ✔
apps/mixed: acme/qa and acme/lint, no internal task                             ✔   a:qa:cs, a:qa:lint, b:lint:run
apps/monorepo: acme/qa twice, with a prefix and a mount each                    ✔   project-a:qa:cs, project-a:qa:lint, project-b:qa:cs
apps/monorepo: in project/a, the listener runs once                             ✔
apps/monorepo: the internal listener does not run                               ✔
apps/monorepo: in project/b                                                     ✔
apps/monorepo: the context of acme/qa, once                                     ✔
apps/filter: patterns (exclude, rename) and a callback (rename)                 ✔   check:style, docker:down, docker:start
apps/filter: a renamed task still runs                                          ✔
apps/conflict: the same plugin twice with the same names is an error            ✔
plugins/orm: the plugin cannot be installed, here or in a project: an error     ⚠   symfony/console ^7.4 vs 8.1 bundled
apps/orm-user: the plugin cannot be installed, here or in a project: an error   ⚠   symfony/console ^7.4 vs 8.1 bundled
```

## Layout

| Directory        | What                                                                                                                      |
|------------------|---------------------------------------------------------------------------------------------------------------------------|
| `castor/`        | Castor at #948, with the POC changes (see below)                                                                          |
| `plugins/qa`     | `acme/qa`: a library with its tasks, context and listener in `src/tasks.php`, and its own tooling in `castor.php` + `.castor/` |
| `plugins/lint`   | `acme/lint`: a `composer.json` alone, with a `require-dev`, no `castor.composer.json`; its internal task is in `castor.php` + `.castor/` |
| `plugins/docker` | `acme/docker`: no `castor.php`, tasks and classes in its autoload, like `castor-php/docker`                                |
| `plugins/orm`    | `acme/orm`: an existing library first, like `doctrine/orm`, with a `castor.composer.json` for its optional tasks, requiring `symfony/console` 7 while Castor bundles 8 |
| `apps/shop`      | Registers `acme/docker`, uses `acme/qa` for its functions only                                                            |
| `apps/monorepo`  | Registers `acme/qa` twice, as `project-a:` in `project/a` and `project-b:` in `project/b`, the second without `qa:lint`    |
| `apps/filter`    | Filters and renames the tasks of `acme/qa` with patterns, and the ones of `acme/docker` with a callback                   |
| `apps/mixed`     | Registers `acme/qa` (with a `castor.composer.json`) and `acme/lint` (a `composer.json` alone) as `a:` and `b:`            |
| `apps/conflict`  | Registers `acme/qa` twice with the same names: an error                                                                    |
| `apps/orm-user`  | Requires and registers `acme/orm`                                                                                         |

The plugins are not on Packagist: the projects, and `acme/qa` for itself and for
its dev plugin, require them through a
[path repository](https://getcomposer.org/doc/05-repositories.md#path), in
`castor.composer.json`.

## What this changes compared to the other POC

| | Other POC | This one |
|---|---|---|
| What is exposed | what is marked `#[AsExposed*]`, from `castor.php` and from the autoload | what the plugin autoloads, plain attributes |
| `castor.php` of a plugin | loaded by the projects, internal files included | never loaded by the projects: it is the tooling of the repository |
| Dependencies of the repository's tooling | `require-dev` of `composer.json`, which Composer never installs for a project | `castor.composer.json`, as in any other project |
| The plugin's own `vendor/` | loaded by Castor in the plugin's repository (mixes two versions of `symfony/console`, silently) | not loaded: Castor installs `castor.composer.json` against the bundled packages |
| Project side | all or nothing | `task_filter`: keep, exclude, rename, per registration |
| Working directory | `workingDirectory:` | `mount:` |
| Same names registered twice | not checked | an error |
| A `register_plugin()` in a plugin | ignored | nothing to ignore: the `castor.php` of a plugin is not loaded by the projects |

## Findings

1. **Marking what is internal is not needed when it is not autoloaded.** The
   internal tasks, context and listener of `acme/qa` live in `.castor/`, loaded
   by its `castor.php`: nothing in a project registering `acme/qa` mentions them
   (`apps/monorepo`: "the internal listener does not run").
2. **A plugin whose requirements clash with the bundled packages is refused
   everywhere, loudly.** `acme/orm` requires `symfony/console` 7.4, Castor bundles
   8.1: Composer refuses it in its own repository (through `castor.composer.json`)
   and in a project, with the same message. There is no state where it works
   for its author and not for its users, and no silent mix of two versions. The
   price: a library that cannot follow the bundled versions cannot ship tasks.
3. **Self-requiring the library is Castor's job, not the author's.** To use its
   own exposed tasks in its repository, `acme/qa` has to be installed from
   itself. Writing it in `castor.composer.json` (a path repository on `.`, and
   a `require`) is the part a newcomer would have to learn, so Castor does it:
   next to a `castor.composer.json`, a `composer.json` with
   `"type": "castor-plugin"` is required from its own directory, as `*@dev`
   (`Import/Remote/ComposerApplication.php`). `castor.composer.json` only lists
   the tooling, `castor composer show` lists `acme/qa`, and it is locked in
   `castor.composer.lock`. The `register_plugin('acme/qa')` of its `castor.php`
   stays: installing is not exposing. #934 reads the `composer.json` itself when
   there is no `castor.composer.json`; this goes further, as the two coexist.
4. **PHP defines a function only once.** The next registrations of a plugin reuse
   the definitions of the first one, so only its tasks are added again: its
   listeners run once, and its contexts are registered once. The consequence: a
   later registration cannot ask for other features, and a context or a listener
   cannot be filtered per registration. The POC makes the first an error.
5. **Renaming and prefixing compose.** The filter runs first, then the prefix, then
   the mount, so `['qa:cs' => 'check:style']` with `prefix: 'a'` gives `a:check:style`.

## Changes to Castor

On top of #948, in `castor/src` (about 260 lines changed):

- `Import/TaskFilter.php`: the patterns and the callback.
- `Import/PluginRegistrar.php`, `functions.php`: `register_plugin()` takes `mount:`
  and `task_filter:`, and can be called several times for a plugin.
- `Import/Mount.php`: `repeated` and `taskFilter`.
- `Import/Remote/Composer.php`, `Import/Remote/ComposerApplication.php`: the
  plugin of a repository requires itself.
- `Kernel.php`: a next registration of a plugin reuses its definitions and only
  adds its tasks; the filter runs on the tasks of a plugin; a task name already
  taken by a plugin is an error. As in the other POC, a package that is not
  registered exposes nothing, as in Castor 2.0, without the 1.x deprecation.

Not done: the test suite of Castor is not updated (the POC changes behaviors it
asserts) and PHPStan was not run. The patterns use `fnmatch()` on the full name of
the task (`*` matches the `:` too). Aliases are not renamed, and are not checked
for conflicts.

## Still open

- Which API for the filter: patterns, a callback, or both, and what a pattern
  that renames means (this POC: what is before the `*` is replaced).
- Filtering the contexts and the listeners of a plugin, per registration.
- Whether Castor should also register the plugin in its own repository (finding 3).
- Backward compatibility: the deprecation of #948 is dropped here, to compare
  with the other POC.
