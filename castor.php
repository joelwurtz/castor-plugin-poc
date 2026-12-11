<?php

namespace poc;

use Castor\Attribute\AsTask;
use Symfony\Component\Process\Process;

use function Castor\context;
use function Castor\fs;
use function Castor\io;
use function Castor\run;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

const BUILTIN_COMMANDS = ['_complete', 'completion', 'help', 'list'];

#[AsTask(description: 'Installs the dependencies of the Castor copy, without its dev ones, like in the phar')]
function install(): void
{
    if (is_file(__DIR__ . '/castor/vendor/autoload.php') && !is_dir(__DIR__ . '/castor/vendor/phpunit')) {
        return;
    }

    // Without --no-dev, the dev packages of Castor (phpunit, sebastian/*...)
    // count as packages bundled with Castor, which the phar does not bundle
    run(['composer', 'install', '--no-dev', '--no-interaction'], context: context()->withWorkingDirectory(__DIR__ . '/castor'));
}

#[AsTask(description: 'Removes what the scenarios installed')]
function clean(): void
{
    fs()->remove([
        ...glob(__DIR__ . '/plugins/*/vendor'),
        ...glob(__DIR__ . '/plugins/*/composer.lock'),
        // Written when Composer::PLUGIN_REPOSITORY_USES_PLAIN_COMPOSER is false
        ...glob(__DIR__ . '/plugins/*/castor.composer.lock'),
        ...glob(__DIR__ . '/plugins/*/.castor/vendor'),
        ...glob(__DIR__ . '/{apps,plugins}/*/.castor.stub.php', \GLOB_BRACE),
        ...glob(__DIR__ . '/apps/*/.castor/vendor'),
        ...glob(__DIR__ . '/apps/*/castor.composer.lock'),
    ]);
}

