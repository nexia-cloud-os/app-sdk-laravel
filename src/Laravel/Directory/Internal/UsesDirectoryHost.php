<?php

declare(strict_types=1);

namespace Nexia\Laravel\Directory\Internal;

use LogicException;
use WeakMap;

/** @internal Write-only bootstrap. Neither an SDK service nor a container lookup. */
trait UsesDirectoryHost
{
    private static ?WeakMap $directoryHosts = null;

    /** @internal */
    final public static function installDirectoryHost(DirectoryHost $host): void
    {
        $application = app();
        self::$directoryHosts ??= new WeakMap;
        if (isset(self::$directoryHosts[$application])) {
            throw new LogicException('Directory host is already installed.');
        }
        self::$directoryHosts[$application] = $host;
    }

    final protected static function directoryProjection(): ?\Illuminate\Database\Connection
    {
        $projection = self::$directoryHosts[app()]->projection ?? null;

        return $projection === null ? null : $projection();
    }

    final protected static function directoryHost(): DirectoryHost
    {
        return self::$directoryHosts[app()] ?? throw new LogicException('Directory host unavailable.');
    }
}
