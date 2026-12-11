<?php

use function Castor\register_plugin;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

// The same plugin once per application of the monorepo, each time with its own
// prefix, mount and filter. The listeners and the contexts are registered once.
register_plugin('acme/qa', prefix: 'project-a', mount: 'project/a');
register_plugin('acme/qa', prefix: 'project-b', mount: 'project/b', task_filter: ['qa:lint' => false]);
