<?php

namespace App\Support;

use App\Exceptions\EmiratesIdException;
use App\Services\PdfUnlock;
use GdImage;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Emirates ID downloads from the authority are JPEG pages inside a PDF, with no text layer.
 * smalot/pdfparser extracts those images. The back of the card carries a TD1 machine-readable
 * zone in OCR-B, which is matched here with GD. No external process is used.
 */
class EmiratesIdScan
{
    private const UNREADABLE = 'تعذّر قراءة ملف الهوية. تأكد أن الملف هو الهوية الإماراتية.';

    /**
     * @return array{name: string, national_id: string, nationality: string, expiry: string}
     */
    public function extract(string $binary): array
    {
        if ($binary === '') {
            throw new EmiratesIdException(self::UNREADABLE);
        }

        if (str_starts_with($binary, '%PDF')) {
            return $this->fromPdf($binary);
        }

        $image = @imagecreatefromstring($binary);
        if ($image === false) {
            throw new EmiratesIdException(self::UNREADABLE);
        }

        try {
            return $this->fromImage($image) ?? throw new EmiratesIdException(self::UNREADABLE);
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * @return array{name: string, national_id: string, nationality: string, expiry: string}
     */
    private function fromPdf(string $binary): array
    {
        try {
            $binary = (new PdfUnlock)->unlock($binary);
            $config = new Config;
            $config->setIgnoreEncryption(true);
            $pdf = (new Parser([], $config))->parseContent($binary);
            $text = $pdf->getText();
        } catch (Throwable) {
            throw new EmiratesIdException(self::UNREADABLE);
        }

        $fromText = $this->fromText($text);
        if ($fromText !== null) {
            return $fromText;
        }

        $seen = [];
        foreach ($pdf->getPages() as $page) {
            foreach ($page->getXObjects() as $object) {
                try {
                    $content = $object->getContent();
                } catch (Throwable) {
                    continue;
                }
                if (! is_string($content) || $content === '') {
                    continue;
                }
                $hash = md5($content);
                if (isset($seen[$hash])) {
                    continue;
                }
                $seen[$hash] = true;
                if (! str_starts_with($content, "\xFF\xD8") && ! str_starts_with($content, "\x89PNG")) {
                    continue;
                }
                $image = @imagecreatefromstring($content);
                if ($image === false) {
                    continue;
                }
                try {
                    $card = $this->fromImage($image);
                } finally {
                    imagedestroy($image);
                }
                if ($card !== null) {
                    return $card;
                }
            }
        }

        throw new EmiratesIdException(self::UNREADABLE);
    }

    /**
     * @return array{name: string, national_id: string, nationality: string, expiry: string}|null
     */
    private function fromText(string $text): ?array
    {
        if (preg_match_all('/[A-Z0-9<]{30}/', $text, $matches) < 3) {
            return null;
        }

        $lines = $matches[0];
        $count = count($lines);
        for ($i = 0; $i <= $count - 3; $i++) {
            $card = EmiratesId::fromMachineLines($lines[$i], $lines[$i + 1], $lines[$i + 2]);
            if ($card !== null) {
                return $card;
            }
        }

        return null;
    }

    /**
     * @return array{name: string, national_id: string, nationality: string, expiry: string}|null
     */
    private function fromImage(GdImage $image): ?array
    {
        $candidates = [];
        foreach ($this->bands($image) as $band) {
            $runs = $this->blobs($image, $band[0], $band[1]);
            if (count($runs) === 30) {
                $candidates[] = [$band, $runs];
            }
        }

        $count = count($candidates);
        for ($i = 0; $i <= $count - 3; $i++) {
            $gap = $candidates[$i + 1][0][0] - $candidates[$i][0][1];
            $nextGap = $candidates[$i + 2][0][0] - $candidates[$i + 1][0][1];
            if ($gap > 80 || $nextGap > 80) {
                continue;
            }

            $lines = [];
            for ($k = 0; $k < 3; $k++) {
                [$band, $runs] = $candidates[$i + $k];
                $lines[] = $this->recognize($image, $band[0], $band[1], $runs);
            }

            $card = EmiratesId::fromMachineLines($lines[0], $lines[1], $lines[2]);
            if ($card !== null) {
                return $card;
            }
        }

        return null;
    }

    /**
     * @return array<int, array{0: int, 1: int}>
     */
    private function bands(GdImage $image): array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $rows = [];
        $left = (int) ($width * 0.08);
        $right = (int) ($width * 0.92);
        for ($y = 0; $y < $height; $y++) {
            $dark = 0;
            for ($x = $left; $x < $right; $x += 2) {
                if ($this->luminance($image, $x, $y) < 90) {
                    $dark++;
                }
            }
            $rows[$y] = $dark;
        }

        $threshold = max(20, (int) (max($rows ?: [1]) * 0.35));
        $bands = [];
        $open = false;
        $start = 0;
        foreach ($rows as $y => $dark) {
            if ($dark >= $threshold && ! $open) {
                $open = true;
                $start = $y;
            } elseif ($dark < $threshold && $open) {
                $open = false;
                if ($y - $start >= 8) {
                    $bands[] = [$start, $y - 1];
                }
            }
        }
        if ($open && $height - $start >= 8) {
            $bands[] = [$start, $height - 1];
        }

        return $bands;
    }

    /**
     * @return array<int, array{0: int, 1: int}>
     */
    private function blobs(GdImage $image, int $top, int $bottom): array
    {
        $width = imagesx($image);
        $ink = [];
        for ($x = 0; $x < $width; $x++) {
            $dark = 0;
            for ($y = $top; $y <= $bottom; $y++) {
                if ($this->luminance($image, $x, $y) < 120) {
                    $dark++;
                }
            }
            $ink[$x] = $dark > 1;
        }
        for ($x = 1; $x < $width - 1; $x++) {
            if (! $ink[$x] && $ink[$x - 1] && $ink[$x + 1]) {
                $ink[$x] = true;
            }
        }

        $runs = [];
        $open = false;
        $start = 0;
        for ($x = 0; $x < $width; $x++) {
            if ($ink[$x] && ! $open) {
                $open = true;
                $start = $x;
            } elseif (! $ink[$x] && $open) {
                $open = false;
                if ($x - $start > 2) {
                    $runs[] = [$start, $x - 1];
                }
            }
        }
        if ($open && $width - $start > 2) {
            $runs[] = [$start, $width - 1];
        }

        return $runs;
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $runs
     */
    private function recognize(GdImage $image, int $top, int $bottom, array $runs): string
    {
        $templates = $this->templates();
        $text = '';
        foreach ($runs as $run) {
            $bits = $this->bits($image, $run[0], $top, $run[1], $bottom, 120);
            $text .= $this->nearest($bits, $templates);
        }

        return $text;
    }

    /**
     * @return list<array{0: string, 1: array<int, int>}>
     */
    private function templates(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $font = resource_path('fonts/OCR-B.ttf');
        if (! is_file($font) || ! function_exists('imagettftext')) {
            throw new EmiratesIdException(self::UNREADABLE);
        }

        $cache = [];
        $alphabet = array_merge(range('0', '9'), range('A', 'Z'), ['<']);
        foreach ($alphabet as $char) {
            $canvas = imagecreatetruecolor(360, 360);
            $white = imagecolorallocate($canvas, 255, 255, 255);
            $black = imagecolorallocate($canvas, 0, 0, 0);
            imagefilledrectangle($canvas, 0, 0, 359, 359, $white);
            imagettftext($canvas, 160, 0, 30, 250, $black, $font, $char);
            $cache[] = [$char, $this->bits($canvas, 0, 0, 359, 359, 180)];
            imagedestroy($canvas);
        }

        return $cache;
    }

    /**
     * @param  list<array{0: string, 1: array<int, int>}>  $templates
     * @param  array<int, int>  $glyph
     */
    private function nearest(array $glyph, array $templates): string
    {
        $ink = array_sum($glyph);
        if ($ink < 8) {
            return '<';
        }

        $best = '<';
        $bestScore = -1.0;
        foreach ($templates as [$char, $template]) {
            $overlap = 0;
            $templateInk = 0;
            foreach ($glyph as $index => $bit) {
                $overlap += $bit & $template[$index];
                $templateInk += $template[$index];
            }
            $union = $ink + $templateInk - $overlap;
            $score = $union > 0 ? $overlap / $union : 0;
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $char;
            }
        }

        return $best;
    }

    /**
     * @return array<int, int>
     */
    private function bits(GdImage $image, int $left, int $top, int $right, int $bottom, int $threshold): array
    {
        $minX = $right;
        $minY = $bottom;
        $maxX = $left;
        $maxY = $top;
        $any = false;
        for ($y = $top; $y <= $bottom; $y++) {
            for ($x = $left; $x <= $right; $x++) {
                if ($this->luminance($image, $x, $y) < $threshold) {
                    $any = true;
                    $minX = min($minX, $x);
                    $minY = min($minY, $y);
                    $maxX = max($maxX, $x);
                    $maxY = max($maxY, $y);
                }
            }
        }

        $gridW = 32;
        $gridH = 40;
        $bits = array_fill(0, $gridW * $gridH, 0);
        if (! $any) {
            return $bits;
        }

        $sourceW = $maxX - $minX + 1;
        $sourceH = $maxY - $minY + 1;
        $scale = min(($gridW - 4) / $sourceW, ($gridH - 4) / $sourceH);
        $drawW = max(1, (int) round($sourceW * $scale));
        $drawH = max(1, (int) round($sourceH * $scale));
        $offsetX = (int) (($gridW - $drawW) / 2);
        $offsetY = (int) (($gridH - $drawH) / 2);
        for ($y = 0; $y < $drawH; $y++) {
            $sourceY = $minY + min($sourceH - 1, (int) (($y + 0.5) * $sourceH / $drawH));
            for ($x = 0; $x < $drawW; $x++) {
                $sourceX = $minX + min($sourceW - 1, (int) (($x + 0.5) * $sourceW / $drawW));
                if ($this->luminance($image, $sourceX, $sourceY) < $threshold) {
                    $bits[($offsetY + $y) * $gridW + ($offsetX + $x)] = 1;
                }
            }
        }

        return $bits;
    }

    private function luminance(GdImage $image, int $x, int $y): int
    {
        $x = max(0, min(imagesx($image) - 1, $x));
        $y = max(0, min(imagesy($image) - 1, $y));
        $rgb = imagecolorat($image, $x, $y);

        return (int) (((($rgb >> 16) & 255) * 299 + (($rgb >> 8) & 255) * 587 + ($rgb & 255) * 114) / 1000);
    }
}
