<?php

namespace CoreBank\Master\Core;

final class BankConfig
{
    private function __construct(
        private readonly array $data,
        private readonly string $path,
    ) {}

    public static function load(string $path): self
    {
        return new self(require $path, $path);
    }

    public function code(): string
    {
        return $this->data['code'];
    }

    public function name(): string
    {
        return $this->data['name'];
    }

    public function timezone(): string
    {
        return $this->data['timezone'];
    }

    public function dbConnection(): array
    {
        return $this->data['db'];
    }

    public function theme(): array
    {
        return $this->data['theme'];
    }

    public function overridesPath(): string
    {
        return $this->data['overrides_path'] ?? dirname($this->path).'/overrides';
    }
}
