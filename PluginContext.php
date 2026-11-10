<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\Plugin;

use GalacticShrine\Ender\DependencyInjection\Container;
use GalacticShrine\Ender\EventDispatcher\EventDispatcher;

/** Plugin-owned subscriptions can be removed on shutdown, even if plugin code throws. */
final class PluginContext
{
    /** @var list<string> */
    private array $ListenerIds = [];
    /** @var list<string> */
    private array $ServiceIds = [];

    public function __construct(
        private readonly Container $Services,
        private readonly EventDispatcher $Events,
    ) {}

    public function GetService(string $Id): mixed { return $this->Services->Get($Id); }
    public function Events(): EventDispatcher { return $this->Events; }

    /** Published services are removed automatically when this plugin is disabled. */
    public function PublishService(string $Id, mixed $Service): void
    {
        if ($this->Services->Has($Id)) {
            throw new \LogicException('Service already exists: ' . $Id);
        }
        $this->Services->Set($Id, $Service);
        $this->ServiceIds[] = $Id;
    }

    public function Listen(string $Type, callable $Callback, int $Priority = 0): string
    {
        $Id = $this->Events->AddListener($Type, $Callback, $Priority);
        $this->ListenerIds[] = $Id;
        return $Id;
    }

    public function Detach(): void
    {
        foreach ($this->ListenerIds as $Id) { $this->Events->RemoveListener($Id); }
        $this->ListenerIds = [];
        foreach ($this->ServiceIds as $Id) { $this->Services->Remove($Id); }
        $this->ServiceIds = [];
    }
}
