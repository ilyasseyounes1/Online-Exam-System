<?php

namespace App\Services\Import;

use SplFileInfo;

/**
 * EXAM-16 / EXAM-17: read an uploaded CSV with a fixed header.
 *
 * Handles what Excel and LibreOffice actually produce:
 *   - a UTF-8 BOM at the start of the file
 *   - Windows-1252 text (accents saved by Excel) → converted to UTF-8
 *   - "," or ";" as separator (French-locale Excel uses ";")
 *   - quoted values with commas inside ("Amrani, Sara")
 *   - blank rows (skipped)
 *
 * It never writes anything. Rows keep their spreadsheet row number
 * (the header is row 1) so errors can say "Row 4: ...".
 */
class CsvReader
{
    public const MAX_ROWS = 2000;

    /**
     * @param  list<string>  $expectedHeader  column names, in any order in the file
     * @return array{rows: array<int, array<string, string>>, errors: list<array{row: int, message: string}>}
     */
    public function read(SplFileInfo|string $file, array $expectedHeader, int $maxRows = self::MAX_ROWS): array
    {
        $content = (string) file_get_contents($file instanceof SplFileInfo ? $file->getPathname() : $file);
        $content = $this->toUtf8($content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        try {
            return $this->parse($stream, $this->detectDelimiter($content), $expectedHeader, $maxRows);
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    private function parse($stream, string $delimiter, array $expectedHeader, int $maxRows): array
    {
        $header = fgetcsv($stream, 0, $delimiter, '"', '');

        if ($header === false || $this->isBlank($header)) {
            return $this->fail(1, 'The file is empty. Expected header: '.implode(',', $expectedHeader).'.');
        }

        $header = array_map(fn ($name) => strtolower(trim((string) $name)), $header);
        $missing = array_diff($expectedHeader, $header);
        $unknown = array_diff($header, $expectedHeader);

        if ($missing !== [] || $unknown !== [] || count($header) !== count(array_unique($header))) {
            $details = [];
            if ($missing !== []) {
                $details[] = 'missing '.implode(', ', $missing);
            }
            if ($unknown !== []) {
                $details[] = 'unexpected '.implode(', ', array_filter($unknown, fn ($n) => $n !== '') ?: ['empty column name']);
            }

            return $this->fail(1, 'Wrong header ('.(implode('; ', $details) ?: 'duplicate column').'). Expected: '.implode(',', $expectedHeader).'.');
        }

        $rows = [];
        $errors = [];
        $rowNumber = 1;

        while (($values = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $rowNumber++;

            if ($this->isBlank($values)) {
                continue;
            }

            if (count($rows) >= $maxRows) {
                return $this->fail($rowNumber, "Too many rows: the limit is {$maxRows} per file.");
            }

            if (count($values) !== count($header)) {
                $errors[] = ['row' => $rowNumber, 'message' => 'Expected '.count($header).' columns, found '.count($values).'.'];

                continue;
            }

            $rows[$rowNumber] = array_combine($header, array_map(fn ($v) => trim((string) $v), $values));
        }

        if ($rows === [] && $errors === []) {
            return $this->fail(2, 'The file has a header but no data rows.');
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    private function toUtf8(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        return mb_check_encoding($content, 'UTF-8')
            ? $content
            : mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    // Look at the header line only: whichever of ; or , appears more is the separator.
    private function detectDelimiter(string $content): string
    {
        $firstLine = strtok($content, "\r\n") ?: '';

        return substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    }

    private function isBlank(array $values): bool
    {
        return implode('', array_map(fn ($v) => trim((string) $v), $values)) === '';
    }

    private function fail(int $row, string $message): array
    {
        return ['rows' => [], 'errors' => [['row' => $row, 'message' => $message]]];
    }
}
