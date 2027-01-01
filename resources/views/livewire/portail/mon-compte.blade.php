<div class="p-4 sm:p-6 lg:p-8">
    @if (! $investisseur)
        <div class="bg-or-50 border border-or-300 rounded-champ p-4 text-sm text-or-700">
            {{ __("Votre compte n'est relié à aucun dossier investisseur. Contactez votre gestionnaire.") }}
        </div>
    @else
        <x-surtitre>{{ __('Mon espace') }}</x-surtitre>
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 mb-1">
            {{ __("Bonjour :prenom", ["prenom" => $investisseur->nomDAppel()]) }}
        </h1>
        <p class="text-sm text-gray-500 mb-6 font-mono">{{ $investisseur->identifiant_externe }}</p>

        {{--
            Le bandeau donne la position compte par compte : le nombre
            d'actions, ce qu'elles valent au prix de la catégorie, et le solde.
            Un total mêlerait des actions commerciales, qui appartiennent à
            l'investisseur, et des actions waqf, qui ne lui confèrent aucun
            droit patrimonial : chaque compte se lit donc pour lui-même.

            La devise est dans l'étiquette, une fois par colonne : accolée à
            chaque montant, elle le faisait passer à la ligne dès que la place
            manquait.
        --}}
        <div class="mb-6 overflow-hidden rounded-carte bg-nuit-900 shadow-sm">
            {{-- L'en-tête au-dessus, les comptes sur toute la largeur : côte à
                 côte, trois montants par ligne se chevauchaient dès que l'écran
                 n'était pas très large. --}}
            <div class="flex flex-col gap-5 p-6">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <x-surtitre class="w-full text-white/40">{{ __("Position") }}</x-surtitre>
                    <p class="text-lg font-bold text-white">{{ __("Ce que je détiens") }}</p>
                    <p class="text-sm text-white/60">
                        {{ __(":nombre compte(s)", ['nombre' => $comptesEnrichis->count()]) }}
                    </p>
                </div>

                <div class="divide-y divide-white/10 border-t border-white/10">
                    @foreach ($comptesEnrichis as $item)
                        <div class="grid grid-cols-[auto_minmax(0,1fr)_minmax(0,1fr)] gap-x-5 gap-y-3 py-4 last:pb-0 md:grid-cols-[9rem_minmax(0,0.6fr)_minmax(0,1fr)_minmax(0,1fr)] md:items-start md:gap-6">
                            <div class="col-span-3 md:col-span-1">
                                <p class="text-sm font-semibold text-white">{{ __(\App\Support\Libelles::categorie($item['compte']->categorie)) }}</p>
                                <p class="font-mono text-xs text-white/50">{{ $item['compte']->numero_compte }}</p>
                            </div>
                            <div class="min-w-0">
                                <x-chiffre-bandeau :etiquette="__('Actions')"
                                                   :valeur="\App\Support\Montant::format($item['nombre_actions'])" />
                            </div>
                            <div class="min-w-0">
                                <x-chiffre-bandeau :etiquette="__('Valeur') . ' (' . \App\Support\Montant::DEVISE . ')'"
                                                   :valeur="\App\Support\Montant::format($item['valeur'])" />
                            </div>
                            <div class="min-w-0">
                                <x-chiffre-bandeau :etiquette="__('Solde') . ' (' . \App\Support\Montant::DEVISE . ')'"
                                                   :valeur="\App\Support\Montant::format($item['solde'])"
                                                   :accent="true" />
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        @forelse ($comptesEnrichis as $item)
            <div class="bg-white border rounded-carte p-5 mb-4">
                <div class="flex flex-wrap items-center gap-3 mb-4">
                    <span class="px-2 py-1 text-xs font-semibold rounded {{ $item['compte']->categorie === 'commercial' ? 'bg-primaire-100 text-primaire-800' : 'bg-nuit-900 text-primaire-100' }}">
                        {{ __(\App\Support\Libelles::categorie($item['compte']->categorie)) }}
                    </span>
                    <span class="font-mono text-sm text-gray-500">{{ $item['compte']->numero_compte }}</span>
                    <span class="text-xs px-2 py-1 rounded-full {{ $item['compte']->reinvestissement_auto ? 'bg-primaire-100 text-primaire-700' : 'bg-gray-100 text-gray-600' }}">
                        {{ __("Réinvestissement auto") }} : {{ $item['compte']->reinvestissement_auto ? __('Oui') : __('Non') }}
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-6 mb-4">
                    <div>
                        <div class="text-xs text-gray-500 uppercase">{{ __("Actions détenues") }}</div>
                        <div class="text-2xl font-semibold text-gray-800">{{ \App\Support\Montant::format($item['nombre_actions']) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-gray-500 uppercase">{{ __("Solde du compte") }}</div>
                        <div class="text-2xl font-semibold text-primaire-700">{{ \App\Support\Montant::format($item['solde']) }}&#8239;CFA</div>
                    </div>
                </div>

                @if ($item['achats']->isNotEmpty())
                    <div class="mb-4">
                        <div class="text-xs text-gray-500 uppercase mb-2">{{ __("Mes achats") }}</div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm min-w-[420px]">
                                <thead class="text-start text-gray-500">
                                    <tr>
                                        <th class="py-1">{{ __("Date") }}</th>
                                        <th class="py-1 text-end">{{ __("Actions") }}</th>
                                        <th class="py-1 text-end">{{ __("Montant") }}</th>
                                        <th class="py-1"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    @foreach ($item['achats'] as $achat)
                                        <tr>
                                            <td class="py-1">{{ $achat->date_achat->format('d/m/Y') }}</td>
                                            <td class="py-1 text-end">{{ \App\Support\Montant::format($achat->nombre_actions) }}</td>
                                            <td class="py-1 text-end">{{ \App\Support\Montant::format($achat->montant) }}</td>
                                            <td class="py-1 text-end">
                                                <a href="{{ route('achats.attestation', $achat) }}" target="_blank" class="text-gray-600 hover:underline text-xs whitespace-nowrap">
                                                    {{ __("📄 Attestation") }}
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if ($item['dernieres_ecritures']->isNotEmpty())
                    <div class="overflow-x-auto">
                        <div class="text-xs text-gray-500 uppercase mb-2">{{ __("Derniers mouvements") }}</div>
                        <table class="w-full text-sm min-w-[420px]">
                            <thead class="text-start text-gray-500">
                                <tr>
                                    <th class="py-1">{{ __("Date") }}</th>
                                    <th class="py-1">{{ __("Type") }}</th>
                                    <th class="py-1 text-end">{{ __("Montant") }}</th>
                                    <th class="py-1"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach ($item['dernieres_ecritures'] as $ecriture)
                                    <tr>
                                        <td class="py-1">{{ $ecriture->date_ecriture->format('d/m/Y') }}</td>
                                        <td class="py-1">{{ __(\App\Support\Libelles::typeEcriture($ecriture->type_ecriture)) }}</td>
                                        <td class="py-1 text-end {{ $ecriture->montant >= 0 ? 'text-primaire-700' : 'text-red-600' }}">
                                            {{ $ecriture->montant >= 0 ? '+' : '' }}{{ \App\Support\Montant::format($ecriture->montant) }}
                                        </td>
                                        <td class="py-1 text-end">
                                            @if ($ecriture->type_ecriture === 'paiement')
                                                <a href="{{ route('ecritures.attestation', $ecriture) }}" target="_blank" class="text-gray-600 hover:underline text-xs whitespace-nowrap">
                                                    {{ __("📄 Attestation") }}
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @empty
            <div class="bg-white border rounded-carte p-8 text-center text-gray-400">
                {{ __("Aucun compte d'investissement pour l'instant.") }}
            </div>
        @endforelse

        {{--
            Le relevé descend en bas, comme sur la fiche : on le prend en partant,
            une fois qu'on a vu où on en est. Le choix des dates, lui, a déménagé
            sur « Mes relevés » : il y a le mois par mois à côté de lui, et le
            demander ici obligeait à deviner les bornes du mois qu'on cherche.
        --}}
        <div class="mt-8 border-t border-gray-200 pt-6">
            <x-surtitre>{{ __("Relevé de compte") }}</x-surtitre>
            <a href="{{ route('portail.releves.index') }}"
               class="mt-2 inline-flex items-center gap-2 rounded-champ border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                <x-icone nom="releves" class="h-5 w-5 shrink-0 text-primaire-700" />
                {{ __("Voir mes relevés mensuels") }}
            </a>
            <p class="mt-1 text-xs text-gray-400">
                {{ __("Un relevé par mois, à ouvrir ou à télécharger.") }}
            </p>
        </div>
    @endif
</div>
