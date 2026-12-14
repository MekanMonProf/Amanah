<?php

use App\Livewire\Actions\Logout;
use App\Support\Navigation;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }

    public function with(): array
    {
        return ['groupes' => Navigation::groupes(auth()->user())];
    }
}; ?>

{{--
    Barre latérale. Le repli (mode icônes) n'existe qu'à partir de `lg` : en
    dessous, la barre est un tiroir qui se superpose à la page, toujours déplié.
    `replie` et `ouvert` sont portés par la coquille de layouts/app.blade.php.
--}}
<aside class="barre-laterale fixed inset-y-0 start-0 z-40 flex w-64 flex-col border-e border-nuit-800
              bg-nuit-900 transition-[width,transform] duration-200 ease-out"
       :class="[
           replie ? 'lg:w-16 barre-repliee' : 'lg:w-64',
           ouvert && 'barre-ouverte',
       ]">

    {{-- En-tête : logo, et le bouton qui replie la barre sur les grands écrans --}}
    <div class="flex h-20 shrink-0 items-center gap-2 border-b border-white/10 px-3">
        {{--
            Les deux marques à même la barre, sans cadre.

            Elles sont dessinées en vert foncé et perdent du contraste sur ce
            fond. On les éclaircit donc au lieu de les poser sur du blanc : le
            filtre relève la luminosité et la saturation du tracé, sans toucher
            à la transparence ni à la forme. Le vert reste un vert, en plus clair.
        --}}
        <div class="mx-auto flex min-w-0 items-center gap-3">
            <a href="{{ auth()->user()->role === 'investisseur' ? route('portail.mon-compte') : route('dashboard') }}"
               wire:navigate class="flex items-center" title="{{ __('AMANAH — accueil') }}">
                <x-application-logo class="logo-barre logo-clair h-20 transition-[height] duration-200" />
            </a>

            {{-- Repliée, la barre fait quatre rems : il n'y a place que pour une marque. --}}
            <span class="logo-second h-10 w-px shrink-0 bg-white/20" aria-hidden="true"></span>

            <a href="https://www.waqfdolelxamxam.sn" target="_blank" rel="noopener noreferrer"
               class="logo-second flex items-center" title="{{ __('Waqf Dolel Xamxam — ouvrir le site public') }}">
                <img src="{{ asset('images/logo_waqf-petit.png') }}" alt="{{ __('Waqf Dolel Xamxam') }}"
                     class="logo-barre logo-clair h-14 w-auto object-contain transition-[height] duration-200">
            </a>
        </div>

        <button type="button" x-on:click="replie = !replie"
                class="hidden shrink-0 rounded-champ p-2 text-white/50 hover:bg-white/10 hover:text-white lg:block"
                :aria-label="replie ? @js(__('Déplier le menu')) : @js(__('Replier le menu'))"
                :title="replie ? @js(__('Déplier le menu')) : @js(__('Replier le menu'))">
            <svg class="h-5 w-5 rtl:-scale-x-100" :class="replie && 'rotate-180'" fill="none" viewBox="0 0 24 24"
                 stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18.75 19.5l-7.5-7.5 7.5-7.5m-6 15L5.25 12l7.5-7.5" />
            </svg>
        </button>

        {{-- Fermeture du tiroir, sur mobile uniquement --}}
        <button type="button" x-on:click="ouvert = false"
                class="shrink-0 rounded-champ p-2 text-white/50 hover:bg-white/10 hover:text-white lg:hidden"
                aria-label="{{ __("Fermer le menu") }}">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4" aria-label="{{ __("Navigation principale") }}">
        @foreach ($groupes as $groupe)
            <div class="space-y-1">
                @if ($groupe['libelle'])
                    <p class="etiquette px-3 pb-1 text-xs font-semibold uppercase tracking-wider text-white/40">
                        {{ __($groupe['libelle']) }}
                    </p>
                    {{-- En mode replié, un simple filet remplace l'intitulé du groupe --}}
                    <div class="separateur-groupe mx-3 hidden border-t border-white/10 pb-1"></div>
                @endif

                @foreach ($groupe['entrees'] as $entree)
                    @php($actif = \App\Support\Navigation::estActive($entree))
                    <a href="{{ route($entree['route'], $entree['parametres'] ?? []) }}" wire:navigate
                       @class([
                           'lien-nav group flex items-center gap-3 rounded-champ px-3 py-2 text-sm transition',
                           'bg-primaire-600 font-semibold text-white shadow-sm' => $actif,
                           'font-medium text-white/70 hover:bg-white/10 hover:text-white' => ! $actif,
                       ])
                       @if ($actif) aria-current="page" @endif
                       :title="replie ? @js(__($entree['libelle'])) : null">
                        <x-icone :nom="$entree['icone']"
                                 class="h-5 w-5 shrink-0 {{ $actif ? 'text-white' : 'text-white/50 group-hover:text-white' }}" />
                        <span class="etiquette truncate">{{ __($entree['libelle']) }}</span>

                        {{-- La pastille reste visible barre repliée : c'est justement
                             là qu'elle doit attirer l'œil, l'intitulé ayant disparu. --}}
                        @if (($entree['pastille'] ?? 0) > 0)
                            {{-- Chaque entrée dit ce que son chiffre compte :
                                 « nouveaux documents » et « demandes en attente »
                                 n'appellent pas le même geste. La forme en ligne
                                 de @php est celle que ce fichier emploie déjà. --}}
                            @php($annonce = __($entree['pastilleLibelle'] ?? ':nombre en attente', ['nombre' => $entree['pastille']]))
                            <span class="ms-auto inline-flex min-w-5 shrink-0 items-center justify-center rounded-full bg-or-500 px-1.5 py-0.5 text-xs font-semibold text-nuit-900"
                                  title="{{ $annonce }}">
                                <span aria-hidden="true">{{ $entree['pastille'] }}</span>
                                <span class="sr-only">{{ $annonce }}</span>
                            </span>
                        @endif
                    </a>
                @endforeach
            </div>
        @endforeach
    </nav>

    {{-- Carte utilisateur. Le menu s'ouvre vers le haut, la carte étant en bas. --}}
    <div class="shrink-0 border-t border-white/10 p-3" x-data="{ menu: false }" x-on:click.outside="menu = false">
        <div class="relative">
            <div x-show="menu" x-cloak
                 x-transition:enter="transition ease-out duration-150"
                 x-transition:enter-start="opacity-0 translate-y-1"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 class="absolute bottom-full mb-2 w-48 rounded-md bg-white py-1 shadow-lg ring-1 ring-black ring-opacity-5"
                 x-on:click="menu = false">
                <x-dropdown-link :href="route('profile')" wire:navigate>
                    {{ __("Profil") }}
                </x-dropdown-link>

                <button wire:click="logout" class="w-full text-start">
                    <x-dropdown-link>
                        {{ __("Déconnexion") }}
                    </x-dropdown-link>
                </button>
            </div>

            <button type="button" x-on:click="menu = !menu"
                    class="lien-nav flex w-full items-center gap-3 rounded-champ px-2 py-2 text-start hover:bg-white/10"
                    :title="replie ? @js(auth()->user()->nom . ' ' . auth()->user()->prenom) : null">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primaire-600 text-xs font-semibold uppercase text-white">
                    {{ \Illuminate\Support\Str::substr(auth()->user()->prenom ?: auth()->user()->nom, 0, 1) }}{{ \Illuminate\Support\Str::substr(auth()->user()->nom, 0, 1) }}
                </span>
                <span class="etiquette min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium text-white">{{ auth()->user()->nom }} {{ auth()->user()->prenom }}</span>
                    <span class="block truncate text-xs text-white/50">{{ auth()->user()->email }}</span>
                </span>
                <svg class="etiquette h-4 w-4 shrink-0 text-white/40" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" />
                </svg>
            </button>
        </div>
    </div>
</aside>
