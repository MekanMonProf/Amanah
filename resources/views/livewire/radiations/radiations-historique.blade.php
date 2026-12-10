<div>
    <div class="flex flex-col sm:flex-row gap-2 mb-3">
        <input type="text" wire:model.live.debounce.300ms="recherche"
               placeholder="{{ __('Rechercher (n°, référence)...') }}"
               class="border rounded px-3 py-1.5 text-sm w-full sm:w-64">
        <input type="date" wire:model.live="dateDebut" class="border rounded px-3 py-1.5 text-sm" title="Du">
        <input type="date" wire:model.live="dateFin" class="border rounded px-3 py-1.5 text-sm" title="Au">

        @if ($recherche || $dateDebut || $dateFin)
            <button wire:click="$set('recherche', '')" wire:click.prevent="$set('dateDebut', ''); $set('dateFin', '')"
                    class="text-xs text-gray-500 hover:underline self-center">
                {{ __("Réinitialiser") }}
            </button>
        @endif

        <div class="flex gap-2 sm:ms-auto">
            <a href="{{ route('export.radiations.csv', ['compte' => $compte->id, 'recherche' => $recherche, 'date_debut' => $dateDebut, 'date_fin' => $dateFin]) }}"
               target="_blank" class="text-xs text-gray-600 border border-gray-300 rounded px-3 py-1.5 hover:bg-gray-50 whitespace-nowrap">
                CSV
            </a>
            <a href="{{ route('export.radiations.pdf', ['compte' => $compte->id, 'recherche' => $recherche, 'date_debut' => $dateDebut, 'date_fin' => $dateFin]) }}"
               target="_blank" class="text-xs text-gray-600 border border-gray-300 rounded px-3 py-1.5 hover:bg-gray-50 whitespace-nowrap">
                PDF
            </a>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[640px]">
            <thead class="text-start text-gray-500">
                <tr>
                    <th class="py-1 cursor-pointer select-none" wire:click="trierPar('numero_radiation')">
                        {{ __("N°") }} {!! $tri === 'numero_radiation' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1 cursor-pointer select-none" wire:click="trierPar('date_radiation')">
                        {{ __("Date") }} {!! $tri === 'date_radiation' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1 text-end cursor-pointer select-none" wire:click="trierPar('nombre_actions_radiees')">
                        {{ __("Actions") }} {!! $tri === 'nombre_actions_radiees' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1 text-end cursor-pointer select-none" wire:click="trierPar('montant_total')">
                        {{ __("Montant") }} {!! $tri === 'montant_total' ? ($direction === 'asc' ? '↑' : '↓') : '' !!}
                    </th>
                    <th class="py-1">{{ __("Statut") }}</th>
                    <th class="py-1"></th>
                    <th class="py-1"></th>
                    <th class="py-1"></th>
                    <th class="py-1"></th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($radiations as $radiation)
                    @php
                        $verse = (float) ($montantsVerses[$radiation->id] ?? 0);
                        $restant = $radiation->montant_total - $verse;
                    @endphp
                    {{-- Barree et grisee : la ligne se lit encore, mais on voit
                         qu'elle ne compte plus. --}}
                    <tr class="{{ $radiation->estAnnulee() ? 'text-gray-400 line-through' : '' }}">
                        <td class="py-1 font-mono text-xs">{{ $radiation->numero_radiation }}</td>
                        <td class="py-1">
                            {{ $radiation->date_radiation->format('d/m/Y') }}
                            @if ($radiation->observations || $radiation->observation_cle)
                                {{-- <bdi> isole ce texte du sens d ecriture de la page, comme dans
                                     l historique des ecritures : une observation saisie peut contenir
                                     des montants ecrits avec des espaces ordinaires. --}}
                                <div class="text-xs text-gray-400"><bdi>{{ $radiation->observation_affichee }}</bdi></div>
                            @endif
                        </td>
                        <td class="py-1 text-end">{{ \App\Support\Montant::format($radiation->nombre_actions_radiees) }}</td>
                        <td class="py-1 text-end">{{ \App\Support\Montant::format($radiation->montant_total) }}</td>
                        <td class="py-1">
                            @if ($restant <= 0)
                                <span class="px-2 py-0.5 text-xs rounded-full bg-primaire-100 text-primaire-700">{{ __("Payé") }}</span>
                            @elseif ($verse > 0)
                                <span class="px-2 py-0.5 text-xs rounded-full bg-or-100 text-or-700" title="Reste {{ \App\Support\Montant::format($restant) }}&#8239;CFA">
                                    {{ __("Partiel") }}
                                </span>
                            @else
                                <span class="px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-600">{{ __("Non payé") }}</span>
                            @endif
                        </td>
                        <td class="py-1 text-end">
                            @if ($radiation->piece_justificative_path)
                                <a href="{{ \App\Support\Document::lien($radiation, 'piece_justificative_path') }}" target="_blank" class="text-primaire-700 hover:underline text-xs">
                                    {{ __("Pièce →") }}
                                </a>
                            @endif
                        </td>
                        <td class="py-1 text-end">
                            @if (auth()->user()->role !== 'lecture' && $restant > 0 && $compte->politique()?->versement_capital_radiation_possible)
                                <a href="{{ route('comptes.paiement', $compte) }}?source=radiation&radiation_id={{ $radiation->id }}&montant={{ $restant }}&reference={{ $radiation->numero_radiation }}"
                                   wire:navigate class="text-primaire-700 hover:underline text-xs whitespace-nowrap">
                                    {{ __("Verser →") }}
                                </a>
                            @endif
                        </td>
                        <td class="py-1 text-end">
                            <a href="{{ route('radiations.attestation', $radiation) }}" target="_blank" class="text-gray-600 hover:underline text-xs whitespace-nowrap">
                                {{ __("📄 Attestation") }}
                            </a>
                        </td>
                        <td class="py-1 text-end no-underline">
                            @if ($radiation->estAnnulee())
                                <span class="text-xs text-gray-500 no-underline" title="{{ $radiation->motif_annulation }}">
                                    {{ __("Annulée le :date", ['date' => $radiation->annule_le->format('d/m/Y')]) }}
                                </span>
                            @elseif (auth()->user()->role !== 'lecture' && $radiation->peutEtreAnnulee() && $verse <= 0)
                                <button type="button" wire:click="basculerAnnulation({{ $radiation->id }})"
                                        class="text-xs text-red-700 hover:underline whitespace-nowrap">
                                    {{ __("Annuler") }}
                                </button>
                            @endif
                        </td>
                    </tr>

                    {{-- Le motif se saisit sous la ligne : la radiation reste
                         sous les yeux pendant qu'on dit pourquoi on la reprend. --}}
                    @if ($annulationOuverte === $radiation->id)
                        <tr>
                            <td colspan="9" class="bg-red-50 p-4">
                                <label class="text-sm text-gray-700">
                                    {{ __("Motif de l'annulation de :numero", ['numero' => $radiation->numero_radiation]) }}
                                </label>
                                <textarea wire:model="motifAnnulation" rows="2" maxlength="500"
                                          placeholder="{{ __('Ex : saisie erronée, sortie finalement annulée...') }}"
                                          class="w-full border rounded px-3 py-2 mt-1 text-sm"></textarea>
                                @error('motifAnnulation') <span class="text-red-700 text-sm">{{ $message }}</span> @enderror
                                <p class="text-xs text-gray-500 mt-1">
                                    {{ __("Les actions reviendront au compte et le capital porté au solde en repartira.") }}
                                </p>
                                <div class="mt-3 flex items-center gap-3">
                                    <button type="button" wire:click="annuler({{ $radiation->id }})"
                                            wire:loading.attr="disabled" wire:target="annuler"
                                            class="rounded-champ bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 disabled:opacity-50">
                                        {{ __("Confirmer l'annulation") }}
                                    </button>
                                    <button type="button" wire:click="basculerAnnulation({{ $radiation->id }})"
                                            class="text-sm text-gray-600 hover:underline">
                                        {{ __("Y renoncer") }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="9" class="py-4 text-center text-gray-400">{{ __("Aucune radiation enregistrée.") }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-2">{{ $radiations->links() }}</div>
</div>
