<?php

namespace orm;

use Acme\Orm\Command\ValidateSchemaCommand;
use Castor\Attribute\AsTask;
use Symfony\Component\Console\Input\ArrayInput;

use function Castor\output;

#[AsTask(description: 'Validates the schema with the CLI of the library')]
function validate_schema(): int
{
    return new ValidateSchemaCommand()->run(new ArrayInput([]), output());
}
