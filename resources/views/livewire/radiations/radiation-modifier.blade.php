<div class="p-4 sm:p-6 lg:p-8 max-w-3xl">
    <a href="{{ route('investisseurs.show', $this->dossier) }}" wire:navigate class="text-sm text-gray-500 hover:underline">{{ __("← Retour au dossier") }}</a>

    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 mt-2 mb-1">{{ __("Corriger les mentions de la radiation") }}</h1>
    <p class="text-sm text-gray-500 mb-6">
        {{ $radiation->numero_radiation }} · {{ $radiation->date_radiation->format('d/m/Y') }} ·
        {{ $this->dossier->nom_affiche }} · {{ $this->dossier->identifiant_externe }}
    </p>

    {{-- Ce que cet écran ne touchera pas, dit d'emblée : c'est la question de
         quiconque arrive ici pour rattraper une erreur de nombre. --}}
    <div class="bg-gray-50 border border-gray-200 rounded-carte p-5 mb-6">
        <h2 class="font-semibold text-gray-800 mb-1">{{ __("Ce qui reste figé") }}</h2>
        <p class="text-sm text-gray-600 mb-4">
            {{ __("Les actions radiées, le prix et la date ont réduit les dividendes des mois suivants et fondé l'attestation. Une erreur sur ces montants se reprend en annulant la radiation, puis en la saisissant de nouveau.") }}
        </p>
        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
            <div>
                <dt class="text-gray-500">{{ __("Actions radiées") }}</dt>
                <dd class="font-medium text-gray-800">{{ \App\Support\Montant::format($radiation->nombre_actions_radiees) }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">{{ __("Prix unitaire") }}</dt>
                <dd class="font-medium text-gray-800"><bdi class="whitespace-nowrap">{{ \App\Support\Montant::avecDevise($radiation->prix_unitaire_action) }}</bdi></dd>
            </div>
            <div>
                <dt class="text-gray-500">{{ __("Capital") }}</dt>
                <dd class="font-medium text-gray-800"><bdi class="whitespace-nowrap">{{ \App\Support\Montant::avecDevise($radiation->montant_total) }}</bdi></dd>
            </div>
            <div>
                <dt class="text-gray-500">{{ __("Déjà versé") }}</dt>
                <dd class="font-medium text-gray-800"><bdi class="whitespace-nowrap">{{ \App\Support\Montant::avecDevise($this->montantVerse) }}</bdi></dd>
            </div>
        </dl>
    </div>

    <form wire:submit="enregistrer" class="space-y-6">

        <div class="bg-white border rounded-carte p-5">
            <h2 class="font-semibold text-gray-800 mb-4">{{ __("Versement") }}</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm text-gray-600">{{ __("Référence") }}</label>
                    <input type="text" wire:model="reference_facture" maxlength="100" class="w-full border rounded px-3 py-2">
                    @error('reference_facture') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="text-sm text-gray-600">{{ __("Mois prévu pour le versement") }}</label>
                    <input type="month" wire:model="mois_previsionnel_paiement" class="w-full border rounded px-3 py-2">
                    @error('mois_previsionnel_paiement') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="mt-4">
                <label class="text-sm text-gray-600">{{ __("Pièce justificative") }}</label>

                @if ($link = \App\Support\Document::lien($radiation, 'piece_justificative_path'))
                    <p class="text-sm text-gray-500 mt-1">
                        {{ __("Pièce actuelle :") }}
                        <a href="{{ $link }}" target="_blank" class="text-primaire-700 hover:underline">{{ __("l'ouvrir →") }}</a>
                    </p>
                @else
                    <p class="text-sm text-gray-500 mt-1">{{ __("Aucune pièce jointe pour l'instant.") }}</p>
                @endif

                <x-champ-fichier model="piece_upload" accept="image/*,.pdf" class="mt-2" />
                <p class="text-xs text-gray-400 mt-1">
                    {{ __("JPG, PNG ou PDF, 5 Mo au plus. Un nouvel envoi remplace la pièce affichée ; l'ancienne reste archivée.") }}
                </p>
                <div wire:loading wire:target="piece_upload" class="text-xs text-gray-500 mt-1">{{ __("Envoi en cours...") }}</div>
                @error('piece_upload') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
            </div>
        </div>

        @if ($this->rachatModifiable)
            <div class="bg-white border rounded-carte p-5">
                @if ($this->verrouRachat)
                    <h2 class="font-semibold text-gray-800 mb-1">{{ __("Rachat par le Waqf Dolel Xamxam") }}</h2>
                    <p class="text-sm text-gray-700">
                        {{ __(\App\Support\RachatParLeWaqf::MODES[$radiation->mode_rachat ?? 'apres_delai']) }}
                        — {{ $radiation->rachat->numero_achat }}, {{ __("le :date", ['date' => $radiation->rachat->date_achat->format('d/m/Y')]) }}
                    </p>
                    <p class="mt-2 rounded-champ border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">{{ $this->verrouRachat }}</p>
                @else
                    <x-choix-rachat :date-radiation="$radiation->date_radiation" :choisi="$mode_rachat" />
                    @if ($radiation->rachat)
                        <p class="text-xs text-gray-500 mt-2">
                            {{ __("Rachat en place : :numero, le :date.", ['numero' => $radiation->rachat->numero_achat, 'date' => $radiation->rachat->date_achat->format('d/m/Y')]) }}
                        </p>
                    @endif
                @endif
            </div>
        @endif

        <div class="bg-white border rounded-carte p-5">
            <h2 class="font-semibold text-gray-800 mb-4">{{ __("Observation") }}</h2>

            @if ($this->observationFigee)
                <p class="text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-champ px-3 py-2">
                    {{ $radiation->observation_affichee }}
                </p>
                <p class="text-xs text-gray-400 mt-2">
                    {{ __("Cette observation a été écrite par la plateforme au moment de l'opération. Elle n'est pas modifiable.") }}
                </p>
            @else
                <textarea wire:model="observations" rows="3" maxlength="1000" class="w-full border rounded px-3 py-2"></textarea>
                @error('observations') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
            @endif
        </div>

        <div class="flex items-center gap-3">
            <button type="submit"
                    wire:loading.attr="disabled" wire:target="enregistrer,piece_upload"
                    class="bg-primaire-700 text-white rounded-champ px-5 py-2.5 hover:bg-primaire-800 disabled:opacity-50">
                {{ __("Enregistrer la correction") }}
            </button>
            <a href="{{ route('investisseurs.show', $this->dossier) }}" wire:navigate class="text-sm text-gray-500 hover:underline">
                {{ __("Revenir sans enregistrer") }}
            </a>
        </div>
    </form>

    {{-- L'annulation, hors du formulaire : ce n'est pas une correction de
         plus, c'est le retrait de l'opération. --}}
    <div class="mt-10 border-t pt-6">
        <h2 class="font-semibold text-gray-800 mb-1">{{ __("Annuler cette radiation") }}</h2>

        @if ($this->peutAnnuler)
            <p class="text-sm text-gray-600 mb-4">
                {{ __("Les actions reviendront au compte et le capital porté au solde en repartira.") }}
                @if ($radiation->rachat)
                    {{ __("Le rachat :numero par le Waqf sera annulé avec elle.", ['numero' => $radiation->rachat->numero_achat]) }}
                @endif
            </p>

            @if (! $annulationOuverte)
                <button type="button" wire:click="basculerAnnulation"
                        class="rounded-champ border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-50">
                    {{ __("Annuler cette radiation") }}
                </button>
            @else
                <div class="rounded-carte border border-red-200 bg-red-50 p-5">
                    <label class="text-sm text-gray-700">{{ __("Motif de l'annulation") }}</label>
                    <textarea wire:model="motifAnnulation" rows="2" maxlength="500"
                              placeholder="{{ __('Ex : saisie erronée, sortie finalement annulée...') }}"
                              class="w-full border rounded px-3 py-2 mt-1"></textarea>
                    @error('motifAnnulation') <span class="text-red-700 text-sm">{{ $message }}</span> @enderror

                    <div class="mt-3 flex items-center gap-3">
                        <button type="button" wire:click="annuler" wire:loading.attr="disabled" wire:target="annuler"
                                class="rounded-champ bg-red-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800 disabled:opacity-50">
                            {{ __("Confirmer l'annulation") }}
                        </button>
                        <button type="button" wire:click="basculerAnnulation" class="text-sm text-gray-600 hover:underline">
                            {{ __("Y renoncer") }}
                        </button>
                    </div>
                </div>
            @endif
        @else
            <p class="rounded-champ border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">
                {{ $this->raisonDuVerrou }}
            </p>
        @endif
    </div>
</div>
