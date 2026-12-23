<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Info Gara --}}
        <x-filament::section>
            <x-slot name="heading">
                Informazioni Gara
            </x-slot>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                <div>
                    <span class="text-gray-500">Data:</span>
                    <span class="font-medium">{{ $this->record->date->format('d/m/Y') }}</span>
                </div>
                <div>
                    <span class="text-gray-500">Tipo:</span>
                    <span class="font-medium">{{ $this->record->type_label }}</span>
                </div>
                <div>
                    <span class="text-gray-500">Stato:</span>
                    <x-filament::badge
                        :color="match($this->record->status) {
                            'upcoming' => 'warning',
                            'lineup_open' => 'success',
                            'in_progress' => 'info',
                            'completed' => 'gray',
                            default => 'gray',
                        }"
                    >
                        {{ $this->record->status_label }}
                    </x-filament::badge>
                </div>
                <div>
                    <span class="text-gray-500">Formazioni:</span>
                    <span class="font-medium">{{ $this->record->lineups()->count() }}</span>
                </div>
            </div>
        </x-filament::section>

        {{-- Import da ProCyclingStats --}}
        <x-filament::section>
            <x-slot name="heading">
                Import da ProCyclingStats
            </x-slot>
            <x-slot name="description">
                I crediti sono calcolati in automatico: tabella "{{ $this->record->type_label }}" × importanza {{ rtrim(rtrim(number_format($this->record->importance, 2, ',', ''), '0'), ',') }}.
            </x-slot>

            @if (empty($preview))
                <div x-data="{ mode: 'url' }" class="space-y-4">
                    <div class="flex gap-2">
                        <x-filament::button size="sm" x-on:click="mode = 'url'" x-bind:class="mode === 'url' ? '' : 'opacity-50'">
                            Da link
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" x-on:click="mode = 'text'" x-bind:class="mode === 'text' ? '' : 'opacity-50'">
                            Incolla testo
                        </x-filament::button>
                    </div>

                    <form x-show="mode === 'url'" wire:submit="loadFromUrl" class="space-y-3">
                        <p class="text-sm text-gray-500">
                            Incolla il link della pagina risultati, es. <code>https://www.procyclingstats.com/race/milano-sanremo/2026/result</code>
                        </p>
                        <x-filament::input.wrapper>
                            <x-filament::input type="url" wire:model="pcsUrl" placeholder="https://www.procyclingstats.com/race/..." />
                        </x-filament::input.wrapper>
                        @error('pcsUrl') <span class="text-sm text-danger-600">{{ $message }}</span> @enderror
                        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="loadFromUrl">
                            <span wire:loading.remove wire:target="loadFromUrl">Carica anteprima</span>
                            <span wire:loading wire:target="loadFromUrl">Scaricamento...</span>
                        </x-filament::button>
                    </form>

                    <form x-show="mode === 'text'" x-cloak wire:submit="loadFromText" class="space-y-3">
                        <p class="text-sm text-gray-500">
                            Apri la pagina risultati su ProCyclingStats, seleziona le righe della classifica, copia (Cmd+C) e incolla qui.
                        </p>
                        <textarea
                            wire:model="pcsText"
                            rows="8"
                            class="block w-full rounded-lg border-gray-300 text-sm shadow-sm dark:bg-gray-900 dark:border-gray-700"
                            placeholder="1	POGAČAR Tadej	UAE Team Emirates ..."
                        ></textarea>
                        @error('pcsText') <span class="text-sm text-danger-600">{{ $message }}</span> @enderror
                        <x-filament::button type="submit">Carica anteprima</x-filament::button>
                    </form>
                </div>
            @else
                @php
                    $matchedCount = collect($preview)->whereNotNull('rider_id')->count();
                @endphp

                <p class="text-sm mb-3">
                    <strong>{{ $matchedCount }}</strong> corridori della lega trovati su {{ count($preview) }} in classifica.
                    Verranno importati solo quelli in verde.
                </p>

                <div class="max-h-96 overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800 sticky top-0">
                            <tr class="text-left">
                                <th class="px-3 py-2">Pos.</th>
                                <th class="px-3 py-2">Nome su PCS</th>
                                <th class="px-3 py-2">Corridore lega</th>
                                <th class="px-3 py-2 text-right">Crediti</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview as $row)
                                <tr class="border-t border-gray-100 dark:border-gray-800 {{ $row['rider_id'] ? '' : 'text-gray-400' }}">
                                    <td class="px-3 py-1.5">{{ $row['position'] }}</td>
                                    <td class="px-3 py-1.5">{{ $row['name'] }}</td>
                                    <td class="px-3 py-1.5">
                                        @if ($row['rider_id'])
                                            <span class="text-success-600 font-medium">{{ $row['rider_name'] }}</span>
                                        @else
                                            non in lega
                                        @endif
                                    </td>
                                    <td class="px-3 py-1.5 text-right">{{ $row['rider_id'] ? $row['credits'] . 'M' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex gap-2 mt-4">
                    <x-filament::button color="success" wire:click="confirmImport" :disabled="$matchedCount === 0">
                        Conferma import ({{ $matchedCount }})
                    </x-filament::button>
                    <x-filament::button color="gray" wire:click="cancelPreview">
                        Annulla
                    </x-filament::button>
                </div>
            @endif
        </x-filament::section>

        {{-- Bonus classifica (corse a tappe) --}}
        @php
            $bonusClassifications = $this->record->bonusClassifications();
            $classificationLabels = \App\Models\RaceBonus::CLASSIFICATIONS;
        @endphp
        @if (!empty($bonusClassifications))
            <x-filament::section>
                <x-slot name="heading">
                    {{ $this->record->isStageRaceFinal() ? 'Podi delle classifiche finali' : 'Leader delle classifiche dopo la tappa' }}
                </x-slot>
                <x-slot name="description">
                    {{ $this->record->isStageRaceFinal()
                        ? 'Primi tre delle classifiche a punti, scalatori e giovani. La classifica generale finale si importa nella sezione qui sopra.'
                        : 'Bonus al leader di generale, punti, scalatori e giovani. Importali prima di distribuire i crediti della tappa.' }}
                </x-slot>

                @if (empty($bonusPreview))
                    <div x-data="{ mode: 'url' }" class="space-y-4">
                        <div class="flex gap-2">
                            <x-filament::button size="sm" x-on:click="mode = 'url'" x-bind:class="mode === 'url' ? '' : 'opacity-50'">
                                Da ProCyclingStats
                            </x-filament::button>
                            <x-filament::button size="sm" color="gray" x-on:click="mode = 'text'" x-bind:class="mode === 'text' ? '' : 'opacity-50'">
                                Incolla testo
                            </x-filament::button>
                        </div>

                        <div x-show="mode === 'url'" class="space-y-3">
                            @if ($this->record->stageRace?->pcs_slug)
                                <ul class="text-sm text-gray-500 list-disc list-inside">
                                    @foreach ($bonusClassifications as $classification => $limit)
                                        <li>{{ $classificationLabels[$classification] }}: <code>{{ $this->record->stageRace->pcsUrl($this->record->stage_number, $classification) }}</code></li>
                                    @endforeach
                                </ul>
                                <x-filament::button wire:click="loadBonusesFromPcs" wire:loading.attr="disabled" wire:target="loadBonusesFromPcs">
                                    <span wire:loading.remove wire:target="loadBonusesFromPcs">Carica classifiche</span>
                                    <span wire:loading wire:target="loadBonusesFromPcs">Scaricamento...</span>
                                </x-filament::button>
                            @else
                                <p class="text-sm text-gray-500">Imposta il percorso ProCyclingStats nella corsa a tappe per scaricare le classifiche, oppure usa "Incolla testo".</p>
                            @endif
                        </div>

                        <form x-show="mode === 'text'" x-cloak wire:submit="loadBonusesFromText" class="space-y-3">
                            <p class="text-sm text-gray-500">Per ogni classifica incolla almeno {{ $this->record->isStageRaceFinal() ? 'le prime tre righe' : 'la prima riga' }}. Le classifiche lasciate vuote non vengono toccate.</p>
                            @foreach ($bonusClassifications as $classification => $limit)
                                <div>
                                    <label class="text-sm font-medium">{{ $classificationLabels[$classification] }}</label>
                                    <textarea
                                        wire:model="bonusTexts.{{ $classification }}"
                                        rows="3"
                                        class="block w-full rounded-lg border-gray-300 text-sm shadow-sm dark:bg-gray-900 dark:border-gray-700"
                                        placeholder="1	POGAČAR Tadej	UAE Team Emirates ..."
                                    ></textarea>
                                </div>
                            @endforeach
                            <x-filament::button type="submit">Carica anteprima</x-filament::button>
                        </form>
                    </div>
                @else
                    <div class="rounded-lg border border-gray-200 dark:border-gray-700">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800">
                                <tr class="text-left">
                                    <th class="px-3 py-2">Classifica</th>
                                    <th class="px-3 py-2">Pos.</th>
                                    <th class="px-3 py-2">Nome su PCS</th>
                                    <th class="px-3 py-2">Corridore lega</th>
                                    <th class="px-3 py-2 text-right">Crediti</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($bonusPreview as $row)
                                    <tr class="border-t border-gray-100 dark:border-gray-800 {{ $row['rider_id'] ? '' : 'text-gray-400' }}">
                                        <td class="px-3 py-1.5">{{ $classificationLabels[$row['classification']] }}</td>
                                        <td class="px-3 py-1.5">{{ $row['position'] }}</td>
                                        <td class="px-3 py-1.5">{{ $row['name'] }}</td>
                                        <td class="px-3 py-1.5">
                                            @if ($row['rider_id'])
                                                <span class="text-success-600 font-medium">{{ $row['rider_name'] }}</span>
                                            @else
                                                non in lega
                                            @endif
                                        </td>
                                        <td class="px-3 py-1.5 text-right">{{ $row['rider_id'] ? $row['credits'] . 'M' : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex gap-2 mt-4">
                        <x-filament::button color="success" wire:click="confirmBonuses">Conferma classifiche</x-filament::button>
                        <x-filament::button color="gray" wire:click="cancelBonuses">Annulla</x-filament::button>
                    </div>
                @endif

                @php $savedBonuses = $this->record->bonuses()->with('rider')->orderBy('classification')->orderBy('position')->get(); @endphp
                @if ($savedBonuses->isNotEmpty())
                    <div class="mt-6">
                        <p class="text-sm font-medium mb-2">Bonus salvati</p>
                        <ul class="text-sm space-y-1">
                            @foreach ($savedBonuses as $bonus)
                                <li>{{ $bonus->classification_label }} · {{ $bonus->position }}° · {{ $bonus->rider->name }} · <strong>{{ $bonus->credits }}M</strong></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-filament::section>
        @endif

        {{-- Import CSV --}}
        <x-filament::section>
            <x-slot name="heading">
                Import Risultati da CSV
            </x-slot>

            <form wire:submit="importCsv" class="space-y-4">
                <div>
                    <p class="text-sm text-gray-500 mb-2">
                        Formato CSV: <code>nome_corridore, posizione, crediti</code>
                    </p>
                    <input
                        type="file"
                        wire:model="csvFile"
                        accept=".csv,.txt"
                        class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100"
                    >
                    @error('csvFile')
                        <span class="text-sm text-danger-600">{{ $message }}</span>
                    @enderror
                </div>

                <x-filament::button type="submit" wire:loading.attr="disabled">
                    <span wire:loading.remove>Importa CSV</span>
                    <span wire:loading>Importando...</span>
                </x-filament::button>
            </form>
        </x-filament::section>

        {{-- Tabella Risultati --}}
        <x-filament::section>
            <x-slot name="heading">
                Risultati
            </x-slot>

            {{ $this->table }}
        </x-filament::section>
    </div>
</x-filament-panels::page>
