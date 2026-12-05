<?php

declare(strict_types=1);

namespace Nexia\Agent;

use InvalidArgumentException;

final readonly class SignalTopicGroup
{
    public function __construct(public string $key, public string $titleKey)
    {
        if (strlen($key) > 160 || ! preg_match('/\A[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+\z/D', $key)
            || ! preg_match('/\A[A-Za-z0-9_.-]{1,191}\z/D', $titleKey)) {
            throw new InvalidArgumentException('Invalid Signal topic group.');
        }
    }

    public static function fromArray(array $data): self
    {
        if (count($data) !== 2 || ! is_string($data['key'] ?? null) || ! is_string($data['title_key'] ?? null)) {
            throw new InvalidArgumentException('Invalid Signal topic group.');
        }

        return new self($data['key'], $data['title_key']);
    }

    /** @return array{key: string, title_key: string} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'title_key' => $this->titleKey];
    }
}
