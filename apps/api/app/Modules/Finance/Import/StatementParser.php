<?php

namespace App\Modules\Finance\Import;

use Carbon\CarbonImmutable;

/** Reads a bank's CSV export. Every bank writes its own dialect, so columns are guessed and the user may correct them. */
final class StatementParser
{
    /** Order matters: "Mutasi Debet" is a debit column, "Tanggal Transaksi" a date. */
    private const HEADERS = [
        'balance' => 'saldo|balance',
        'date' => 'tanggal|tgl|date',
        'direction' => '^(?:db ?\/ ?cr|d ?\/ ?[ck]|debit ?\/ ?[ck]redit|debet ?\/ ?kredit|dk|type|tipe|jenis)$',
        'debit' => 'debit|debet|keluar|withdrawal',
        'credit' => 'kredit|credit|masuk|deposit',
        'amount' => 'jumlah|nominal|amount|mutasi|nilai',
        'description' => 'keterangan|uraian|deskripsi|description|berita|remark|rincian|detail|narrati|transaksi',
    ];

    public const COLUMNS = ['date', 'description', 'amount', 'direction', 'debit', 'credit'];

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'agt' => 8,
        'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'nop' => 11, 'des' => 12, 'dec' => 12];

    /**
     * @param  array<string, int|null>|null  $columns  the user's choice; null guesses
     * @return array{headers: list<string>, columns: array<string, int|null>, rows: list<array{line: int, date: string, direction: 'in'|'out', amount_minor: int, description: string}>, skipped: list<array{line: int, text: string, reason: string}>}
     */
    public function parse(string $csv, int $exponent, CarbonImmutable $today, ?array $columns = null): array
    {
        $table = $this->table($csv);
        [$start, $headers, $guess] = $this->header($table);
        $columns = array_replace(array_fill_keys(self::COLUMNS, null), $columns ?? $guess);
        $body = array_slice($table, $start, null, true);

        $result = ['headers' => $headers, 'columns' => $columns, 'rows' => [], 'skipped' => []];
        if ($columns['date'] === null || ($columns['amount'] ?? $columns['debit'] ?? $columns['credit']) === null) {
            return $result;
        }

        $cell = fn (array $row, string $name) => $columns[$name] === null ? '' : trim($row[$columns[$name]] ?? '');
        $monthFirst = $this->monthFirst(array_map(fn ($r) => $cell($r, 'date'), $body));
        $signed = (bool) array_filter($body, fn ($r) => preg_match('/^\s*(?:rp\.?\s*)?[-(]|-\s*$/i', $cell($r, 'amount')));

        foreach ($body as $i => $row) {
            $date = $this->date($cell($row, 'date'), $today, $monthFirst);
            $money = $this->money($cell($row, 'amount'), $cell($row, 'direction'), $cell($row, 'debit'), $cell($row, 'credit'), $exponent, $signed);
            if ($date === null || is_string($money)) {
                $text = mb_substr(trim(implode(' ', array_filter(array_map('trim', $row)))), 0, 120);
                if ($text !== '') {
                    $result['skipped'][] = ['line' => $i + 1, 'text' => $text, 'reason' => $date === null ? 'Tanggal tidak terbaca' : $money];
                }

                continue;
            }
            $result['rows'][] = ['line' => $i + 1, 'date' => $date, 'direction' => $money[0], 'amount_minor' => $money[1],
                'description' => mb_substr(preg_replace('/\s+/u', ' ', $cell($row, 'description')), 0, 255) ?: 'Tanpa keterangan'];
        }

        return $result;
    }

    /** @return list<list<string>> */
    private function table(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $lines = array_slice(preg_split('/\R/', $csv), 0, 60);
        // The delimiter splits the most lines into at least three cells.
        $score = fn (string $d) => count(array_filter($lines, fn ($l) => count(str_getcsv($l, $d, '"', '')) >= 3));
        $delimiter = collect([';', "\t", '|', ','])->sortByDesc($score)->first();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $table = [];
        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            // Banks write '01/12 so that spreadsheets keep the text.
            $table[] = array_map(fn ($c) => ltrim(trim((string) $c), "'"), $row);
        }
        fclose($stream);

