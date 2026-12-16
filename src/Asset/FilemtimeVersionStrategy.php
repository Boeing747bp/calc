<?php

namespace App\Asset;

use Symfony\Component\Asset\VersionStrategy\VersionStrategyInterface;

/**
 * Appends the file modification time to asset URLs, so browsers pick up a
 * new calculator.js right after deployment without a manual version bump.
 */
final class FilemtimeVersionStrategy implements VersionStrategyInterface
{
    public function __construct(private readonly string $publicDir)
    {
    }

    public function getVersion(string $path): string
    {
        $file = rtrim($this->publicDir, '/').'/'.ltrim($path, '/');

        return is_file($file) ? (string) filemtime($file) : '';
    }

    public function applyVersion(string $path): string
    {
        $version = $this->getVersion($path);
        if ($version === '') {
            return $path;
        }

        return $path.(str_contains($path, '?') ? '&' : '?').'v='.$version;
    }
}
