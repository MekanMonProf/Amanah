<div>
    <div class="flex flex-col sm:flex-row gap-2 mb-3">
        <input type="text" wire:model.live.debounce.300ms="recherche"
               placeholder="{{ $aDesRachats ? __('Rechercher (n°, référence, provenance)...') : __('Rechercher (n°, référence, paiement)...') }}"
               class="border rounded px-3 py-1.5 text-sm w-full sm:w-64">

        <select wire:model.live="filtreType" class="border rounded px-3 py-1.5 text-sm">
            <option value="">{{ __("Tous les types") }}</option>
            <option value="initial">{{ __("Initial") }}</option>
            <option value="rajout">{{ __("Rajout") }}</option>
            <option value="complement">{{ __("Complément") }}</option>
            <option value="benefice">{{ __("Bénéfice") }}</option>
            @if ($aDesRachats)
                <option value="rachat">{{ __("Rachat par le Waqf") }}</option>
            @endif
        </select>

        <input type="date" wire:model.live="dateDebut" class="border rounded px-3 py-1.5 text-sm" title="Du">
        <input type="date" wire:model.live="dateFin" class="border rounded px-3 py-1.5 text-sm" title="Au">

        @if ($recherche || $filtreType || $dateDebut || $dateFin)
            <button wire:click="$set('recherche', '')" wire:click.prevent="$set('filtreType', ''); $set('dateDebut', ''); $set('dateFin', '')"
                    class="text-xs text-gray-500 hover:underline self-center">
                {{ __("Réinitialiser") }}
            </button>
        @endif

        <div class="flex gap-2 sm:ms-auto">
            <a href="{{ route('export.achats.csv', ['compte' => $compte->id, 'recherche' => $recherche, 'type' => $filtreType, 'date_debut' => $dateDebut, 'date_fin' => $dateFin]) }}"
               target="_blank" class="text-xs text-gray-600 border border-gray-300 rounded px-3 py-1.5 hover:bg-gray-50 whitespace-nowrap">
                CSV
            </a>
            <a href="{{ route('export.achats.pdf', ['compte' => $compte->id, 'recherche' => $recherche, 'type' => $filtreType, 'date_debut' => $dateDebut, 'date_fin' => $dateFin]) }}"
               target="_blank" class="text-xs text-gray-600 border border-gray-300 rounded px-3 py-1.5 hover:bg-gray-50 whitespace-nowrap">
                PDF
            </a>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[560px]">
            <thead class="text-start text-gray-500">
                <tr>
                    <th class="py-1 cursor-pointer select-none" wire:click="trierPar('numero_achat')">
                        {{ __("N°") }} {!! $tri === 'numero_achat' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1 cursor-pointer select-none" wire:click="trierPar('date_achat')">
                        {{ __("Date") }} {!! $tri === 'date_achat' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1 cursor-pointer select-none" wire:click="trierPar('type_achat')">
                        {{ __("Type") }} {!! $tri === 'type_achat' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1 text-end cursor-pointer select-none" wire:click="trierPar('nombre_actions')">
                        {{ __("Actions") }} {!! $tri === 'nombre_actions' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1 text-end cursor-pointer select-none" wire:click="trierPar('montant')">
                        {{ __("Montant") }} {!! $tri === 'montant' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1">{{ __("Paiement") }}</th>
                    <th class="py-1"></th>
                    <th class="py-1"></th>
                    <th class="py-1"></th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($achats as $achat)
                    {{-- Barré et grisé : la ligne se lit encore, mais on voit
                         qu'elle ne compte plus. --}}
                    <tr class="{{ $achat->estAnnulee() ? 'text-gray-400 line-through' : '' }}">
                        <td class="py-1 font-mono text-xs">{{ $achat->numero_achat }}</td>
                        <td class="py-1">{{ $achat->date_achat->format('d/m/Y') }}</td>
                        <td class="py-1">
                            {{ __(\App\Support\Libelles::typeAchat($achat->type_achat)) }}
                            @if ($achat->estUnPresent())
                                <span class="block text-xs text-primaire-700">
                                    {{ $achat->formulePresentMajuscule() }} {{ $achat->present_pour }}{{ $achat->lien_avec_donateur ? ' (' . $achat->lien_avec_donateur . ')' : '' }}{{ $achat->offertPar ? ' — ' . __('offert par :donateur', ['donateur' => $achat->offertPar->nomAffiche()]) : '' }}
                                </span>
                            @endif
                            @if ($provenance = $achat->provenance())
                                <span class="block text-xs text-primaire-700">
                                    @if ($achat->radiation->compte)
                                        <a href="{{ route('investisseurs.show', $achat->radiation->compte->investisseur_id) }}" wire:navigate class="hover:underline">{{ __(\App\Models\AchatAction::PROVENANCE, $provenance) }}</a>
                                    @else
                                        {{ __(\App\Models\AchatAction::PROVENANCE, $provenance) }}
                                    @endif
                                </span>
                            @endif
                        </td>
                        <td class="py-1 text-end">{{ \App\Support\Montant::format($achat->nombre_actions) }}</td>
                        <td class="py-1 text-end">{{ \App\Support\Montant::format($achat->montant) }}</td>
                        <td class="py-1 text-xs text-gray-500">{{ $achat->mode_paiement ?: '—' }}</td>
                        <td class="py-1 text-end">
                            {{-- Un achat peut porter plusieurs reçus : chacun
                                 son lien, sous son nom d'origine en infobulle. --}}
                            @foreach ($achat->pieces as $piece)
                                <a href="{{ \App\Support\Document::lien($piece, 'fichier_path') }}" target="_blank"
                                   title="{{ $piece->nom_fichier }} · {{ $piece->tailleLisible() }}"
                                   class="text-primaire-700 hover:underline text-xs whitespace-nowrap">
                                    {{ $loop->count > 1 ? __("Reçu :rang →", ['rang' => $loop->iteration]) : __("Reçu →") }}
                                </a>@if (! $loop->last)<br>@endif
                            @endforeach
                        </td>
                        <td class="py-1 text-end">
                            <a href="{{ route('achats.attestation', $achat) }}" target="_blank" class="text-gray-600 hover:underline text-xs whitespace-nowrap">
                                {{ __("📄 Attestation") }}
                            </a>
                        </td>
                        {{-- Corriger les mentions, jamais les montants : voir
                             AchatModifier. Absent pour qui ne fait que consulter,
                             et sur un dossier gelé par un décès. --}}
                        <td class="py-1 text-end no-underline">
                            @if ($achat->estAnnulee())
                                <span class="inline-block text-xs text-gray-500 no-underline" title="{{ $achat->motif_annulation }}">
                                    {{ __("Annulé le :date", ['date' => $achat->annule_le->format('d/m/Y')]) }}
                                </span>
                            @elseif (auth()->user()->role !== 'lecture' && ! $achat->dossier()->estDecede())
                                <a href="{{ route('achats.modifier', $achat) }}" wire:navigate class="text-gray-600 hover:underline text-xs whitespace-nowrap">
                                    {{ __("Corriger") }}
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-4 text-center text-gray-400">{{ __("Aucun achat ne correspond aux critères.") }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-2">{{ $achats->links() }}</div>
</div>
