<?php

use Castor\Attribute\AsTask;

use function Castor\register_plugin;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

// Patterns: the last one matching a task wins. Here, only qa:cs is kept, as check:style
register_plugin('acme/qa', task_filter: ['qa:*' => true, 'qa:lint' => false, 'qa:cs' => 'check:style']);

// A callback: it receives each task, and may modify it or exclude it (false)
register_plugin('acme/docker', task_filter: function (AsTask $task) {
    if ('up' === $task->name) {
        $task->name = 'start';
    }

    return $task;
});
