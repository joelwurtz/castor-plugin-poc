<?php

namespace release;

use Castor\Attribute\AsTask;

use function Castor\io;

#[AsTask(description: 'Internal: prepares a release of acme/lint')]
function prepare(): void
{
    io()->writeln('releasing acme/lint');
}
