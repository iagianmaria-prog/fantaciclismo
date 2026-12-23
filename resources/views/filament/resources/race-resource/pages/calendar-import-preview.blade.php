@php
    $valid = collect($rows)->filter(fn ($r) => empty($r['errors']) && !$r['skipped'])->count();
    $skipped = collect($rows)->where('skipped', true)->count();
    $invalid = collect($rows)->filter(fn ($r) => !empty($r['errors']))->count();
    $typeLabels = ['classica' => 'Classica', 'tappa' => 'Tappa', 'cronometro' => 'Cronometro'];
@endphp

<div class="space-y-3 text-sm">
    <p>
        <strong>{{ $valid }}</strong> gare da creare
        @if ($skipped) · {{ $skipped }} già presenti (saltate) @endif
        @if ($invalid) · <span class="text-danger-600">{{ $invalid }} righe con errori (non verranno create)</span> @endif
    </p>

    <div class="max-h-96 overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700">
        <table class="w-full">
            <thead class="bg-gray-50 dark:bg-gray-800 sticky top-0">
                <tr class="text-left">
                    <th class="px-3 py-2">Riga</th>
                    <th class="px-3 py-2">Nome</th>
                    <th class="px-3 py-2">Data</th>
                    <th class="px-3 py-2">Tipo</th>
                    <th class="px-3 py-2">Importanza</th>
                    <th class="px-3 py-2">Corridori</th>
                    <th class="px-3 py-2">Scadenza</th>
                    <th class="px-3 py-2">Esito</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="border-t border-gray-100 dark:border-gray-800 {{ !empty($row['errors']) ? 'bg-danger-50 dark:bg-danger-950' : ($row['skipped'] ? 'text-gray-400' : '') }}">
                        <td class="px-3 py-1.5">{{ $row['line'] }}</td>
                        <td class="px-3 py-1.5">{{ $row['name'] }}</td>
                        <td class="px-3 py-1.5">{{ $row['date'] ? \Carbon\Carbon::parse($row['date'])->format('d/m/Y') : '—' }}</td>
                        <td class="px-3 py-1.5">{{ $typeLabels[$row['type']] ?? $row['type'] }}</td>
                        <td class="px-3 py-1.5">{{ $row['importance'] !== null ? '×' . str_replace('.', ',', (string) $row['importance']) : '—' }}</td>
                        <td class="px-3 py-1.5">{{ $row['lineup_size'] ?? '—' }}</td>
                        <td class="px-3 py-1.5">{{ $row['deadline'] ? \Carbon\Carbon::parse($row['deadline'])->format('d/m/Y H:i') : '—' }}</td>
                        <td class="px-3 py-1.5">
                            @if (!empty($row['errors']))
                                <span class="text-danger-600">{{ implode('; ', $row['errors']) }}</span>
                            @elseif ($row['skipped'])
                                Già presente
                            @else
                                <span class="text-success-600">Da creare</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($invalid)
        <p class="text-gray-500">Puoi creare subito le gare valide e correggere le altre righe nel file per un secondo import: quelle già create verranno saltate.</p>
    @endif
</div>
