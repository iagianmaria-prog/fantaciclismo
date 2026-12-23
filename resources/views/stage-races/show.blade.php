<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ $stageRace->name }}
            </h2>
            <a href="{{ route('races.index') }}" class="text-sm text-indigo-600 hover:text-indigo-800">
                ← Torna alle Gare
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="p-4 text-sm text-green-700 bg-green-100 rounded-lg">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('error'))
                <div class="p-4 text-sm text-red-700 bg-red-100 rounded-lg">
                    {{ session('error') }}
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <h3 class="text-lg font-medium text-gray-900 mb-4">La corsa</h3>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between">
                                <dt class="text-gray-600">Partenza:</dt>
                                <dd class="font-medium">{{ $stageRace->start_date->format('d/m/Y') }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-gray-600">Tappe:</dt>
                                <dd class="font-medium">{{ $stageRace->stages_count }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-gray-600">Corridori schierabili:</dt>
                                <dd class="font-medium">{{ $stageRace->lineup_size }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-gray-600">Scadenza formazione:</dt>
                                <dd class="font-medium {{ $stageRace->isLineupOpen() ? '' : 'text-red-600' }}">
                                    {{ $stageRace->lineup_deadline->format('d/m/Y H:i') }}
                                    @unless($stageRace->isLineupOpen())
                                        <span class="text-xs">(bloccata)</span>
                                    @endunless
                                </dd>
                            </div>
                        </dl>
                        <p class="mt-4 text-xs text-gray-500">
                            Una sola formazione vale per tutte le tappe e le classifiche finali e resta bloccata dopo la scadenza.
                            Ogni tappa dà i crediti dell'ordine d'arrivo più un bonus ai leader di generale, punti, scalatori e giovani.
                            A fine corsa contano la classifica generale finale e i podi delle altre tre classifiche.
                        </p>
                    </div>

                    <div>
                        <h3 class="text-lg font-medium text-gray-900 mb-4">La tua formazione</h3>
                        @if($lineup)
                            <div class="bg-gray-50 rounded-lg p-4">
                                <p class="text-sm text-gray-600 mb-2">
                                    Corridori schierati: {{ $lineup->riders->count() }}/{{ $stageRace->lineup_size }}
                                </p>
                                <ul class="space-y-1">
                                    @foreach($lineup->riders as $rider)
                                        <li class="flex justify-between text-sm py-1 border-b border-gray-200 last:border-0">
                                            <span>{{ $rider->name }}</span>
                                            <span class="text-xs text-gray-500">{{ $rider->category->name }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @else
                            <div class="bg-yellow-50 rounded-lg p-4 text-sm text-yellow-800 text-center">
                                Non hai ancora schierato una formazione.
                            </div>
                        @endif

                        @if($stageRace->isLineupOpen())
                            <a href="{{ route('stage-races.lineup', $stageRace) }}"
                               class="mt-4 block w-full px-4 py-2 bg-indigo-600 text-white text-center text-sm rounded-lg hover:bg-indigo-700">
                                {{ $lineup ? 'Modifica Formazione' : 'Schiera Formazione' }}
                            </a>
                        @endif

                        <div class="mt-4 p-3 bg-green-100 rounded-lg">
                            <p class="text-sm font-semibold text-green-800">Crediti finora: {{ $totalCredits }}M</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Tappe</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tappa</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Data</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tipo</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">I tuoi crediti</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @foreach($races as $item)
                                <tr>
                                    <td class="px-4 py-3 text-sm font-medium">
                                        {{ $item['race']->stage_number ?? 'Classifiche finali' }}
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600">{{ $item['race']->date->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3 text-sm text-gray-600">{{ $item['race']->type_label }}</td>
                                    <td class="px-4 py-3 text-sm text-right font-medium {{ $item['credits'] > 0 ? 'text-green-600' : 'text-gray-400' }}">
                                        {{ $item['has_results'] ? '+' . $item['credits'] . 'M' : '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if($item['has_results'])
                                            <a href="{{ route('races.show', $item['race']) }}" class="text-sm text-indigo-600 hover:text-indigo-800">Risultati</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
