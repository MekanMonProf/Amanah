<?php

namespace App\Livewire\Comptes;

use App\Models\CompteInvestissement;
use Livewire\Component;
use Livewire\WithPagination;

class EcrituresHistorique extends Component
{
    use WithPagination;

    public CompteInvestissement $compte;

    public string $recherche = '';
    public string $filtreType = '';
    public string $dateDebut = '';
    public string $dateFin = '';

    // Tri par ordre d'insertion par défaut (id) : c'est l'ordre chronologique réel du solde,
    // voir la note dans CompteInvestissement::solde(). L'utilisateur peut re-trier par date_ecriture s'il le souhaite.
    public string $tri = 'id';
    public string $direction = 'desc';

    protected $paginationTheme = 'tailwind';

    public function mount(CompteInvestissement $compte): void
    {
        $this->compte = $compte;
    }

    public function trierPar(string $colonne): void
    {
        if ($this->tri === $colonne) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->tri = $colonne;
            $this->direction = 'asc';
        }
        $this->resetPage($this->nomDePage());
    }

    public function updatingRecherche(): void { $this->resetPage($this->nomDePage()); }
    public function updatingFiltreType(): void { $this->resetPage($this->nomDePage()); }
    public function updatingDateDebut(): void { $this->resetPage($this->nomDePage()); }
    public function updatingDateFin(): void { $this->resetPage($this->nomDePage()); }

    /**
     * Le nom sous lequel cette liste range sa page dans l'adresse.
     *
     * Une fiche porte jusqu'à huit listes paginées — achats, radiations, dons
     * et écritures, pour chaque compte. Toutes lisaient le même « ?page= » :
     * passer à la page 2 des écritures d'un compte envoyait aussi les achats
     * de l'autre en page 2, et une liste de six lignes s'affichait vide, sous
     * un « Affichage de à sur 6 » sans chiffres. Un nom par liste et par
     * compte les rend indépendantes.
     */
    public function nomDePage(): string
    {
        return 'ecritures_' . $this->compte->id;
    }

    public function render()
    {
        // reorder() efface le tri par défaut de la relation (orderBy id) pour éviter
        // un conflit de clauses ORDER BY — on applique notre propre tri ci-dessous.
        $query = $this->compte->ecritures()->getQuery()->reorder();

        if ($this->recherche) {
            // La base ne contient que le francais. Pour qu une recherche en arabe
            // ou en anglais trouve quand meme les observations ecrites par
            // l application, on traduit d abord le terme en cles connues.
            $cles = \App\Support\Observation::clesCorrespondant($this->recherche);

            $query->where(function ($q) use ($cles) {
                $q->where('observations', 'like', "%{$this->recherche}%");

                if ($cles !== []) {
                    $q->orWhereIn('observation_cle', $cles);
                }
            });
        }

        if ($this->filtreType) {
            $query->where('type_ecriture', $this->filtreType);
        }

        if ($this->dateDebut) {
            $query->whereDate('date_ecriture', '>=', $this->dateDebut);
        }

        if ($this->dateFin) {
            $query->whereDate('date_ecriture', '<=', $this->dateFin);
        }

        $ecritures = (clone $query)->orderBy($this->tri, $this->direction)->paginate(10, pageName: $this->nomDePage());

        // Rang réel (ordre d'insertion) de CHAQUE écriture du compte, indépendant du tri affiché
        // et de la pagination — c'est ce qui permet d'afficher une colonne "#" toujours fiable.
        $rangs = $this->compte->ecritures()->getQuery()->reorder('id', 'asc')->pluck('id')
            ->flip()
            ->map(fn ($index) => $index + 1);

        return view('livewire.comptes.ecritures-historique', ['ecritures' => $ecritures, 'rangs' => $rangs]);
    }
}
