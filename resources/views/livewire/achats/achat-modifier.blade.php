<div class="p-4 sm:p-6 lg:p-8 max-w-3xl">
    <a href="{{ route('investisseurs.show', $this->dossier) }}" wire:navigate class="text-sm text-gray-500 hover:underline">{{ __("← Retour au dossier") }}</a>

    {{-- Le titre dit l acte, la ligne dessous dit sur quoi il porte : la même
         disposition que sur les douze autres formulaires. --}}
    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 mt-2 mb-1">{{ __("Corriger les mentions de l'achat") }}</h1>
    <p class="text-sm text-gray-500 mb-6">
        {{ $achat->numero_achat }} · {{ $achat->date_achat->format('d/m/Y') }} ·
        {{ $this->dossier->nom_affiche }} · {{ $this->dossier->identifiant_externe }}
    </p>

    {{-- Ce que cet écran ne touchera pas, dit avant d'ouvrir le formulaire :
         c'est la question que se pose quiconque arrive ici pour rattraper une
         erreur de montant. --}}
    <div class="bg-gray-50 border border-gray-200 rounded-carte p-5 mb-6">
        <h2 class="font-semibold text-gray-800 mb-1">{{ __("Ce qui reste figé") }}</h2>
        <p class="text-sm text-gray-600 mb-4">
            {{ __("Les actions, le prix et la date ont servi au calcul des dividendes déjà versés et à l'attestation déjà remise. Une erreur sur ces montants se reprend par une radiation ou un ajustement, qui laissent une trace.") }}
        </p>
        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
            <div>
                <dt class="text-gray-500">{{ __("Type") }}</dt>
                <dd class="font-medium text-gray-800">{{ __(\App\Support\Libelles::typeAchat($achat->type_achat)) }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">{{ __("Actions") }}</dt>
                <dd class="font-medium text-gray-800">{{ \App\Support\Montant::format($achat->nombre_actions) }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">{{ __("Prix unitaire") }}</dt>
                <dd class="font-medium text-gray-800"><bdi class="whitespace-nowrap">{{ \App\Support\Montant::avecDevise($achat->prix_unitaire) }}</bdi></dd>
            </div>
            <div>
                <dt class="text-gray-500">{{ __("Montant") }}</dt>
                <dd class="font-medium text-gray-800"><bdi class="whitespace-nowrap">{{ \App\Support\Montant::avecDevise($achat->montant) }}</bdi></dd>
            </div>
        </dl>
    </div>

    <form wire:submit="enregistrer" class="space-y-6">

        <div class="bg-white border rounded-carte p-5">
            <h2 class="font-semibold text-gray-800 mb-4">{{ __("Paiement") }}</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm text-gray-600">{{ __("Mode de paiement") }}</label>
                    {{-- La plupart des achats repris de l'ancienne application
                         n'en portent aucun : « non précisé » est une réponse, et
                         la première de la liste, pour qu'ouvrir cet écran
                         n'invente rien. --}}
                    <select wire:model="mode_paiement" class="w-full border rounded px-3 py-2">
                        <option value="">{{ __("Non précisé") }}</option>
                        @foreach ($this->modesProposes as $mode)
                            <option value="{{ $mode }}">{{ __($mode) }}</option>
                        @endforeach
                    </select>
                    @error('mode_paiement') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="text-sm text-gray-600">{{ __("Référence de la facture") }}</label>
                    <input type="text" wire:model="reference_facture" class="w-full border rounded px-3 py-2">
                    @error('reference_facture') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="mt-4">
                <label class="text-sm text-gray-600">{{ __("Factures et reçus") }}</label>

                {{-- Les pièces déjà jointes, chacune avec son nom d'origine et
                     son poids : on sait ce qu'on ouvre avant de cliquer. --}}
                @forelse ($achat->pieces as $piece)
                    <div class="mt-2 flex items-center gap-3 rounded-champ border border-gray-200 px-3 py-2">
                        <span class="rounded bg-gray-100 px-2 py-0.5 font-mono text-xs text-gray-600">{{ $piece->extension() }}</span>
                        <a href="{{ \App\Support\Document::lien($piece, 'fichier_path') }}" target="_blank"
                           class="flex-1 truncate text-sm text-primaire-700 hover:underline">
                            {{ $piece->nom_fichier }}
                        </a>
                        <span class="text-xs text-gray-400 whitespace-nowrap">{{ $piece->tailleLisible() }}</span>
                        <button type="button" wire:click="retirerPiece({{ $piece->id }})"
                                wire:confirm="{{ __('Retirer :fichier ?', ['fichier' => $piece->nom_fichier]) }}"
                                class="text-xs text-red-700 hover:underline whitespace-nowrap">
                            {{ __("Retirer") }}
                        </button>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 mt-1">{{ __("Aucune pièce jointe pour l'instant.") }}</p>
                @endforelse

                <x-champ-fichier model="factures_upload" accept="image/*,.pdf" multiple class="mt-3" />
                <p class="text-xs text-gray-400 mt-1">
                    {{ __("JPG, PNG ou PDF, 5 Mo au plus par fichier, dix au plus. Les nouveaux s'ajoutent à ceux déjà là.") }}
                </p>
                <div wire:loading wire:target="factures_upload" class="text-xs text-gray-500 mt-1">{{ __("Envoi en cours...") }}</div>
                @error('factures_upload') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                @error('factures_upload.*') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
            </div>
        </div>

        @if ($achat->estUnPresent())
            {{-- Les mentions d'un présent : qui est honoré, et à quel titre. Le
                 motif (hommage ou cadeau) n'est pas ici — il décide du compte
                 crédité et de la formule de l'attestation. --}}
            <div class="bg-white border rounded-carte p-5">
                <h2 class="font-semibold text-gray-800 mb-1">{{ __("Mentions du présent") }}</h2>
                <p class="text-sm text-gray-500 mb-4">
                    {{ __(":formule — telle que l'attestation la portera.", ['formule' => $achat->formulePresentMajuscule()]) }}
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm text-gray-600">
                            {{ $achat->estEnMemoire() ? __("Nom et prénom du défunt") : __("Nom et prénom du bénéficiaire") }}
                        </label>
                        <input type="text" wire:model="present_pour" maxlength="150" class="w-full border rounded px-3 py-2 mt-1">
                        @error('present_pour') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="text-sm text-gray-600">
                            {{ __("Lien avec :donateur", ["donateur" => $this->dossier->nomAffiche()]) }}
                            <span class="text-gray-400">{{ __("(facultatif)") }}</span>
                        </label>
                        {{-- Les mêmes suggestions qu'à la saisie, et en français :
                             ce lien est recopié tel quel sur l'attestation. --}}
                        <input type="text" wire:model="lien_avec_donateur" maxlength="100" list="liens-present"
                               placeholder="{{ __('Ex :') }} Père, Mère, Épouse, Frère, Ami..."
                               class="w-full border rounded px-3 py-2 mt-1">
                        <datalist id="liens-present">
                            @foreach (['Père', 'Mère', 'Époux', 'Épouse', 'Frère', 'Sœur', 'Fils', 'Fille', 'Oncle', 'Tante', 'Grand-père', 'Grand-mère', 'Ami'] as $lien)
                                <option value="{{ $lien }}"></option>
                            @endforeach
                        </datalist>
                        @error('lien_avec_donateur') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                        <p class="text-xs text-gray-500 mt-1">
                            {{ __("Laissez vide s'il n'y a pas de lien de parenté.") }}
                        </p>
                    </div>
                </div>
            </div>
        @endif

        <div class="bg-white border rounded-carte p-5">
            <h2 class="font-semibold text-gray-800 mb-4">{{ __("Observation") }}</h2>

            @if ($this->observationFigee)
                {{-- Phrase écrite par l'application, et traduite à l'affichage :
                     la récrire à la main la figerait dans une seule langue et
                     effacerait la trace de l'acte qui l'a produite. --}}
                <p class="text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-champ px-3 py-2">
                    {{ $achat->observation_affichee }}
                </p>
                <p class="text-xs text-gray-400 mt-2">
                    {{ __("Cette observation a été écrite par la plateforme au moment de l'opération. Elle n'est pas modifiable.") }}
                </p>
            @else
                <textarea wire:model="observations" rows="3" class="w-full border rounded px-3 py-2"></textarea>
                @error('observations') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
            @endif
        </div>

        <div class="flex items-center gap-3">
            <button type="submit"
                    wire:loading.attr="disabled" wire:target="enregistrer,factures_upload"
                    class="bg-primaire-700 text-white rounded-champ px-5 py-2.5 hover:bg-primaire-800 disabled:opacity-50">
                {{ __("Enregistrer la correction") }}
            </button>
            <a href="{{ route('investisseurs.show', $this->dossier) }}" wire:navigate class="text-sm text-gray-500 hover:underline">
                {{ __("Revenir sans enregistrer") }}
            </a>
        </div>
    </form>

    {{-- Le changement de catégorie. Hors du formulaire, comme l'annulation :
         il déplace l'achat d'un compte à l'autre, ce n'est pas une mention. --}}
    <div class="mt-10 border-t pt-6">
        <h2 class="font-semibold text-gray-800 mb-1">
            {{ $this->categorieCible === 'waqf' ? __("Passer cet achat en waqf") : __("Passer cet achat en commercial") }}
        </h2>

        @if ($this->refusCategorie === null)
            <p class="text-sm text-gray-600 mb-4">
                {{ __("Pour un achat saisi dans la mauvaise catégorie. Il quitte le compte :origine pour le compte :cible de :investisseur, avec son numéro, sa date, ses actions et ses reçus. Le compte :cible est ouvert s'il n'existe pas encore.", [
                    'origine' => $achat->compte->numero_compte,
                    'cible' => $this->dossier->identifiant_externe . ($this->categorieCible === 'waqf' ? '-WAQF' : '-COM'),
                    'investisseur' => $this->dossier->nom_affiche,
                ]) }}
            </p>

            @if (! $categorieOuverte)
                <button type="button" wire:click="basculerCategorie"
                        class="rounded-champ border border-primaire-300 px-4 py-2 text-sm font-semibold text-primaire-700 transition hover:bg-primaire-50">
                    {{ __("Changer de catégorie") }}
                </button>
            @else
                <div class="rounded-carte border border-primaire-200 bg-primaire-50 p-5">
                    <label class="text-sm text-gray-700">{{ __("Motif du changement") }}</label>
                    <textarea wire:model="motifCategorie" rows="2" maxlength="500"
                              placeholder="{{ __('Ex : saisi en commercial au lieu de waqf') }}"
                              class="w-full border rounded px-3 py-2 mt-1"></textarea>
                    @error('motifCategorie') <span class="text-red-700 text-sm">{{ $message }}</span> @enderror

                    <div class="mt-3 flex items-center gap-3">
                        <button type="button" wire:click="changerCategorie" wire:loading.attr="disabled" wire:target="changerCategorie"
                                class="rounded-champ bg-primaire-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-primaire-800 disabled:opacity-50">
                            {{ $this->categorieCible === 'waqf' ? __("Confirmer le passage en waqf") : __("Confirmer le passage en commercial") }}
                        </button>
                        <button type="button" wire:click="basculerCategorie" class="text-sm text-gray-600 hover:underline">
                            {{ __("Y renoncer") }}
                        </button>
                    </div>
                </div>
            @endif
        @else
            <p class="rounded-champ border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">
                {{ $this->refusCategorie }}
            </p>
        @endif
    </div>

    {{-- L'annulation de l'achat. Hors du formulaire : ce n'est pas une
         correction de plus, c'est le retrait de l'opération, et les deux ne
         doivent pas se confondre sous un même bouton. --}}
    <div class="mt-10 border-t pt-6">
        <h2 class="font-semibold text-gray-800 mb-1">{{ __("Annuler cet achat") }}</h2>

        @if ($this->peutAnnuler)
            <p class="text-sm text-gray-600 mb-4">
                {{ __("Les actions cesseront de compter et l'argent sorti du solde y reviendra. L'achat restera lisible dans l'historique, barré, avec votre motif.") }}
            </p>

            @if (! $annulationOuverte)
                <button type="button" wire:click="basculerAnnulation"
                        class="rounded-champ border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-50">
                    {{ __("Annuler cet achat") }}
                </button>
            @else
                <div class="rounded-carte border border-red-200 bg-red-50 p-5">
                    <label class="text-sm text-gray-700">{{ __("Motif de l'annulation") }}</label>
                    <textarea wire:model="motifAnnulation" rows="2" maxlength="500"
                              placeholder="{{ __('Ex : saisi deux fois, versement jamais reçu...') }}"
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
            {{-- Gris, pas rouge : ce n'est pas un refus, c'est un fait. --}}
            <p class="rounded-champ border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">
                {{ $this->raisonDuVerrou }}
            </p>
        @endif
    </div>
</div>
