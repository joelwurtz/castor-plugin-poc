<?php

use function Castor\import;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

// The tooling of the repository of acme/lint, which a project registering the
// plugin never loads. There is no castor.composer.json: Castor reads the
// composer.json of the plugin instead, and its tasks are the ones of its
// autoload, so there is nothing to register.
import(__DIR__ . '/.castor');
