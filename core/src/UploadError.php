<?php

declare(strict_types=1);

namespace Core;

/** A problem with an uploaded file whose message is safe to show to the admin user. */
final class UploadError extends \RuntimeException
{
}
