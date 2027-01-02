<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CompteInvestissement extends Model
{
    use HasFactory;

    protected $table = 'comptes_investissement';

    protected $fillable = [
        'investisseur_id', 'categorie', 'numero_compte',
        'reinvestissement_auto', 'statut', 'date_ouverture', 'date_radiation',
    ];

    protected $casts = [
        'reinvestissement_auto' => 'boolean',
        'date_ouverture' => 'date',
        'date_radiation' => 'date',
    ];

    public function investisseur()
    {
        return $this->belongsTo(Investisseur::class);
    }

    public function achats()
    {
        return $this->hasMany(AchatAction::class, 'compte_id');
    }

    public function dividendes()
    {
        return $this->hasMany(Dividende::class, 'compte_id');
    }

    public function radiations()
    {
        return $this->hasMany(Radiation::class, 'compte_id');
    }

    public function donsEmis()
    {
        return $this->hasMany(Don::class, 'compte_source_id');
    }

    public function donsRecus()
    {
        return $this->hasMany(Don::class, 'compte_destinataire_id');
    }

    /**
     * Triées par ordre d'insertion (id) par défaut — c'est la vraie séquence chronologique
     * du solde qui s'accumule, contrairement à date_ecriture qui est une date "métier".
     * Pour trier autrement ailleurs, toujours utiliser ->reorder(...) avant, sinon les deux
     * ORDER BY s'empilent et celui-ci (id asc) reste prioritaire.
     */
    public function ecritures()
    {
        return $this->hasMany(EcritureCompteFinancier::class, 'compte_id')->orderBy('id');
    }

    public function politique()
    {
        return PolitiqueInvestissement::where('categorie', $this->categorie)->first();
    }

    /**
     * Nombre d'actions détenues à ce jour : achats - radiations - dons émis (actions) + dons reçus (actions).
     * Ne jamais stocker ce nombre : toujours le recalculer depuis l'historique.
     */
    public function nombreActions(): int
    {
        $achetees = $this->achats()->sum('nombre_actions');
        $radiees = $this->radiations()->sum('nombre_actions_radiees');
        $donneesEnActions = $this->donsEmis()->where('type_don', 'actions')->sum('nombre_actions');
        $recuesEnActions = $this->donsRecus()->where('type_don', 'actions')->sum('nombre_actions');

        return (int) ($achetees - $radiees - $donneesEnActions + $recuesEnActions);
    }

    /**
     * Le même décompte, arrêté à une date : ce que le compte détenait ce jour-là.
     *
     * Indispensable dès qu'on calcule en arrière. Le dividende d'un mois ancien se
     * calcule sur les actions de ce mois-là, pas sur celles d'aujourd'hui : sans
     * cela, un compte dont le portefeuille a grossi depuis serait crédité sur son
     * volume actuel, et un compte radié depuis ne toucherait rien.
     */
    public function nombreActionsAu(string $date): int
    {
        $achetees = $this->achats()->whereDate('date_achat', '<=', $date)->sum('nombre_actions');
        $radiees = $this->radiations()->whereDate('date_radiation', '<=', $date)->sum('nombre_actions_radiees');
        $donneesEnActions = $this->donsEmis()->where('type_don', 'actions')->whereDate('date_don', '<=', $date)->sum('nombre_actions');
        $recuesEnActions = $this->donsRecus()->where('type_don', 'actions')->whereDate('date_don', '<=', $date)->sum('nombre_actions');

        return (int) ($achetees - $radiees - $donneesEnActions + $recuesEnActions);
    }

    /**
     * Les actions qui ouvrent droit au dividende d'une période : celles détenues à la
     * fin du mois, plus celles radiées à l'intérieur de la fenêtre de sortie.
     *
     * La fenêtre ne sort jamais du mois. Comptée en jours seulement, celle de
     * 31 jours remontait dans le mois précédent dès que le mois en avait moins :
     * radié le 31 mars, un investisseur touchait mars, puis avril encore
     * (30 avril − 30 jours = 31 mars). La règle dit « le dividende de ce mois »,
     * pas celui du suivant.
     *
     * Une seule définition, parce qu'elle sert à deux endroits qui doivent dire la même
     * chose : le calcul des dividendes, et le contrôle de cohérence qui le vérifie. Les
     * laisser diverger ferait signaler comme anomalie ce que la règle autorise.
     *
     * @param  int  $delaiRadiationJours  voir ParametreDividende::delai_radiation_jours
     */
    public function actionsRetenuesPourDividende(\Illuminate\Support\Carbon $periode, int $delaiRadiationJours): int
    {
        $finDeMois = $periode->copy()->endOfMonth();
        $retenues = $this->nombreActionsAu($finDeMois->toDateString());

        if ($delaiRadiationJours > 0) {
            $debut = $finDeMois->copy()->startOfDay()->subDays($delaiRadiationJours - 1)
                ->max($finDeMois->copy()->startOfMonth());

            $retenues += (int) $this->radiations()
                ->whereBetween('date_radiation', [
                    $debut->toDateString(),
                    $finDeMois->toDateString(),
                ])
                ->sum('nombre_actions_radiees');
        }

        return $retenues;
    }

    /**
     * Un dossier clos : le titulaire est décédé et sa succession a été réglée.
     *
     * Porter quoi que ce soit sur un tel compte rouvrirait un dossier soldé sans
     * que personne l'ait décidé — le solde repasserait au-dessus de zéro alors que
     * le mandataire a déjà été payé.
     */
    public function estSolde(): bool
    {
        return (bool) ($this->investisseur?->estDecede() && $this->investisseur->succession_reglee);
    }

    /**
     * Solde du compte financier : toujours dérivé de la DERNIÈRE écriture insérée.
     * reorder() efface le tri par défaut de la relation (id asc) avant d'appliquer id desc.
     */
    public function solde(): float
    {
        $derniere = $this->ecritures()->reorder('id', 'desc')->first();

        return $derniere ? (float) $derniere->solde_apres : 0.0;
    }

    /**
     * Enregistre une écriture et fige le nouveau solde.
     * C'est l'UNIQUE point d'entrée pour modifier le solde d'un compte.
     */
    public function ajouterEcriture(string $type, float $montant, string $dateEcriture, ?string $referenceType = null, ?int $referenceId = null, ?string $observations = null, ?int $userId = null, ?string $pieceJustificativePath = null, ?string $observationCle = null, array $observationParametres = []): EcritureCompteFinancier
    {
        $nouveauSolde = $this->solde() + $montant;

        // Observation ecrite par l application : la colonne francaise reste la
        // version de reference, la cle permet de la retraduire a l affichage.
        if ($observationCle !== null) {
            $observations = \App\Support\Observation::francais($observationCle, $observationParametres);
        }

        return $this->ecritures()->create([
            'type_ecriture' => $type,
            'montant' => $montant,
            'solde_apres' => $nouveauSolde,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'date_ecriture' => $dateEcriture,
            'observations' => $observations,
            'observation_cle' => $observationCle,
            'observation_parametres' => $observationCle !== null ? $observationParametres : null,
            'piece_justificative_path' => $pieceJustificativePath,
            'created_by' => $userId,
        ]);
    }

    /**
     * Génère un numéro d'achat garanti unique, même si plusieurs achats automatiques
     * sont créés à la même seconde.
     */
    protected function genererNumeroAchatUnique(string $prefixe): string
    {
        do {
            $numero = $prefixe . '-' . now()->format('YmdHis') . '-' . $this->id . '-' . random_int(100, 999);
            // Sans withoutGlobalScopes, un numero deja porte par un achat
            // annule passerait pour libre.
        } while (AchatAction::withoutGlobalScopes()->where('numero_achat', $numero)->exists());

        return $numero;
    }

    /**
     * Le capital des radiations de ce compte qui n'a pas encore été versé.
     *
     * Chaque radiation est comparée à ses propres versements, comme sur le
     * tableau de bord : un trop-versé sur l'une n'efface pas le dû d'une autre.
     */
    public function capitalDeRadiationNonVerse(): float
    {
        $radiations = $this->radiations()->whereNull('annule_le')->get(['id', 'montant_total']);

        if ($radiations->isEmpty()) {
            return 0.0;
        }

        $verses = EcritureCompteFinancier::where('reference_type', 'radiations')
            ->where('type_ecriture', 'paiement')
            ->whereIn('reference_id', $radiations->pluck('id'))
            ->selectRaw('reference_id, SUM(ABS(montant)) as verse')
            ->groupBy('reference_id')
            ->pluck('verse', 'reference_id');

        return (float) $radiations->sum(
            fn ($r) => max(0, round((float) $r->montant_total - (float) ($verses[$r->id] ?? 0), 2)),
        );
    }

    /**
     * Logique commune : achète autant d'actions que le solde le permet, tant qu'il en couvre
     * au moins une. Utilisée par le réinvestissement automatique et le complément financier.
     *
     * @param  string|null  $dateAchat  la date portée par l'achat et son écriture ;
     *                                  aujourd'hui quand elle n'est pas donnée. Le
     *                                  réinvestissement d'un dividende la donne : la fin
     *                                  du mois qu'il rémunère (voir DividendeCalcul).
     */
    public function acheterActionsAvecSoldeDisponible(string $typeAchat, string $observationCle, ?int $userId = null, array $observationParametres = [], ?string $dateAchat = null): int
    {
        $dateAchat ??= now()->toDateString();

        // Le compte d'un défunt n'acquiert plus d'actions. Le produit qui lui revient
        // — dividende du mois, ajustement rétroactif — reste porté au compte en
        // numéraire et sera versé au mandataire lors du règlement. Convertir cet
        // argent en parts reviendrait à faire souscrire quelqu'un qui n'est plus là,
        // et gonflerait le capital à liquider après la date du décès.
        if ($this->investisseur?->estDecede()) {
            return 0;
        }

        $politique = $this->politique();
        $prixAction = (float) $politique->prix_unitaire_action;

        if ($prixAction <= 0) {
            return 0;
        }

        $observation = \App\Support\Observation::francais($observationCle, $observationParametres);

        // Le capital d'une radiation attend sur le solde jusqu'à son versement :
        // il est dû à l'investisseur sortant, pas disponible pour racheter des
        // actions. Sans cette réserve, la distribution suivante rachetait ses
        // actions avec son propre capital (A0218, 400 000 CFA en octobre 2026).
        $reserve = $this->capitalDeRadiationNonVerse();
        $disponible = fn () => $this->solde() - $reserve;

        $nbAchatsRealises = 0;
        $garantieFou = 0;

        while ($disponible() >= $prixAction && $garantieFou < 1000) {
            $garantieFou++;

            $nbActions = intdiv((int) floor($disponible()), (int) $prixAction);
            if ($nbActions < 1) {
                break;
            }

            $montant = $nbActions * $prixAction;

            $achat = $this->achats()->create([
                'numero_achat' => $this->genererNumeroAchatUnique('AUTO'),
                'date_achat' => $dateAchat,
                'type_achat' => $typeAchat,
                'nombre_actions' => $nbActions,
                'prix_unitaire' => $prixAction,
                'montant' => $montant,
                'observations' => $observation,
                'observation_cle' => $observationCle,
                'observation_parametres' => $observationParametres,
            ]);

            $this->ajouterEcriture(
                type: 'achat_action',
                montant: -$montant,
                dateEcriture: $dateAchat,
                referenceType: 'achats_actions',
                referenceId: $achat->id,
                observationCle: $observationCle,
                observationParametres: $observationParametres,
                userId: $userId,
            );

            $nbAchatsRealises++;
        }

        return $nbAchatsRealises;
    }

    /**
     * @param  string|null  $dateAchat  voir acheterActionsAvecSoldeDisponible()
     */
    public function tenterReinvestissementAutomatique(?int $userId = null, ?string $observationCle = null, array $observationParametres = [], ?string $dateAchat = null): void
    {
        if (! $this->reinvestissement_auto) {
            return;
        }

        // Un compte sorti n'a plus rien à réinvestir : son dernier dividende est
        // à lui verser. Le réinvestir lui rachèterait des actions après son
        // départ et rouvrirait le compte — c'est pour cela qu'A0133 avait dû
        // être mis à « Non » à la main.
        if ($this->nombreActionsAu($dateAchat ?? now()->toDateString()) <= 0) {
            return;
        }

        $this->acheterActionsAvecSoldeDisponible('benefice', $observationCle ?? \App\Support\Observation::REINVESTISSEMENT, $userId, $observationParametres, $dateAchat);
    }
}
