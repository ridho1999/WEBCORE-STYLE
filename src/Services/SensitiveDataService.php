<?php

namespace CoreBank\Master\Services;

class SensitiveDataService
{
    public function encrypt(string $plain): string
    {
        return encrypt($plain);
    }

    public function decrypt(string $cipher): string
    {
        return decrypt($cipher);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, string>  $sensitiveKeys
     * @return array<string, mixed>
     */
    public function mask(array $attributes, array $sensitiveKeys): array
    {
        foreach ($sensitiveKeys as $key) {
            if (array_key_exists($key, $attributes)) {
                $attributes[$key] = '********';
            }
        }

        return $attributes;
    }
}
