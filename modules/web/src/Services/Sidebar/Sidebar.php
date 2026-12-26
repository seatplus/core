<?php

namespace Seatplus\Web\Services\Sidebar;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Sidebar
{
    /** @var array<string, array<int, array<string, string>>> */
    private array $categories;

    public function __construct()
    {
        $this->categories = require __DIR__.'/../../../config/package.sidebar.php';
    }

    public function add(
        string $category,
        string $name,
        string $route,
        string $icon,
        ?string $permission = null,
        ?string $characterRole = null,
    ): void {
        if ($this->hasRoute($route)) {
            $exception = new InvalidArgumentException("The sidebar already has an entry for the route [{$route}].");
            throw_unless(app()->isProduction(), $exception);
            report($exception);

            return;
        }

        $this->categories[$this->existingCategory($category) ?? $category][] = array_filter([
            'name' => $name,
            'route' => $route,
            'icon' => $icon,
            'permission' => $permission,
            'character_role' => $characterRole,
        ], fn (?string $value) => $value !== null);
    }

    /** @return array<string, array<int, array<string, string>>> */
    public function categories(): array
    {
        return $this->categories;
    }

    private function hasRoute(string $route): bool
    {
        return in_array($route, array_column(Arr::collapse($this->categories), 'route'), true);
    }

    private function existingCategory(string $category): ?string
    {
        return array_find(array_keys($this->categories), fn (string $existing) => Str::lower($existing) === Str::lower($category));
    }
}
