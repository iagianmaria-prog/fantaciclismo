<?php

namespace App\Services;

use App\Models\Race;
use Carbon\Carbon;
use Throwable;

/**
 * Import del calendario gare da CSV: Nome;Data;Tipo;Importanza;Corridori;Scadenza.
 */
class RaceCalendarImporter
{
    public const TYPES = ['classica', 'tappa', 'cronometro'];

    private const DEFAULT_LINEUP_SIZE = 9;
    private const DEFAULT_DEADLINE_TIME = '10:00';

    /**
     * Legge il file e controlla ogni riga. Non crea nulla.
     *
     * @return array{rows: array<int, array>, error: ?string}
     */
    public function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // BOM di Excel
        $lines = array_values(array_filter(preg_split('/\R/u', $content), fn ($l) => trim($l) !== ''));

        if (count($lines) < 2) {
            return ['rows' => [], 'error' => 'Il file è vuoto o ha solo l\'intestazione.'];
        }

        $delimiter = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
        $header = array_map(fn ($h) => mb_strtolower(trim($h)), str_getcsv($lines[0], $delimiter));

        foreach (['nome', 'data', 'tipo'] as $required) {
            if (!in_array($required, $header, true)) {
                return ['rows' => [], 'error' => 'Intestazione non valida: servono almeno le colonne Nome;Data;Tipo.'];
            }
        }

        $existing = Race::pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();
        $seenInFile = [];
        $rows = [];

        foreach (array_slice($lines, 1) as $i => $line) {
            $values = array_map('trim', str_getcsv($line, $delimiter));
            $cell = fn (string $column) => ($pos = array_search($column, $header, true)) !== false ? ($values[$pos] ?? '') : '';

            $row = $this->parseRow($cell);
            $row['line'] = $i + 2;

            $key = mb_strtolower($row['name']);
            if ($row['name'] !== '' && isset($seenInFile[$key])) {
                $row['errors'][] = "Nome ripetuto nel file (riga {$seenInFile[$key]})";
            }
            $seenInFile[$key] ??= $row['line'];
            $row['skipped'] = empty($row['errors']) && isset($existing[$key]);

            $rows[] = $row;
        }

        return ['rows' => $rows, 'error' => null];
    }

    /**
     * Crea le gare delle righe valide e non già presenti. Ritorna quante ne ha create.
     */
    public function create(array $rows): int
    {
        $created = 0;

        foreach ($rows as $row) {
            if (!empty($row['errors']) || $row['skipped'] || Race::where('name', $row['name'])->exists()) {
                continue;
            }

            Race::create([
                'name' => $row['name'],
                'date' => $row['date'],
                'type' => $row['type'],
                'importance' => $row['importance'],
                'lineup_size' => $row['lineup_size'],
                'lineup_deadline' => $row['deadline'],
                'status' => 'upcoming',
            ]);
            $created++;
        }

        return $created;
    }

    private function parseRow(callable $cell): array
    {
        $errors = [];

        $name = $cell('nome');
        if ($name === '') {
            $errors[] = 'Nome mancante';
        }

        $date = $this->parseDate($cell('data'), false);
        if (!$date) {
            $errors[] = 'Data non valida (usa AAAA-MM-GG o GG/MM/AAAA)';
        }

        $type = mb_strtolower($cell('tipo'));
        if (!in_array($type, self::TYPES, true)) {
            $errors[] = 'Tipo non valido (classica, tappa o cronometro)';
        }

        $importance = 1.0;
        if (($raw = $cell('importanza')) !== '') {
            $importance = is_numeric(str_replace(',', '.', $raw)) ? (float) str_replace(',', '.', $raw) : null;
            if ($importance === null || $importance < Race::IMPORTANCE_MIN || $importance > Race::IMPORTANCE_MAX) {
                $errors[] = 'Importanza non valida (da 0,5 a 3)';
            }
        }

        $lineupSize = self::DEFAULT_LINEUP_SIZE;
        if (($raw = $cell('corridori')) !== '') {
            $lineupSize = ctype_digit($raw) && (int) $raw > 0 ? (int) $raw : null;
            if ($lineupSize === null) {
                $errors[] = 'Corridori non valido (numero intero maggiore di zero)';
            }
        }

        $deadline = $date ? $date . ' ' . self::DEFAULT_DEADLINE_TIME . ':00' : null;
        if (($raw = $cell('scadenza')) !== '') {
            $deadline = $this->parseDate($raw, true);
            if (!$deadline) {
                $errors[] = 'Scadenza non valida (usa AAAA-MM-GG HH:MM o GG/MM/AAAA HH:MM)';
            }
        }

        return [
            'name' => $name,
            'date' => $date,
            'type' => $type,
            'importance' => $importance,
            'lineup_size' => $lineupSize,
            'deadline' => $deadline,
            'errors' => $errors,
        ];
    }

    /** Data (Y-m-d) o data e ora (Y-m-d H:i:s) dai formati più comuni, anche quelli di Excel in italiano. */
    private function parseDate(string $raw, bool $withTime): ?string
    {
        $formats = $withTime
            ? ['Y-m-d H:i', 'Y-m-d H:i:s', 'd/m/Y H:i', 'd/m/Y H:i:s', 'j/n/Y G:i', 'j/n/Y H:i']
            : ['Y-m-d', 'd/m/Y', 'j/n/Y'];

        foreach ($formats as $format) {
            try {
                $parsed = Carbon::createFromFormat('!' . $format, $raw);
            } catch (Throwable) {
                continue;
            }

            if ($parsed && $parsed->format($format) === $raw) {
                return $withTime ? $parsed->format('Y-m-d H:i:s') : $parsed->format('Y-m-d');
            }
        }

        return null;
    }
}
