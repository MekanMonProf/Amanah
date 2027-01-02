@props(['model' => 'mode_rachat', 'dateRadiation' => null, 'choisi' => null])

{{-- Le moment où le Waqf devient propriétaire des actions radiées. Chaque
     choix affiche la date qu'il donnerait, pour qu'on n'ait pas à la calculer. --}}
@php($delai = \App\Support\RachatParLeWaqf::delai())
<fieldset class="rounded-champ border border-gray-200 p-4">
    <legend class="px-1 text-sm text-gray-600">{{ __("Rachat par le Waqf Dolel Xamxam") }}</legend>
    <p class="text-xs text-gray-500 mb-3">{{ __("Les actions radiées sont rachetées par le Waqf, sur son compte waqf. Choisissez à quelle date il en devient propriétaire.") }}</p>

    <div class="space-y-2">
        @foreach (\App\Support\RachatParLeWaqf::MODES as $mode => $libelle)
            @php($date = $dateRadiation ? \App\Support\RachatParLeWaqf::dateSelon($mode, $dateRadiation) : null)
            <label class="flex items-start gap-3 rounded-champ border px-3 py-2 cursor-pointer {{ $choisi === $mode ? 'border-primaire-300 bg-primaire-50' : 'border-gray-200' }}">
                <input type="radio" wire:model.live="{{ $model }}" value="{{ $mode }}" class="mt-1">
                <span class="text-sm">
                    <span class="font-medium text-gray-800">{{ __($libelle) }}</span>
                    @if ($mode === \App\Support\RachatParLeWaqf::APRES_DELAI)
                        @if ($date)<span class="text-gray-500">— {{ __("le :date", ['date' => $date->format('d/m/Y')]) }}</span>@endif
                        <span class="block text-xs text-gray-500">{{ __("L'investisseur touche le dividende jusqu'à cette date, le Waqf à partir d'elle, que le capital soit versé ou non.") }}</span>
                    @elseif ($mode === \App\Support\RachatParLeWaqf::JOUR_RADIATION)
                        @if ($date)<span class="text-gray-500">— {{ __("le :date", ['date' => $date->format('d/m/Y')]) }}</span>@endif
                        @if ($delai > 0)
                            <span class="block text-xs text-amber-700">{{ __("Le dividende du mois de la radiation sera payé deux fois sur ces actions : chez l'investisseur sortant et chez le Waqf.") }}</span>
                        @else
                            <span class="block text-xs text-gray-500">{{ __("Le Waqf en devient propriétaire tout de suite, même si le capital n'est pas encore versé.") }}</span>
                        @endif
                    @else
                        <span class="block text-xs text-gray-500">
                            {{ __("Recommandé : le Waqf ne devient propriétaire que de ce qu'il a payé. Le rachat est enregistré le jour où le capital est entièrement versé ; jusque-là, ces actions ne touchent le dividende chez personne.") }}
                            @if ($delai > 0 && $dateRadiation)
                                {{ __("Jamais avant le :date : l'investisseur sortant touche le dividende de son mois.", ['date' => \App\Support\RachatParLeWaqf::finDuDelai($dateRadiation)->format('d/m/Y')]) }}
                            @endif
                        </span>
                    @endif
                </span>
            </label>
        @endforeach
    </div>

    @error($model) <span class="text-red-600 text-sm mt-2 block">{{ $message }}</span> @enderror
</fieldset>
