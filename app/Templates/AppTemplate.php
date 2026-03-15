<?php

declare(strict_types=1);

namespace App\Templates;

abstract class AppTemplate
{
    abstract public function slug(): string;

    abstract public function name(): string;

    abstract public function siteType(): string;

    abstract public function description(): string;

    abstract public function version(): string;

    /**
     * @return string[]
     */
    abstract public function requirements(): array;

    abstract public function icon(): string;

    public function sourceType(): string
    {
        return 'repo';
    }

    public function sourceUrl(): ?string
    {
        return null;
    }

    /**
     * @return string[]
     */
    public function linkedDirs(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug(),
            'name' => $this->name(),
            'description' => $this->description(),
            'version' => $this->version(),
            'siteType' => $this->siteType(),
            'requirements' => $this->requirements(),
            'icon' => $this->icon(),
            'sourceType' => $this->sourceType(),
            'sourceUrl' => $this->sourceUrl(),
            'linkedDirs' => $this->linkedDirs(),
        ];
    }
}
