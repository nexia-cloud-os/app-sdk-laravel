<?php

declare(strict_types=1);

namespace Nexia\Agent;

use InvalidArgumentException;

/** Signal metadata. Required permissions refer to existing read permissions. */
final readonly class SignalTopic
{
    /**
     * @param list<string> $permissions
     * @param list<SignalDeliveryRule> $delivery
     */
    public function __construct(
        public string $key,
        public string $titleKey,
        public string $descriptionKey,
        public array $permissions,
        public ?string $guidance = null,
        public ?SignalTopicGroup $group = null,
        public ?SignalModelSource $source = null,
        public array $delivery = [],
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

        $owner = strstr($key, '.', true);
        if (($group !== null && $owner !== false && ! str_starts_with($group->key, $owner.'.'))
            || ($source !== null && ($owner === false || ! str_starts_with($source->resourceKey, $owner.'.')))
            || ! array_is_list($delivery) || count($delivery) > 32) {
            throw new InvalidArgumentException('Invalid Signal group, source or delivery rules.');
        }
        $keys = [];
        $windows = 0;
        foreach ($delivery as $rule) {
            if (! $rule instanceof SignalDeliveryRule || isset($keys[$rule->key])
                || ($rule->query === SignalQueryMode::Anchor && ! isset($source?->dates[$rule->schedule['anchor']]))) {
                throw new InvalidArgumentException('Invalid Signal delivery rule or source date.');
            }
            $keys[$rule->key] = true;
            $windows += count($rule->schedule['offsets_days'] ?? [0]);
        }
        if ($windows > 32) {
            throw new InvalidArgumentException('Signal topic supports up to 32 delivery windows.');
        }
    }

    public static function fromArray(array $data): self
    {
        if (array_diff(array_keys($data), ['key', 'title_key', 'description_key', 'permissions', 'guidance', 'group', 'source', 'delivery']) !== []
            || ! is_string($data['key'] ?? null) || ! is_string($data['title_key'] ?? null)
            || ! is_string($data['description_key'] ?? null) || ! is_array($data['permissions'] ?? null)
            || (isset($data['guidance']) && ! is_string($data['guidance']))) {
            throw new InvalidArgumentException('Invalid Signal topic metadata.');
        }

        foreach (['group', 'source', 'delivery'] as $field) {
            if (array_key_exists($field, $data) && ! is_array($data[$field])) {
                throw new InvalidArgumentException('Invalid Signal topic metadata.');
            }
        }
        $delivery = $data['delivery'] ?? [];
        if (! array_is_list($delivery) || count($delivery) > 32) {
            throw new InvalidArgumentException('Invalid Signal delivery rules.');
        }
        $rules = [];
        foreach ($delivery as $rule) {
            if (! is_array($rule)) {
                throw new InvalidArgumentException('Invalid Signal delivery rule.');
            }
            $rules[] = SignalDeliveryRule::fromArray($rule);
        }

        return new self(
            $data['key'], $data['title_key'], $data['description_key'], $data['permissions'], $data['guidance'] ?? null,
            isset($data['group']) ? SignalTopicGroup::fromArray($data['group']) : null,
            isset($data['source']) ? SignalModelSource::fromArray($data['source']) : null,
            $rules,
        );
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title_key' => $this->titleKey,
            'description_key' => $this->descriptionKey,
            'permissions' => $this->permissions,
            'guidance' => $this->guidance,
            ...($this->group === null ? [] : ['group' => $this->group->toArray()]),
            ...($this->source === null ? [] : ['source' => $this->source->toArray()]),
            ...($this->delivery === [] ? [] : ['delivery' => array_map(
                static fn (SignalDeliveryRule $rule): array => $rule->toArray(), $this->delivery,
            )]),
        ];
    }
}
