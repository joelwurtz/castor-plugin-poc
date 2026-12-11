<?php

use function Castor\register_plugin;

\defined('CASTOR_USE_CHDIR') || \define('CASTOR_USE_CHDIR', true);

// A plugin written with a castor.composer.json (acme/qa), and one written with
// its composer.json alone (acme/lint): the project cannot tell
register_plugin('acme/qa', prefix: 'a');
register_plugin('acme/lint', prefix: 'b');
