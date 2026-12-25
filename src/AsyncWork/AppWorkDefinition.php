<?php

declare(strict_types=1);

namespace Nexia\AsyncWork;

use InvalidArgumentException;
use Nexia\AsyncWork\Contracts\AppWorkHandler;
use Nexia\ResourceImport\ImportPipelineWire;

/** App-owned work identity; the handler class remains inside the selected App. */
final readonly class AppWorkDefinition
{
    /**
     * @param class-string<AppWorkHandler> $handler
     * @param list<string> $platformCallbacks Fixed SDK callback operations required while this work runs.
     */
    public function __construct(
        public string $key,
        public string $handler,
        public array $platformCallbacks = [],
        public ?string $workConflictGroup = null,
    ) {
        if (preg_match('/\A[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9_-]*)+\z/D', $key) !== 1) {
            throw new InvalidArgumentException('App work key is invalid.');
        }
        if ($workConflictGroup !== null && ! self::validConflictGroup($workConflictGroup)) {
            throw new InvalidArgumentException('App work conflict group is invalid.');
        }
        if (! class_exists($handler) || ! is_a($handler, AppWorkHandler::class, true)) {
            throw new InvalidArgumentException('App work handler must implement AppWorkHandler.');
        }
        if (! self::validPlatformCallbacks($key, $platformCallbacks)) {
            throw new InvalidArgumentException('App work platform callbacks are invalid.');
        }
    }

    public static function validPlatformCallbacks(string $key, array $callbacks): bool
    {
        $size = count($callbacks);
        if (! array_is_list($callbacks) || $size > max(20, count(ImportPipelineWire::WORK_CALLBACKS))) {
            return false;
        }
        foreach ($callbacks as $callback) {
            if (! is_string($callback) || preg_match('/\A[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+\z/D', $callback) !== 1) {
                return false;
            }
        }
        if (count(array_unique($callbacks, SORT_STRING)) !== $size) {
            return false;
        }

        return $size <= 20 || (preg_match('/\A[a-z][a-z0-9-]*\.resource_import\z/D', $key) === 1
            && $size === count(ImportPipelineWire::WORK_CALLBACKS)
            && array_diff($callbacks, ImportPipelineWire::WORK_CALLBACKS) === []);
    }

    public static function validConflictGroup(mixed $group): bool
    {
        return is_string($group) && preg_match('/\A[a-z][a-z0-9-]{0,63}\z/D', $group) === 1;
    }

    /** @return array{key: string, platform_callbacks: list<string>, conflict_group?: string} */
    public function toArray(): array
    {
        $callbacks = $this->platformCallbacks;
        sort($callbacks, SORT_STRING);

        return ['key' => $this->key, 'platform_callbacks' => $callbacks,
            ...($this->workConflictGroup === null ? [] : ['conflict_group' => $this->workConflictGroup])];
    }

    public function __wakeup(): void
    {
        if (! array_key_exists('workConflictGroup', get_object_vars($this))) {
            $this->workConflictGroup = null;
        }
    }
}
