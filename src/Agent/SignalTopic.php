<?php

declare(strict_types=1);

namespace Nexia\Agent;

use InvalidArgumentException;

/** Metadata for a daily Signal subscription. Required permissions are existing read permissions. */
final readonly class SignalTopic
{
    /** @param list<string> $permissions */
    public function __construct(
        public string $key,
        public string $titleKey,
        public string $descriptionKey,
        public array $permissions,
        public ?string $guidance = null,
    ) {
        if (strlen($key) > 191 || ! preg_match('/\A[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_]*)*\z/D', $key)) {
            throw new InvalidArgumentException('Invalid Signal topic key.');
        }
        foreach ([$titleKey, $descriptionKey] as $label) {
            if (! preg_match('/\A[A-Za-z0-9_.-]{1,191}\z/D', $label)) {
                throw new InvalidArgumentException('Signal labels must be translation keys.');
            }
        }
        if (! array_is_list($permissions) || count($permissions) > 100) {
            throw new InvalidArgumentException('Signal permissions must be a list.');
        }
        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! preg_match('/\A[a-z][a-z0-9_.-]{0,185}\.read\z/D', $permission)) {
                throw new InvalidArgumentException('Signal requires an existing read permission.');
            }
        }
        if (count(array_unique($permissions)) !== count($permissions)
            || ($guidance !== null && (trim($guidance) === '' || strlen($guidance) > 1000))) {
            throw new InvalidArgumentException('Invalid Signal permissions or guidance.');
        }
    }

    public static function fromArray(array $data): self
    {
        if (array_diff(array_keys($data), ['key', 'title_key', 'description_key', 'permissions', 'guidance']) !== []
            || ! is_string($data['key'] ?? null) || ! is_string($data['title_key'] ?? null)
            || ! is_string($data['description_key'] ?? null) || ! is_array($data['permissions'] ?? null)
            || (isset($data['guidance']) && ! is_string($data['guidance']))) {
            throw new InvalidArgumentException('Invalid Signal topic metadata.');
        }

        return new self($data['key'], $data['title_key'], $data['description_key'], $data['permissions'], $data['guidance'] ?? null);
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title_key' => $this->titleKey,
            'description_key' => $this->descriptionKey,
            'permissions' => $this->permissions,
            'guidance' => $this->guidance,
        ];
    }
}
