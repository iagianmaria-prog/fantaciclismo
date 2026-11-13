<?php

namespace App\Services;

use App\Models\Rider;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class ProCyclingStatsImporter
{
    private const ALLOWED_HOSTS = ['www.procyclingstats.com', 'procyclingstats.com'];

    /**
     * Scarica la pagina risultati di ProCyclingStats.
     */
    public function fetch(string $url): string
    {
        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
        $scheme = strtolower((string) parse_url(trim($url), PHP_URL_SCHEME));

        if (!in_array($host, self::ALLOWED_HOSTS, true) || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Inserisci un link di procyclingstats.com.');
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
                    'Accept-Language' => 'en,it;q=0.8',
                ])
                ->get(trim($url));
        } catch (ConnectionException $e) {
            throw new RuntimeException('ProCyclingStats non risponde. Riprova, oppure usa "Incolla testo".');
        }

        if ($response->status() === 403 || $response->status() === 429) {
            throw new RuntimeException('ProCyclingStats ha bloccato la richiesta dal server. Usa "Incolla testo": apri la pagina nel browser, copia la tabella e incollala.');
        }

        if (!$response->successful()) {
            throw new RuntimeException("ProCyclingStats ha risposto con errore {$response->status()}. Controlla il link.");
        }

        return $response->body();
    }

    /**
     * Estrae [position, name] dalla prima tabella risultati della pagina.
     * Ritirati e squalificati (DNF, DNS, OTL, DSQ) vengono esclusi.
     *
     * @return array<int, array{position: int, name: string}>
     */
    public function parseHtml(string $html): array
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $tables = $xpath->query("//table[contains(concat(' ', normalize-space(@class), ' '), ' results ')]");

        foreach ($tables as $table) {
            $rows = [];

            foreach ($xpath->query('.//tbody/tr', $table) as $tr) {
                $firstCell = $xpath->query('./td', $tr)->item(0);
                $riderLink = $xpath->query(".//a[contains(@href, 'rider/')]", $tr)->item(0);

                if (!$firstCell || !$riderLink) {
                    continue;
                }

                $rank = trim($firstCell->textContent);
                if (!ctype_digit($rank)) {
                    continue;
                }

                $rows[] = [
                    'position' => (int) $rank,
                    'name' => $this->cleanName($riderLink->textContent),
                ];
            }

            // Una pagina a tappe ha più tabelle (tappa, generale, punti...): la prima con corridori è quella della tappa
            if (!empty($rows)) {
                return $rows;
            }
        }

        return [];
    }

    /**
     * Estrae [position, name] da testo copiato dal browser:
     * una riga per corridore, che inizia con la posizione.
     *
     * @return array<int, array{position: int, name: string}>
     */
    public function parseText(string $text): array
    {
        $rows = [];

        foreach (preg_split('/\R/u', $text) as $line) {
            if (!preg_match('/^\s*(\d+)\b(.*)$/u', $line, $m)) {
                continue;
            }

            $name = $this->extractNameFromLine($m[2]);
            if ($name === '') {
                continue;
            }

            $rows[] = ['position' => (int) $m[1], 'name' => $name];
        }

        return $rows;
    }

    /**
     * Abbina ogni riga a un corridore della lega.
     *
     * @param  array<int, array{position: int, name: string}>  $rows
     * @return array<int, array{position: int, name: string, rider_id: ?int, rider_name: ?string}>
     */
    public function matchRiders(array $rows): array
    {
        $riders = Rider::select('id', 'name')->get()->map(fn (Rider $r) => [
            'id' => $r->id,
            'name' => $r->name,
            'tokens' => $this->tokens($r->name),
        ]);

        $byKey = $riders->keyBy(fn ($r) => implode(' ', $r['tokens']));

        return array_map(function (array $row) use ($riders, $byKey) {
            $rowTokens = $this->tokens($row['name']);
            $match = $byKey->get(implode(' ', $rowTokens));

            // Ripiego: tutte le parole del nome in lega compaiono nel nome PCS
            // (copre secondi nomi o cognomi composti scritti in modo diverso)
            if (!$match) {
                $candidates = $riders->filter(fn ($r) => count($r['tokens']) >= 2
                    && empty(array_diff($r['tokens'], $rowTokens)));
                $match = $candidates->count() === 1 ? $candidates->first() : null;
            }

            return $row + [
                'rider_id' => $match['id'] ?? null,
                'rider_name' => $match['name'] ?? null,
            ];
        }, $rows);
    }

    /**
     * Parole del nome normalizzate e ordinate: "POGAČAR Tadej" e "Pogacar Tadej" coincidono.
     *
     * @return array<int, string>
     */
    private function tokens(string $name): array
    {
        $ascii = strtolower(Str::ascii($name));
        $words = preg_split('/[^a-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY);
        sort($words);

        return $words;
    }

    private function cleanName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * Da una riga copiata da PCS (campi separati da tab) individua il nome,
     * scritto come "COGNOME Nome". Se non c'è struttura a tab, usa tutto il testo.
     */
    private function extractNameFromLine(string $rest): string
    {
        $fields = array_values(array_filter(
            array_map(fn ($f) => $this->cleanName($f), preg_split('/\t+/u', $rest)),
            fn ($f) => $f !== ''
        ));

        foreach ($fields as $field) {
            if (preg_match("/^[\p{Lu}][\p{Lu}'\-]+(?:\s+[\p{Lu}][\p{Lu}'\-]+)*\s+\p{Lu}\p{Ll}/u", $field)) {
                return $field;
            }
        }

        // Testo semplice ("1 Pogacar Tadej"): togliamo cifre e simboli di tempo
        return $this->cleanName(preg_replace("/[\d:+,.\"']+/u", ' ', implode(' ', $fields)));
    }
}
