<?php

use function Castor\register_plugin;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

// The library is not a castor-plugin, so Castor does not require it by itself
// (castor.composer.json does), and its tasks are registered like in a project
register_plugin('acme/orm');
