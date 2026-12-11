<?php

namespace website;

use Castor\Attribute\AsContext;
use Castor\Attribute\AsListener;
use Castor\Attribute\AsTask;
use Castor\Context;
use Castor\Event\BeforeExecuteTaskEvent;
use Michelf\Markdown;

use function Castor\io;

// Internal: it only exists in the repository of acme/qa, and nothing loads it
// in a project registering the plugin: its castor.php is never loaded there.
// michelf/php-markdown comes from castor.composer.json, not from the
// "require" of the library.

#[AsContext(name: 'website', default: true)]
function website_context(): Context
{
    return new Context(['website' => true]);
}

#[AsTask(description: 'Internal: builds the website of acme/qa')]
function build(): void
{
    io()->write(Markdown::defaultTransform('# acme/qa'));
}

#[AsListener(BeforeExecuteTaskEvent::class)]
function internal_listener(BeforeExecuteTaskEvent $event): void
{
    io()->writeln('[acme/qa internal listener] before ' . $event->task->getName());
}
