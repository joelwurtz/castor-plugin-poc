<?php

namespace qa;

use Castor\Attribute\AsContext;
use Castor\Attribute\AsListener;
use Castor\Attribute\AsTask;
use Castor\Context;
use Castor\Event\BeforeExecuteTaskEvent;

use function Acme\Qa\diff;
use function Castor\context;
use function Castor\io;

#[AsContext(name: 'ci')]
function ci_context(): Context
{
    return new Context(['ci' => true]);
}

#[AsTask(description: 'Checks the coding style')]
function cs(): void
{
    io()->writeln('qa:cs runs in ' . context()->workingDirectory);
    io()->write(diff("foo\n", "bar\n"));
}

#[AsTask(description: 'Lints the files')]
function lint(): void
{
    io()->writeln('qa:lint runs in ' . context()->workingDirectory);
}

#[AsListener(BeforeExecuteTaskEvent::class)]
function announce(BeforeExecuteTaskEvent $event): void
{
    io()->writeln('[acme/qa listener] before ' . $event->task->getName());
}
