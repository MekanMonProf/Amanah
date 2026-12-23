<?php

namespace App\Livewire\Achats;

use App\Models\CompteInvestissement;
use App\Support\RechercheProvenance;
use Livewire\Component;
use Livewire\WithPagination;

class AchatsHistorique extends Component
{
    use WithPagination;

    public CompteInvestissement $compte;

    public string $recherche = '';
    public string $filtreType = '';
    public string $dateDebut = '';
    public string $dateFin = '';

    public string $tri = 'date_achat';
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
        return 'achats_' . $this->compte->id;
    }

    public function render()
    {
        // offertPar est chargé d'avance : sur le compte du Waqf caritatif, chaque ligne peut
        // être une present et afficherait sinon une requête par achat.
        // compte.investisseur sert au lien « Corriger », qui doit savoir si le
        // dossier est gelé par un décès — sans quoi, là aussi, une requête par ligne.
        // Les achats annulés figurent ici, barrés, et nulle part ailleurs : un
        // historique qui les tairait laisserait un trou inexplicable entre deux
        // numéros. La portée globale les écarte partout où l'on compte, et on
        // la lève ici seulement.
        $query = $this->compte->achats()->withoutGlobalScopes()
            ->with('offertPar', 'compte.investisseur', 'annulePar', 'pieces', 'radiation.compte.investisseur');

        if ($this->recherche) {
            $query->where(function ($q) {
                $q->where('numero_achat', 'like', "%{$this->recherche}%")
                  ->orWhere('reference_facture', 'like', "%{$this->recherche}%")
                  ->orWhere('mode_paiement', 'like', "%{$this->recherche}%")
                  ->orWhere('present_pour', 'like', "%{$this->recherche}%")
                  // Un rachat se retrouve par sa provenance : le numéro de la
                  // radiation, ou le nom de l'investisseur sortant.
                  ->orWhereHas('radiation', fn ($r) => RechercheProvenance::appliquer($r, $this->recherche));
            });
        }

        if ($this->filtreType) {
            $query->where('type_achat', $this->filtreType);
        }

        if ($this->dateDebut) {
            $query->whereDate('date_achat', '>=', $this->dateDebut);
        }

        if ($this->dateFin) {
            $query->whereDate('date_achat', '<=', $this->dateFin);
        }

        $achats = $query->orderBy($this->tri, $this->direction)->paginate(10, pageName: $this->nomDePage());

        // Le type « Rachat » n'est proposé qu'aux comptes qui en portent : sur
        // les autres, il ne filtrerait jamais rien.
        $aDesRachats = $this->filtreType === 'rachat'
            || $this->compte->achats()->withoutGlobalScopes()->where('type_achat', 'rachat')->exists();

        return view('livewire.achats.achats-historique', ['achats' => $achats, 'aDesRachats' => $aDesRachats]);
    }
}
