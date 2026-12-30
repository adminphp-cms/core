<?php

namespace AdminPhp\Actions;

/**
 * The width and height of an image as it shows. Phones store a portrait photo lying on its side,
 * with an Exif orientation telling to turn it: its two dimensions are then the other way round.
 */
class ReadImageDimensions
{
    /**
     * Exif orientations turning the image by a quarter.
     */
    protected const SIDEWAYS_ORIENTATIONS = [5, 6, 7, 8];

    /**
     * @return array{0: int|null, 1: int|null} Nulls when the file is not an image.
     */
    public function handle(string $path): array
    {
        $size = @getimagesize($path);

        if ($size === false) {
            return [null, null];
        }

        [$width, $height] = $size;

        return $this->isSideways($path, $size[2]) ? [$height, $width] : [$width, $height];
    }

    protected function isSideways(string $path, int $imageType): bool
    {
        if ($imageType !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return false;
        }

        $exif = @exif_read_data($path);

        return is_array($exif) && in_array((int) ($exif['Orientation'] ?? 1), self::SIDEWAYS_ORIENTATIONS, true);
    }
}
