<?php

namespace App\Livewire;

use App\Models\BaremeDividende;
use App\Models\CompteInvestissement;
use App\Models\Dividende;
use App\Models\EcritureCompteFinancier;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\Radiation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class TableauDeBord extends Component
{
    public function mount(): void
    {
        if (Auth::user()->role === 'investisseur') {
            $this->redirectRoute('portail.mon-compte', navigate: true);
        }
    }

    public function render()
    {
        $user = Auth::user();

        if ($user->role === 'gestionnaire') {
            return view('livewire.tableau-de-bord', $this->statsGestionnaire($user))
                ->with('vue', 'gestionnaire');
        }

        return view('livewire.tableau-de-bord', $this->statsGlobales())
            ->with('vue', 'globale');
    }

    /**
     * Statistiques globales pour Direction / Administrateur / Lecture.
     */
    protected function statsGlobales(): array
    {
        $nbInvestisseursActifs = Investisseur::where('statut', 'actif')->count();
        // Le total accompagne l'effectif actif : « 367 » seul se lit comme le
        // nombre d'investisseurs, et les inactifs disparaissent sans que rien
        // ne le signale.
        $nbInvestisseurs = Investisseur::count();
        $nbInvestisseursSansGestionnaire = Investisseur::whereNull('gestionnaire_id')->where('statut', 'actif')->count();
        $nbGestionnairesActifs = Gestionnaire::where('actif', true)->count();
        $nbDossiersIncomplets = Investisseur::where('statut', 'actif')->incomplets()->count();

        $comptesParCategorie = CompteInvestissement::where('statut', 'actif')
            ->selectRaw('categorie, count(*) as nb')
            ->groupBy('categorie')
            ->pluck('nb', 'categorie');

        $actionsAcheteesParCategorie = CompteInvestissement::join('achats_actions', 'achats_actions.compte_id', '=', 'comptes_investissement.id')
            ->selectRaw('comptes_investissement.categorie, SUM(achats_actions.nombre_actions) as total')
            ->groupBy('comptes_investissement.categorie')
            ->pluck('total', 'categorie');

        $actionsRadieesParCategorie = CompteInvestissement::join('radiations', 'radiations.compte_id', '=', 'comptes_investissement.id')
            ->selectRaw('comptes_investissement.categorie, SUM(radiations.nombre_actions_radiees) as total')
            ->groupBy('comptes_investissement.categorie')
            ->pluck('total', 'categorie');

        $actionsNettesParCategorie = collect(['commercial', 'waqf'])->mapWithKeys(fn ($cat) => [
            $cat => (int) ($actionsAcheteesParCategorie[$cat] ?? 0) - (int) ($actionsRadieesParCategorie[$cat] ?? 0),
        ]);

        // Solde cumulé par catégorie — recalculé depuis les écritures de chaque compte actif
        // (jamais stocké, cohérent avec le reste du système).
        $soldeParCategorie = ['commercial' => 0.0, 'waqf' => 0.0];
        CompteInvestissement::where('statut', 'actif')->get(['id', 'categorie'])->each(function ($compte) use (&$soldeParCategorie) {
            $soldeParCategorie[$compte->categorie] = ($soldeParCategorie[$compte->categorie] ?? 0) + $compte->solde();
        });

        $totalDividendesDistribues = Dividende::sum('montant_calcule');

        return [
            'nbInvestisseursActifs' => $nbInvestisseursActifs,
            'nbInvestisseurs' => $nbInvestisseurs,
            'nbInvestisseursSansGestionnaire' => $nbInvestisseursSansGestionnaire,
            'nbDossiersIncomplets' => $nbDossiersIncomplets,
            'piecesManquantes' => $this->piecesManquantes(),
            'nbGestionnairesActifs' => $nbGestionnairesActifs,
            'comptesParCategorie' => $comptesParCategorie,
            'actionsNettesParCategorie' => $actionsNettesParCategorie,
            'soldeParCategorie' => $soldeParCategorie,
            'totalDividendesDistribues' => $totalDividendesDistribues,
            'distribution' => $this->etatDeLaDistribution(),
            'radiations' => $this->etatDesRadiations(),
            'nbDemandesAcces' => \App\Models\DemandeAcces::enAttente()
                ->pourLUtilisateur(\Illuminate\Support\Facades\Auth::user())
                ->count(),
            'derniersInvestisseurs' => Investisseur::latest()->take(5)->get(),
        ];
    }

    /**
     * Ce qui manque aux dossiers actifs, pièce par pièce, du plus fréquent au
     * plus rare.
     *
     * « 425 dossiers incomplets » sur 425 actifs ne dit rien : tout le monde
     * l'est. Savoir que la convention manque partout et le téléphone à douze
     * dossiers dit au contraire par où commencer.
     *
     * @return list<array{colonne: string, libelle: string, nombre: int}>
     */
    protected function piecesManquantes(): array
    {
        $pieces = [];

        foreach (\App\Support\Completude::piecesReclamees() as $colonne => $libelle) {
            $nombre = \App\Support\Completude::filtrerManquant(
                Investisseur::where('statut', 'actif'),
                $colonne,
            )->count();

            if ($nombre > 0) {
                $pieces[] = ['colonne' => $colonne, 'libelle' => $libelle, 'nombre' => $nombre];
            }
        }

        usort($pieces, fn ($a, $b) => $b['nombre'] <=> $a['nombre']);

        return $pieces;
    }

    /**
     * Où en est la distribution des dividendes.
     *
     * « Dividendes ce mois-ci » restait à 0 tant qu'on distribuait avec retard,
     * c'est-à-dire presque toujours. Ce qui sert, c'est le dernier mois
     * distribué et ce qui reste à faire : un mois se distribue une fois clos,
     * donc tout mois révolu sans barème est en attente.
     *
     * @return array{dernier: ?Carbon, enAttente: int, premier: ?Carbon, jusquA: ?Carbon}
     */
    protected function etatDeLaDistribution(): array
    {
        $derniere = BaremeDividende::max('periode');
        $dernierMoisClos = now()->subMonthNoOverflow()->startOfMonth();

        if (! $derniere) {
            return ['dernier' => null, 'enAttente' => 0, 'premier' => null, 'jusquA' => null];
        }

        $dernier = Carbon::parse($derniere)->startOfMonth();
        $premier = $dernier->copy()->addMonthNoOverflow();
        $enAttente = $premier->lte($dernierMoisClos)
            ? (int) $premier->diffInMonths($dernierMoisClos) + 1
            : 0;

        return [
            'dernier' => $dernier,
            'enAttente' => $enAttente,
            'premier' => $enAttente > 0 ? $premier : null,
            'jusquA' => $enAttente > 0 ? $dernierMoisClos : null,
        ];
    }

    /**
     * Les radiations, jugées une à une.
     *
     * L'ancienne tuile retranchait tous les versements de tout le capital radié :
     * 75 CFA versés en trop à l'un effaçaient 75 CFA dus à un autre, et le total
     * pouvait afficher zéro pendant que quelqu'un attendait son argent. Chaque
     * radiation est ici comparée à ses propres versements ; les annulées ne
     * comptent plus.
     */
    protected function etatDesRadiations(): array
    {
        $radiations = Radiation::whereNull('annule_le')
            ->with('compte.investisseur')
            ->get();

        $verses = EcritureCompteFinancier::where('reference_type', 'radiations')
            ->where('type_ecriture', 'paiement')
            ->selectRaw('reference_id, SUM(ABS(montant)) as verse')
            ->groupBy('reference_id')
            ->pluck('verse', 'reference_id');

        $finDuMois = now()->endOfMonth();
        $aVerser = collect();
        $tropVerse = collect();

        foreach ($radiations as $radiation) {
            $reste = round((float) $radiation->montant_total - (float) ($verses[$radiation->id] ?? 0), 2);

            if ($reste > 0) {
                $aVerser->push(['radiation' => $radiation, 'reste' => $reste]);
            } elseif ($reste < 0) {
                $tropVerse->push(['radiation' => $radiation, 'reste' => -$reste]);
            }
        }

        // Ce qu'il faut verser d'ici la fin du mois, retards compris : c'est la
        // trésorerie à préparer.
        $echues = $aVerser->filter(fn ($l) => $l['radiation']->mois_previsionnel_paiement
            && $l['radiation']->mois_previsionnel_paiement->lte($finDuMois));

        $depuis = now()->subYear();
        $surUnAn = $radiations->filter(fn ($r) => $r->date_radiation && $r->date_radiation->gte($depuis));

        return [
            'aVerser' => $aVerser->sortByDesc('reste')->values(),
            'montantAVerser' => $aVerser->sum('reste'),
            'tropVerse' => $tropVerse->sortByDesc('reste')->values(),
            'montantTropVerse' => $tropVerse->sum('reste'),
            'nbEchues' => $echues->count(),
            'montantEchu' => $echues->sum('reste'),
            'nbSurUnAn' => $surUnAn->count(),
            'actionsSurUnAn' => (int) $surUnAn->sum('nombre_actions_radiees'),
            'montantSurUnAn' => (float) $surUnAn->sum('montant_total'),
        ];
    }

    /**
     * Statistiques du portefeuille personnel pour un Gestionnaire.
     */
    protected function statsGestionnaire($user): array
    {
        $gestionnaire = $user->gestionnaire;

        if (! $gestionnaire) {
            return ['aucunPortefeuille' => true];
        }

        $investisseursIds = Investisseur::where('gestionnaire_id', $gestionnaire->id)->pluck('id');
        $nbInvestisseurs = $investisseursIds->count();

        $comptes = CompteInvestissement::whereIn('investisseur_id', $investisseursIds)->where('statut', 'actif')->get();

        $totalActions = 0;
        $totalSolde = 0.0;
        foreach ($comptes as $compte) {
            $totalActions += $compte->nombreActions();
            $totalSolde += $compte->solde();
        }

        $dernierAchats = \App\Models\AchatAction::whereIn('compte_id', $comptes->pluck('id'))
            ->latest('created_at')
            ->take(5)
            ->get();

        return [
            'nbInvestisseurs' => $nbInvestisseurs,
            'nbComptes' => $comptes->count(),
            'totalActions' => $totalActions,
            'totalSolde' => $totalSolde,
            'dernierAchats' => $dernierAchats,
            'mesInvestisseurs' => Investisseur::where('gestionnaire_id', $gestionnaire->id)->latest()->take(5)->get(),
        ];
    }
}
