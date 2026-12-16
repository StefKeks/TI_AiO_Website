<?php

declare(strict_types=1);

namespace App\Http;

use App\Draft\Exceptions\InvalidRequestException;

class HttpRequest
{
    public function __construct(
        protected readonly array $getParameters,
        protected readonly array $postParameters,
        protected readonly array $urlParameters,
    ) {
    }

    public static function fromRequest($urlParameters = []): self
    {
        // drafts are saved as json, which can't contain broken characters
        array_walk_recursive($_POST, self::rejectBrokenText(...));
        array_walk_recursive($_GET, self::rejectBrokenText(...));
        array_walk_recursive($urlParameters, self::rejectBrokenText(...));

        return new self(
            $_GET,
            $_POST,
            $urlParameters,
        );
    }

    private static function rejectBrokenText(mixed $value): void
    {
        if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidRequestException('Invalid request');
        }
    }

    public function get($key, $defaultValue = null)
    {
        if (isset($this->urlParameters[$key])) {
            return $this->urlParameters[$key];
        }
        if (isset($this->getParameters[$key])) {
            return $this->getParameters[$key];
        }
        if (isset($this->postParameters[$key])) {
            return $this->postParameters[$key];
        }

        return $defaultValue;
    }

}