<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Maps a trusted form definition to a trusted domain CRUD adapter. */
final class DashboardFormActionRegistry
{
    /** @var array<string,DashboardFormActionHandlerInterface> */
    private array $handlers = [];

    public function register(string $product, string $formId, DashboardFormActionHandlerInterface $handler): void
    {
        if (preg_match('/^[a-z][a-z0-9-]{1,48}$/', $product) !== 1
            || preg_match('/^[a-z][a-z0-9_-]{1,48}$/', $formId) !== 1) {
            throw new \InvalidArgumentException('Form action registry key is invalid.');
        }
        $key = $product . ':' . $formId;
        if (isset($this->handlers[$key])) throw new \LogicException('Form action handler is already registered.');
        $this->handlers[$key] = $handler;
    }

    public function get(string $product, string $formId): DashboardFormActionHandlerInterface
    {
        $handler = $this->handlers[$product . ':' . $formId] ?? null;
        if (!$handler instanceof DashboardFormActionHandlerInterface) {
            throw new \OutOfBoundsException('No domain action handler is registered for this form.');
        }
        return $handler;
    }
}
