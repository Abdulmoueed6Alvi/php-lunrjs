<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * A value that JsonWriter writes through toJsValue(), so that empty objects
 * stay objects.
 *
 * @internal
 */
interface JsWritable
{
    public function toJsValue(): mixed;
}
