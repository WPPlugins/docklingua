<?php

declare(strict_types=1);

namespace DockLingua\Support;

use Closure;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;

defined('ABSPATH') || exit;

/**
 * Shares one instance per class and resolves constructor dependencies by type.
 */
final class Container
{
    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<string, Closure(self): object> */
    private array $factories = [];

    /**
     * @param Closure(self): object $factory
     */
    public function bind(string $id, Closure $factory): void
    {
        $this->factories[$id] = $factory;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        return $this->instances[$id] ??= isset($this->factories[$id]) ? ($this->factories[$id])($this) : $this->build($id);
    }

    private function build(string $class): object
    {
        $reflection = new ReflectionClass($class);

        if (!$reflection->isInstantiable()) {
            throw new LogicException(esc_html("No binding for {$class}."));
        }

        $arguments = [];

        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $this->get($type->getName());
                continue;
            }

            if (!$parameter->isDefaultValueAvailable()) {
                throw new LogicException(esc_html("Cannot resolve \${$parameter->getName()} of {$class}."));
            }

            $arguments[] = $parameter->getDefaultValue();
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