#[AsTask(description: 'Runs the scenarios with the Castor copy, from a clean state')]
function check(): int
{
    install();
    clean();

    $failures = 0;
    $rows = [];
    $check = static function (string $scenario, string $status, string $detail = '') use (&$rows, &$failures): void {
        $rows[] = [$scenario, $status, $detail];
        $failures += '✘' === $status ? 1 : 0;
    };
    $expect = static fn (bool $ok): string => $ok ? '✔' : '✘';

    // The repository of a plugin: a PHP library, with its own Castor tooling next to it
    $tasks = tasks('plugins/qa');
    $check('plugins/qa: its own tooling, its tasks, and the ones of its dev plugin', $expect(['docker:down', 'docker:up', 'qa:cs', 'qa:lint', 'website:build'] === $tasks), implode(', ', $tasks));
    $check('plugins/qa: composer.json is the library, castor.composer.json the tooling', $expect(!file_exists(__DIR__ . '/plugins/qa/vendor') && is_dir(__DIR__ . '/plugins/qa/.castor/vendor/michelf') && !is_dir(__DIR__ . '/plugins/qa/.castor/vendor/phpunit')));
    $check('plugins/qa: it requires itself without castor.composer.json saying so', $expect(!str_contains((string) file_get_contents(__DIR__ . '/plugins/qa/castor.composer.json'), 'acme/qa') && is_link(__DIR__ . '/plugins/qa/.castor/vendor/acme/qa')));
    $output = castor('plugins/qa', ['qa:cs'])->getOutput();
    $check('plugins/qa: its internal listener runs too', $expect(str_contains($output, '[acme/qa internal listener]') && str_contains($output, '[acme/qa listener]')));
    $check('plugins/qa: an internal task uses a dev package of castor.composer.json', $expect(str_contains(castor('plugins/qa', ['website:build'])->getOutput(), '<h1>acme/qa</h1>')));

    // The other way to write a plugin: its composer.json alone, no castor.composer.json
    $tasks = tasks('plugins/lint');
    $check('plugins/lint: its tasks and its internal one, with nothing to register', $expect(['lint:run', 'release:prepare'] === $tasks), implode(', ', $tasks));
    $check('plugins/lint: its composer.json is installed in .castor/vendor, without its require-dev', $expect(is_file(__DIR__ . '/plugins/lint/castor.composer.lock') && is_dir(__DIR__ . '/plugins/lint/.castor/vendor/sebastian') && !is_dir(__DIR__ . '/plugins/lint/.castor/vendor/michelf')));

    // Both kinds of plugins in one project
    $tasks = tasks('apps/mixed');
    $check('apps/mixed: acme/qa (castor.composer.json) and acme/lint (composer.json alone), no internal task', $expect(['a:qa:cs', 'a:qa:lint', 'b:lint:run'] === $tasks), implode(', ', $tasks));

    // A project registering a plugin without castor.php, and requiring another one for its functions
    $tasks = tasks('apps/shop');
    $check('apps/shop: the tasks of acme/docker, none of acme/qa', $expect(['deploy', 'docker:down', 'docker:up'] === $tasks), implode(', ', $tasks));
    $check('apps/shop: the context of acme/docker', $expect(str_contains(castor('apps/shop', ['list'])->getOutput(), 'The context to use (docker)')));
    $check('apps/shop: the functions of a required package, not registered', $expect(str_contains(castor('apps/shop', ['deploy'])->getOutput(), '+v2')));
    $check('apps/shop: the dev tooling of acme/qa is not installed', $expect(!file_exists(__DIR__ . '/apps/shop/.castor/vendor/michelf')));

    // A project registering the same plugin twice, with its own prefix, mount and filter
    $tasks = tasks('apps/monorepo');
    $check('apps/monorepo: acme/qa twice, with a prefix and a mount each', $expect(['project-a:qa:cs', 'project-a:qa:lint', 'project-b:qa:cs'] === $tasks), implode(', ', $tasks));
    $output = castor('apps/monorepo', ['project-a:qa:cs'])->getOutput();
    $check('apps/monorepo: in project/a, the listener runs once', $expect(str_contains($output, 'runs in ' . __DIR__ . '/apps/monorepo/project/a') && 1 === substr_count($output, 'acme/qa listener')));
    $check('apps/monorepo: the internal listener does not run', $expect(!str_contains($output, 'internal listener')));
    $check('apps/monorepo: in project/b', $expect(str_contains(castor('apps/monorepo', ['project-b:qa:cs'])->getOutput(), 'runs in ' . __DIR__ . '/apps/monorepo/project/b')));
    $check('apps/monorepo: the context of acme/qa, once', $expect(str_contains(castor('apps/monorepo', ['list'])->getOutput(), 'The context to use (ci)')));

    // Filtering what a project keeps, and how it names it
    $tasks = tasks('apps/filter');
    $check('apps/filter: patterns (exclude, rename) and a callback (rename)', $expect(['check:style', 'docker:down', 'docker:start'] === $tasks), implode(', ', $tasks));
    $check('apps/filter: a renamed task still runs', $expect(str_contains(castor('apps/filter', ['check:style'])->getOutput(), 'qa:cs runs in ' . __DIR__ . '/apps/filter')));

    // The same names twice
    $process = castor('apps/conflict', ['list']);
    $conflict = !$process->isSuccessful() && str_contains(preg_replace('/\s+/', ' ', $process->getErrorOutput() . $process->getOutput()), 'The task "qa:cs" of the plugin "acme/qa" is already defined');
    $check('apps/conflict: the same plugin twice with the same names is an error', $expect($conflict));

    // A library first, like doctrine/orm, with requirements Castor bundles in another version
    foreach (['plugins/orm', 'apps/orm-user'] as $directory) {
        $process = castor($directory, ['list']);
        $refused = !$process->isSuccessful() && str_contains(preg_replace('/\s+/', ' ', $process->getErrorOutput() . $process->getOutput()), 'the packages bundled with Castor');
        $check($directory . ': the plugin cannot be installed, here or in a project: an error, not a mix', $refused ? '⚠' : '✘', 'symfony/console ^7.4 vs 8.1 bundled');
    }

    io()->table(['Scenario', '', 'Detail'], $rows);

    return $failures ? 1 : 0;
}

/**
 * Runs the Castor copy in a directory of the POC.
 *
 * @param list<string> $args
 */
function castor(string $directory, array $args): Process
{
    return run(
        ['php', __DIR__ . '/castor/bin/castor', ...$args],
        context: context()->withWorkingDirectory(__DIR__ . '/' . $directory)->withQuiet()->withAllowFailure(),
    );
}

/**
 * The tasks of a directory of the POC, without the built-in commands.
 *
 * @return list<string>
 */
function tasks(string $directory): array
{
    $process = castor($directory, ['list', '--format=json']);

    if (!$process->isSuccessful()) {
        return ['(failed: ' . trim($process->getErrorOutput() ?: $process->getOutput()) . ')'];
    }

    $names = array_column(json_decode($process->getOutput(), true, flags: \JSON_THROW_ON_ERROR)['commands'], 'name');
    $names = array_filter($names, static fn (string $name): bool => !str_starts_with($name, 'castor:') && !\in_array($name, BUILTIN_COMMANDS, true));
    sort($names);

    return array_values($names);
}
