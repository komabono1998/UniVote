<?php

declare(strict_types=1);

namespace App\Core;

/**
 * A very small PDF writer: A4 pages with text in the standard PDF fonts, lines and boxes.
 * Enough for printable code slips without installing a library. Coordinates are in points
 * from the top left of the page.
 */
final class Pdf
{
    public const WIDTH = 595.28;
    public const HEIGHT = 841.89;

    private const FONTS = ['regular' => 'Helvetica', 'bold' => 'Helvetica-Bold', 'mono' => 'Courier-Bold'];

    /** @var list<string> drawing commands of each page */
    private array $pages = [];

    public function addPage(): void
    {
        $this->pages[] = '';
    }

    /** Writes one line of text with its top at $y. $align: left, center (around $x) or right (ending at $x). */
    public function text(float $x, float $y, string $text, float $size = 10, string $font = 'regular', float $grey = 0, string $align = 'left'): void
    {
        $encoded = self::encode($text);
        $width = self::width($encoded, $size, $font);
        $x = match ($align) {
            'center' => $x - $width / 2,
            'right'  => $x - $width,
            default  => $x,
        };
        $baseline = self::HEIGHT - $y - $size * 0.8;
        $name = array_search(self::FONTS[$font], array_values(self::FONTS), true) + 1;
        $this->draw(sprintf("BT %.3F g /F%d %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $grey, $name, $size, $x, $baseline, self::escape($encoded)));
    }

    /**
     * Writes text wrapped to $width, at most $maxLines lines (the last ends with "..." when cut).
     * Returns the height used.
     */
    public function paragraph(float $x, float $y, float $width, string $text, float $size = 9, string $font = 'regular', float $grey = 0, int $maxLines = 20): float
    {
        $lines = [];
        foreach (preg_split('/\R/', trim($text)) as $source) {
            $line = '';
            foreach (preg_split('/\s+/', trim($source)) as $word) {
                $try = $line === '' ? $word : "{$line} {$word}";
                if ($line !== '' && self::width(self::encode($try), $size, $font) > $width) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
        }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = rtrim($lines[$maxLines - 1], ' .,;') . '...';
        }

        $leading = $size * 1.3;
        foreach ($lines as $i => $line) {
            $this->text($x, $y + $i * $leading, $line, $size, $font, $grey);
        }

        return count($lines) * $leading;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $grey = 0.6, bool $dashed = false, float $width = 0.6): void
    {
        $this->draw(sprintf(
            "q %.3F G %.2F w %s %.2F %.2F m %.2F %.2F l S Q\n",
            $grey, $width, $dashed ? '[4 3] 0 d' : '[] 0 d',
            $x1, self::HEIGHT - $y1, $x2, self::HEIGHT - $y2
        ));
    }

    /** A box; $fill is a grey level from 0 (black) to 1 (white), or null for an outline only. */
    public function box(float $x, float $y, float $w, float $h, ?float $fill = null, float $stroke = 0.75): void
    {
        $this->draw($fill === null
            ? sprintf("q %.3F G 0.8 w %.2F %.2F %.2F %.2F re S Q\n", $stroke, $x, self::HEIGHT - $y - $h, $w, $h)
            : sprintf("q %.3F g %.2F %.2F %.2F %.2F re f Q\n", $fill, $x, self::HEIGHT - $y - $h, $w, $h));
    }

    /** The finished document. */
    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $fontIds = [];
        $next = 3;
        foreach (array_values(self::FONTS) as $base) {
            $fontIds[] = $next;
            $objects[$next++] = "<< /Type /Font /Subtype /Type1 /BaseFont /{$base} /Encoding /WinAnsiEncoding >>";
        }
        $fontRefs = '';
        foreach ($fontIds as $i => $id) {
            $fontRefs .= '/F' . ($i + 1) . " {$id} 0 R ";
        }

        $kids = [];
        foreach ($this->pages as $content) {
            $contentId = $next++;
            $pageId = $next++;
            $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n{$content}endstream";
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << %s>> >> /Contents %d 0 R >>',
                self::WIDTH, self::HEIGHT, $fontRefs, $contentId
            );
            $kids[] = "{$pageId} 0 R";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . 'trailer' . "\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function draw(string $commands): void
    {
        $this->pages[count($this->pages) - 1] .= $commands;
    }

    /** The standard fonts use the Windows-1252 character set; other characters become their nearest letter or "?". */
    private static function encode(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }

    /** Width of encoded text in points. Courier is exact; Helvetica uses average widths, close enough for wrapping. */
    private static function width(string $text, float $size, string $font): float
    {
        if ($font === 'mono') {
            return strlen($text) * 0.6 * $size;
        }
        $units = 0;
        foreach (str_split($text) as $char) {
            $units += match (true) {
                str_contains('il.,:;|!\'', $char)          => 260,
                str_contains('fjrtI ', $char)              => 300,
                str_contains('mwMW', $char)                => 850,
                ctype_upper($char) || ctype_digit($char) => $font === 'bold' ? 680 : 640,
                default                                   => $font === 'bold' ? 580 : 540,
            };
        }

        return $units / 1000 * $size;
    }
}
