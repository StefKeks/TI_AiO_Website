<?php

declare(strict_types=1);

namespace App\Http;

/**
 * For request handlers that load a draft, change it and save it again. They have to wait for each other:
 * if two people claim their name at the same time, the second one would otherwise undo what the first one did.
 */
interface ChangesDrafts
{
}