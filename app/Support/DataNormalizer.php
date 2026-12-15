<?php
declare(strict_types=1);

namespace App\Support;

final class DataNormalizer
{
    /**
     * Normalise email for consistent person identification.
     */
    public function email(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * Normalise display-name whitespace.
     *
     * Preserve the original letter casing because proper names
     * can have unusual capitalisation.
     */
    public function displayName(string $name): string
    {
        $name = trim($name);

        $normalised = preg_replace(
            '/\s+/u',
            ' ',
            $name
        );

        return $normalised ?? $name;
    }

    public function courseCode(string $courseCode): string
    {
        return strtoupper(trim($courseCode));
    }

    public function role(string $role): string
    {
        return strtolower(trim($role));
    }

    public function status(string $status): string
    {
        return strtolower(trim($status));
    }
}
