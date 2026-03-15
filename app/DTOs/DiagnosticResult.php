<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class DiagnosticResult
{
    /**
     * @param  string[]  $steps
     */
    public function __construct(
        public string $severity,
        public string $title,
        public string $description,
        public string $suggestion,
        public array $steps,
        public ?string $docsUrl = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'severity' => $this->severity,
            'title' => $this->title,
            'description' => $this->description,
            'suggestion' => $this->suggestion,
            'steps' => $this->steps,
            'docsUrl' => $this->docsUrl,
        ];
    }
}
