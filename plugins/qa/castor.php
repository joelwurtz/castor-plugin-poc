<?php

use function Castor\import;
use function Castor\register_plugin;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

// The tooling of the repository of acme/qa, which a project registering the
// plugin never loads: its internal tasks...
import(__DIR__ . '/.castor');

// ...the tasks of the plugin itself, like any project would get them (the
// library requires itself in castor.composer.json)...
register_plugin('acme/qa');

// ...and the plugin it uses to work on itself, which its users do not need
register_plugin('acme/docker');
