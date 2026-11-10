<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\Plugin;

use GalacticShrine\Ender\DependencyInjection\Container;
use GalacticShrine\Ender\EventDispatcher\EventDispatcher;
use GalacticShrine\Ender\Plugin\Exception\PluginException;
use Throwable;

/** Registered plugins are trusted application code, never remotely executed packages. */
final class PluginManager
{
    /** @var array<string, PluginInterface> */
    private array $Registered = [];
    /** @var array<string, PluginContext> */
    private array $Enabled = [];
    /** @var array<string, bool> */
    private array $Enabling = [];

    public function __construct(
        private readonly Container $Services,
        private readonly EventDispatcher $Events,
    ) {}

    public function Register(PluginInterface $Plugin): void
    {
        $Name = $Plugin->GetName();
        if (!preg_match('/\A[a-z][a-z0-9_.-]*(?:\/[a-z][a-z0-9_.-]*)?\z/D', $Name)) {
            throw new PluginException('Invalid plugin identifier.');
        }
        if (isset($this->Registered[$Name])) { throw new PluginException('Duplicate plugin: ' . $Name); }
        if (count($Plugin->GetDependencies()) !== count(array_unique($Plugin->GetDependencies()))) {
            throw new PluginException('Duplicate plugin dependency: ' . $Name);
        }
        $this->Registered[$Name] = $Plugin;
    }

    /** @return list<string> */
    public function Registered(): array { return array_keys($this->Registered); }
    /** @return list<string> */
    public function Enabled(): array { return array_keys($this->Enabled); }
    public function IsEnabled(string $Name): bool { return isset($this->Enabled[$Name]); }

    public function Enable(string $Name): void
    {
        $NewlyEnabled = [];
        try {
            $this->EnableRecursive($Name, $NewlyEnabled);
        } catch (Throwable $Error) {
            foreach (array_reverse($NewlyEnabled) as $EnabledName) {
                try { $this->DisableInternal($EnabledName); }
                catch (Throwable) { /* Preserve the primary boot failure. */ }
            }
            throw $Error;
        }
    }

    /** @param list<string> $NewlyEnabled */
    private function EnableRecursive(string $Name, array &$NewlyEnabled): void
    {
        if ($this->IsEnabled($Name)) { return; }
        $Plugin = $this->Registered[$Name] ?? throw new PluginException('Unknown plugin: ' . $Name);
        if (isset($this->Enabling[$Name])) { throw new PluginException('Circular plugin dependency: ' . $Name); }
        $this->Enabling[$Name] = true;
        try {
            foreach ($Plugin->GetDependencies() as $Dependency) {
                $this->EnableRecursive($Dependency, $NewlyEnabled);
            }
            $Context = new PluginContext($this->Services, $this->Events);
            try { $Plugin->Boot($Context); }
            catch (Throwable $Error) {
                $Context->Detach();
                throw new PluginException('Plugin failed to boot: ' . $Name, previous: $Error);
            }
            $this->Enabled[$Name] = $Context;
            $NewlyEnabled[] = $Name;
        } finally { unset($this->Enabling[$Name]); }
    }

    public function Disable(string $Name): void
    {
        if (!$this->IsEnabled($Name)) { return; }
        foreach ($this->Enabled as $OtherName => $_) {
            if ($OtherName !== $Name && in_array($Name, $this->Registered[$OtherName]->GetDependencies(), true)) {
                throw new PluginException('Cannot disable plugin required by: ' . $OtherName);
            }
        }
        $this->DisableInternal($Name);
    }

    private function DisableInternal(string $Name): void
    {
        $Context = $this->Enabled[$Name] ?? null;
        if ($Context === null) { return; }
        try { $this->Registered[$Name]->Shutdown($Context); }
        finally { $Context->Detach(); unset($this->Enabled[$Name]); }
    }

    public function DisableAll(): void
    {
        // Reverse boot order to stop dependents before their dependencies.
        $FirstError = null;
        foreach (array_reverse(array_keys($this->Enabled)) as $Name) {
            try { $this->DisableInternal($Name); }
            catch (Throwable $Error) { $FirstError ??= $Error; }
        }
        if ($FirstError !== null) { throw new PluginException('Some plugins failed to stop.', previous: $FirstError); }
    }
}
