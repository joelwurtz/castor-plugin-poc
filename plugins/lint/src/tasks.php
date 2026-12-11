<?php

namespace lint;

use Castor\Attribute\AsTask;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;

use function Castor\context;
use function Castor\io;

#[AsTask(description: 'Lints the files')]
function run(): void
{
    io()->writeln('lint:run runs in ' . context()->workingDirectory);
    io()->write(new Differ(new UnifiedDiffOutputBuilder("--- before\n+++ after\n"))->diff("a\n", "b\n"));
}
