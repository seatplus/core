<?php

namespace App\Upgrade;

final readonly class ReleaseVersion
{
    private function __construct(
        public string $name,
        public bool $isRelease,
    ) {}

    public static function parse(string $version): self
    {
        $name = preg_replace('/^v(?=\d)/', '', $version) ?? $version;

        return new self($name, preg_match('/^\d+\.\d+\.\d+(-(alpha|beta|rc)\.\d+)?$/', $name) === 1);
    }

    public function isOlderThan(self $other): bool
    {
        return version_compare($this->name, $other->name, '<');
    }

    public function major(): int
    {
        return (int) $this->name;
    }
}
