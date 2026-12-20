<?php

declare(strict_types=1);

namespace Lunrjs;

/** Raised for errors lunr.js raises, such as loading an index that uses an unregistered function. */
class LunrException extends \RuntimeException
{
}
