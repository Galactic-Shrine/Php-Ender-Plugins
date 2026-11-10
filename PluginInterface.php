<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\Plugin;

interface PluginInterface
{
    public function GetName(): string;

    /** @return list<string> Other plugins that must be enabled first. */
    public function GetDependencies(): array;

    public function Boot(PluginContext $Context): void;
    public function Shutdown(PluginContext $Context): void;
}
