<?php

namespace Castor\Import;

use Castor\Attribute\AsTask;
use Castor\Descriptor\TaskDescriptor;
use Castor\Import\Exception\ImportError;

/**
 * POC: what a project keeps of the tasks of a plugin, and how it names them.
 *
 * Either a list of patterns, matched on the full name of the task ("qa:cs"):
 *
 *   ['qa:*' => true, 'qa:lint' => false, 'qa:cs' => 'check:style']
 *
 * - true keeps the task, false excludes it, a string renames it ("*" in the
 *   pattern stands for the rest of the name, and what is before it is replaced);
 * - the last pattern matching a task wins;
 * - a task matching no pattern is kept when there are only excluding patterns,
 *   and excluded as soon as one pattern includes tasks;
 *
 * or a callback, which receives the AsTask of each task and returns it,
 * modified or not, true to keep it, or false to exclude it.
 *
 * @internal
 */
final class TaskFilter
{
    /**
     * @param list<TaskDescriptor> $descriptors
     *
     * @return list<TaskDescriptor>
     */
    public static function apply(mixed $filter, array $descriptors, string $package): array
    {
        if (null === $filter) {
            return $descriptors;
        }

        $kept = [];

        foreach ($descriptors as $descriptor) {
            $task = $descriptor->taskAttribute;

            $result = \is_array($filter)
                ? self::applyPatterns($filter, $task, $package)
                : $filter($task);

            if (false === $result || null === $result) {
                continue;
            }

            if ($result instanceof AsTask && $result !== $task) {
                throw new ImportError(\sprintf('The task filter of the plugin "%s" must modify the task it receives, not return another one.', $package));
            }

            $kept[] = $descriptor;
        }

        return $kept;
    }

    /**
     * @param array<string, bool|string> $patterns
     */
    private static function applyPatterns(array $patterns, AsTask $task, string $package): bool
    {
        $name = $task->namespace ? $task->namespace . ':' . $task->name : $task->name;
        $included = false;
        $verdict = null;

        foreach ($patterns as $pattern => $value) {
            if (!\is_bool($value) && !\is_string($value)) {
                throw new \InvalidArgumentException(\sprintf('The task filter of the plugin "%s" must map patterns to true, false or a new name, "%s" is not.', $package, get_debug_type($value)));
            }

            $included = $included || false !== $value;

            if (fnmatch((string) $pattern, $name)) {
                $verdict = [$pattern, $value];
            }
        }

        if (null === $verdict) {
            // Only excluding patterns: everything else is kept
            return !$included;
        }

        [$pattern, $value] = $verdict;

        if (\is_string($value)) {
            $prefix = rtrim(strstr((string) $pattern, '*', true) ?: '', ':');
            $newName = '' === $prefix || $prefix === $pattern
                ? $value
                : $value . substr($name, \strlen($prefix));

            if (false !== $position = strrpos($newName, ':')) {
                $task->namespace = substr($newName, 0, $position);
                $task->name = substr($newName, $position + 1);
            } else {
                $task->namespace = '';
                $task->name = $newName;
            }

            return true;
        }

        return $value;
    }
}
