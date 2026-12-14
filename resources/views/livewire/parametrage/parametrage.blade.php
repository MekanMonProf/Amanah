<div class="p-4 sm:p-6 lg:p-8 max-w-6xl">
    <div class="mb-6">
        <x-surtitre>{{ __('Administration') }}</x-surtitre>
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">{{ __("Paramétrage") }}</h1>
        <p class="text-sm text-gray-500">{{ __("Ce que chaque rôle peut faire, et ce qu'un dossier doit contenir.") }}</p>
    </div>

    @if (session('succes_parametrage'))
        <div class="mb-4 text-sm text-primaire-800 bg-primaire-50 border border-primaire-200 rounded-champ px-4 py-3">
            ✓ {{ session('succes_parametrage') }}
        </div>
    @endif

    @if (session('info_parametrage'))
        <div class="mb-4 text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-champ px-4 py-3">
            {{ session('info_parametrage') }}
        </div>
    @endif

    <div class="flex flex-wrap gap-2 mb-5 border-b">
        <button type="button" wire:click="changerOnglet('droits')"
                class="px-4 py-2 text-sm -mb-px border-b-2 {{ $onglet === 'droits' ? 'border-primaire-600 text-primaire-700 font-medium' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            {{ __("Accès aux modules") }}
        </button>
        <button type="button" wire:click="changerOnglet('comptes')"
                class="px-4 py-2 text-sm -mb-px border-b-2 {{ $onglet === 'comptes' ? 'border-primaire-600 text-primaire-700 font-medium' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            {{ __("Comptes utilisateurs") }}
        </button>
        <button type="button" wire:click="changerOnglet('financiers')"
                class="px-4 py-2 text-sm -mb-px border-b-2 {{ $onglet === 'financiers' ? 'border-primaire-600 text-primaire-700 font-medium' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            {{ __("Paramètres financiers") }}
        </button>
        <button type="button" wire:click="changerOnglet('champs')"
                class="px-4 py-2 text-sm -mb-px border-b-2 {{ $onglet === 'champs' ? 'border-primaire-600 text-primaire-700 font-medium' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            {{ __("Champs du dossier") }}
        </button>
        <button type="button" wire:click="changerOnglet('societe')"
                class="px-4 py-2 text-sm -mb-px border-b-2 {{ $onglet === 'societe' ? 'border-primaire-600 text-primaire-700 font-medium' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            {{ __("La société") }}
        </button>
        <button type="button" wire:click="changerOnglet('aide')"
                class="inline-flex items-center gap-2 px-4 py-2 text-sm -mb-px border-b-2 {{ $onglet === 'aide' ? 'border-primaire-600 text-primaire-700 font-medium' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            {{ __("Aide et support") }}
            {{-- Le meme chiffre que le menu, pose sur l'onglet qui le porte :
                 une pastille qui annonce un travail doit dire ou il est. --}}
            @if ($demandesSupportOuvertes > 0)
                <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-or-500 px-1.5 py-0.5 text-xs font-semibold text-nuit-900">
                    <span aria-hidden="true">{{ $demandesSupportOuvertes }}</span>
                    <span class="sr-only">{{ __(':nombre demande(s) de support à traiter', ['nombre' => $demandesSupportOuvertes]) }}</span>
                </span>
            @endif
        </button>
    </div>

    @if ($onglet === 'droits')
        <form wire:submit="enregistrerDroits" class="bg-white border rounded-carte">
            <div class="p-5 border-b">
                <h2 class="font-semibold text-gray-800">{{ __("Accès aux modules") }}</h2>
                <p class="mt-1 text-sm text-gray-500">
                    {{ __("« Lecture » donne le droit de consulter, « Écriture » celui de modifier. Un rôle sans accès ne voit pas l'entrée dans le menu et ne peut pas atteindre la page, même par son adresse.") }}
                </p>
            </div>

            {{-- Le tableau déborde sur un écran étroit : il défile dans son propre
                 cadre plutôt que de pousser la page entière de côté. --}}
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-gray-50 text-xs text-gray-500 uppercase">
                            <th class="text-start font-medium p-3 min-w-56">{{ __("Module") }}</th>
                            @foreach ($roles as $role)
                                <th class="text-start font-medium p-3 min-w-36">{{ __(\App\Support\Modules::libelleRole($role)) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($modules as $code => $module)
                            <tr>
                                <td class="p-3 align-top">
                                    <div class="font-medium text-gray-800">{{ __($module['libelle']) }}</div>
                                    <div class="text-xs text-gray-500">{{ __($module['portee']) }}</div>
                                </td>
                                @foreach ($roles as $role)
                                    <td class="p-3 align-top">
                                        @if ($this->estFigee($role, $code))
                                            <div class="text-xs text-gray-500 border border-dashed rounded px-2 py-2">
                                                {{ __("Écriture") }}
                                                <div class="mt-0.5">{{ __("non modifiable") }}</div>
                                            </div>
                                        @else
                                            <select wire:model="grille.{{ $role }}.{{ $code }}"
                                                    class="w-full border rounded px-2 py-1.5 text-sm">
                                                @foreach (\App\Support\Modules::niveauxPossibles($code) as $niveau)
                                                    <option value="{{ $niveau }}">{{ __(\App\Support\Modules::libelleNiveau($niveau)) }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-5 border-t flex flex-wrap items-center gap-3">
                <button type="submit" class="text-sm text-white bg-primaire-600 rounded-champ px-4 py-2 hover:bg-primaire-700">
                    {{ __("Enregistrer les droits") }}
                </button>
                <span class="text-xs text-gray-500">
                    {{ __("L'administrateur garde toujours l'accès au paramétrage : sans cela, une grille mal réglée ne se rattraperait plus depuis l'application.") }}
                </span>
            </div>
        </form>
    @elseif ($onglet === 'comptes')
        <livewire:parametrage.comptes-utilisateurs />
    @elseif ($onglet === 'financiers')
        <livewire:parametrage.parametres-financiers />
    @elseif ($onglet === 'societe')
        <livewire:parametrage.societe />
    @elseif ($onglet === 'aide')
        <livewire:parametrage.aide-et-support />
    @else
        <livewire:parametrage.champs-dossier />
    @endif
</div>
