<?php

namespace docker;

use Castor\Attribute\AsContext;
use Castor\Attribute\AsTask;
use Castor\Context;

use function Acme\Docker\compose;
use function Castor\context;
use function Castor\io;

// Plain attributes: what a plugin autoloads is what it exposes. A project
// registering it chooses what it keeps, and how it names it.

#[AsContext(name: 'docker')]
function docker_context(): Context
{
    return new Context(['docker' => true]);
}

#[AsTask(description: 'Starts the stack')]
function up(): void
{
    io()->writeln(compose('up', '-d') . ' in ' . context()->workingDirectory);
}

#[AsTask(description: 'Stops the stack')]
function down(): void
{
    io()->writeln(compose('down') . ' in ' . context()->workingDirectory);
}
