<?php

declare(strict_types=1);

namespace App\Service\Validation;

use const PHP_INT_MAX;

use function count;
use function ord;
use function strlen;

final class PerceptualHashService implements PerceptualHashServiceInterface
{
    private const int HASH_SIZE = 16;

    /**
     * Generate a perceptual hash from image bytes using average hash (aHash) algorithm.
     */
    public function generateFromBytes(string $imageBytes): ?string
    {
        $image = @imagecreatefromstring($imageBytes);

        if ($image === false) {
            return null;
        }

        $originalWidth  = imagesx($image);
        $originalHeight = imagesy($image);

        $resized = imagecreatetruecolor(self::HASH_SIZE, self::HASH_SIZE);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, self::HASH_SIZE, self::HASH_SIZE, $originalWidth, $originalHeight);

        $grayscale = imagecreatetruecolor(self::HASH_SIZE, self::HASH_SIZE);

        for ($y = 0; $y < self::HASH_SIZE; ++$y) {
            for ($x = 0; $x < self::HASH_SIZE; ++$x) {
                $rgb       = imagecolorat($resized, $x, $y);
                $r         = ($rgb >> 16) & 0xFF;
                $g         = ($rgb >> 8) & 0xFF;
                $b         = $rgb & 0xFF;
                $gray      = (int)(0.299 * $r + 0.587 * $g + 0.114 * $b);
                $grayColor = imagecolorallocate($grayscale, $gray, $gray, $gray);
                imagesetpixel($grayscale, $x, $y, $grayColor);
            }
        }

        $pixels = [];

        for ($y = 0; $y < self::HASH_SIZE; ++$y) {
            for ($x = 0; $x < self::HASH_SIZE; ++$x) {
                $rgb      = imagecolorat($grayscale, $x, $y);
                $pixels[] = $rgb & 0xFF;
            }
        }

        $average = (int)(array_sum($pixels) / count($pixels));

        $hash = '';

        foreach ($pixels as $pixel) {
            $hash .= ($pixel >= $average) ? '1' : '0';
        }

        imagedestroy($image);
        imagedestroy($resized);
        imagedestroy($grayscale);

        return bin2hex($hash);
    }

    /**
     * Generate a perceptual hash from a file path.
     */
    public function generateFromFile(string $filePath): ?string
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            return null;
        }

        $imageBytes = file_get_contents($filePath);

        if ($imageBytes === false) {
            return null;
        }

        return $this->generateFromBytes($imageBytes);
    }

    /**
     * Calculate Hamming distance between two hex-encoded perceptual hashes.
     */
    public function hammingDistance(string $hash1, string $hash2): int
    {
        $bin1 = @hex2bin($hash1);
        $bin2 = @hex2bin($hash2);

        if ($bin1 === false || $bin2 === false) {
            return PHP_INT_MAX;
        }

        $length   = min(strlen($bin1), strlen($bin2));
        $distance = 0;

        for ($i = 0; $i < $length; ++$i) {
            $xor = ord($bin1[$i]) ^ ord($bin2[$i]);
            $distance += $this->popCount($xor);
        }

        return $distance;
    }

    /**
     * Check if two hashes represent the same or very similar images.
     * A distance of 8 or less is considered a match.
     */
    public function isDuplicate(string $hash1, string $hash2, int $threshold = 8): bool
    {
        return $this->hammingDistance($hash1, $hash2) <= $threshold;
    }

    private function popCount(int $byte): int
    {
        $count = 0;

        while ($byte) {
            $count += $byte & 1;
            $byte >>= 1;
        }

        return $count;
    }
}