        return $table;
    }

    /** @return array{int, list<string>, array<string, int|null>} first data row, column names, guessed columns */
    private function header(array $table): array
    {
        foreach (array_slice($table, 0, 40) as $i => $row) {
            $found = [];
            foreach ($row as $n => $name) {
                foreach (self::HEADERS as $kind => $words) {
                    if (preg_match("/$words/iu", $name)) {
                        $found[$kind] ??= $n;
                        break;
                    }
                }
            }
            if (isset($found['date']) && (isset($found['amount']) || isset($found['debit']) || isset($found['credit']))) {
                if (isset($found['debit'], $found['credit'])) {
                    unset($found['amount'], $found['direction']);
                } elseif (isset($found['amount']) && ! isset($found['direction'])) {
                    // Some banks put DB or CR in a nameless column beside the amount.
                    $beside = array_filter(array_map(fn ($r) => trim($r[$found['amount'] + 1] ?? ''), array_slice($table, $i + 1, 40)));
                    if ($beside && count(preg_grep('/^(?:db|cr|dr|d|k|c)$/i', $beside)) * 2 > count($beside)) {
                        $found['direction'] = $found['amount'] + 1;
                    }
                }

                return [$i + 1, array_map(fn ($name, $n) => $name !== '' ? $name : 'Kolom '.($n + 1), $row, array_keys($row)), array_intersect_key($found, array_flip(self::COLUMNS))];
            }
        }
        $width = max([0, ...array_map('count', $table)]);

        return [0, array_map(fn ($n) => "Kolom $n", $width ? range(1, $width) : []), []];
    }

    /** @return array{'in'|'out', int}|string the direction and amount, or why there is none */
    private function money(string $amount, string $direction, string $debit, string $credit, int $exponent, bool $signed): array|string
    {
        foreach (['out' => $debit, 'in' => $credit] as $way => $text) {
            if ($value = $this->minor($text, $exponent)) {
                return [$way, $value];
            }
        }
        if (! $value = $this->minor($amount, $exponent)) {
            return 'Tidak ada jumlah';
        }
        $mark = $direction !== '' ? $direction : (preg_match('/[a-z]+\.?$/i', $amount, $m) ? $m[0] : '');

        return match (true) {
            (bool) preg_match('/^(?:d|db|dr|debit|debet|keluar|out|-)\b/i', $mark), $mark === '-' => ['out', $value],
            (bool) preg_match('/^(?:c|cr|k|kr|credit|kredit|masuk|in)\b/i', $mark), $mark === '+' => ['in', $value],
            $signed => [preg_match('/^\s*(?:rp\.?\s*)?[-(]|-\s*$/i', $amount) ? 'out' : 'in', $value],
            default => 'Tidak jelas uang masuk atau keluar',
        };
    }

    /** "1.234.567,00" and "1,234,567.00" alike, without floats. Finer decimals than the currency keeps are rounded. */
    private function minor(string $text, int $exponent): ?int
    {
        $number = trim(preg_replace('/[^\d.,]/', '', preg_replace('/^\D*?rp\.?/i', '', $text)), '.,');
        if (! preg_match('/\d/', $number)) {
            return null;
        }
        $fraction = preg_match('/[.,](\d{1,2})$/', $number, $m) ? $m[1] : '';
        $whole = preg_replace('/\D/', '', $fraction === '' ? $number : substr($number, 0, -strlen($fraction) - 1));
        if (strlen($whole) > 13) {
            return null;
        }
        $kept = str_pad(substr($fraction, 0, $exponent), $exponent, '0');

        return (int) ($whole.$kept) + ((int) ($fraction[$exponent] ?? 0) >= 5 ? 1 : 0);
    }

    /** Indonesian banks write the day first; only a file that cannot be read that way is month first. */
    private function monthFirst(array $dates): bool
    {
        $second = array_filter(array_map(fn ($d) => preg_match('/^(\d{1,2})[\/.-](\d{1,2})\b/', $d, $m) ? [(int) $m[1], (int) $m[2]] : null, $dates));

        return array_filter($second, fn ($p) => $p[1] > 12) && ! array_filter($second, fn ($p) => $p[0] > 12);
    }

    private function date(string $text, CarbonImmutable $today, bool $monthFirst): ?string
    {
        if (preg_match('/^(\d{4})[\/.-]?(\d{2})[\/.-]?(\d{2})(?!\d)/', $text, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/.-](\d{1,2})(?:[\/.-](\d{4}|\d{2}))?(?!\d)/', $text, $m)) {
            [$d, $mo] = $monthFirst ? [(int) $m[2], (int) $m[1]] : [(int) $m[1], (int) $m[2]];
            $y = isset($m[3]) ? (int) $m[3] : null;
        } elseif (preg_match('/^(\d{1,2})[\s\/.-]*([a-z]{3})[a-z]*(?:[\s\/.,-]+(\d{4}|\d{2}))?(?!\d)/i', $text, $m) && isset(self::MONTHS[strtolower($m[2])])) {
            [$d, $mo, $y] = [(int) $m[1], self::MONTHS[strtolower($m[2])], isset($m[3]) ? (int) $m[3] : null];
        } else {
            return null;
        }
        if ($y === null) { // "31/12" read in January belongs to last year
            $y = $today->year - (sprintf('%02d-%02d', $mo, $d) > $today->format('m-d') ? 1 : 0);
        }
        $y += $y < 100 ? 2000 : 0;

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
}
