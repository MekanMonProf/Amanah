<?php

namespace App\Models\Concerns;

use App\Models\BaremeDividende;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Carbon;

/**
 * Une opération qu'on peut annuler tant que le mois n'est pas servi.
 *
 * Partagé par l'achat et la radiation : les deux modifient le nombre d'actions
 * d'un compte, et les deux deviennent intouchables pour la même raison. Le
 * calcul des dividendes rejoue tout l'historique à chaque période ; retirer
 * une action après coup fausserait un dividende déjà versé et une attestation
 * déjà remise.
 *
 * L'annulation n'efface pas : elle pose une date, un auteur et un motif. La
 * portée globale fait le reste — une opération annulée disparaît de tous les
 * décomptes sans qu'aucun d'eux ait à y penser, ce qui vaut mieux que
 * cinquante requêtes à ne pas oublier de filtrer. Les écrans qui veulent la
 * montrer, barrée, la redemandent explicitement par avecAnnulees().
 */
trait SAnnule
{
    public static function bootSAnnule(): void
    {
        static::addGlobalScope(new class implements Scope
        {
            public function apply(Builder $requete, $modele): void
            {
                $requete->whereNull($modele->getTable() . '.annule_le');
            }
        });
    }

    /** Le nom de la portée, pour la lever. */
    public function scopeAvecAnnulees(Builder $requete): Builder
    {
        return $requete->withoutGlobalScopes();
    }

    public function scopeAnnuleesSeulement(Builder $requete): Builder
    {
        return $requete->withoutGlobalScopes()->whereNotNull($this->getTable() . '.annule_le');
    }

    public function estAnnulee(): bool
    {
        return $this->annule_le !== null;
    }

    public function annulePar()
    {
        return $this->belongsTo(User::class, 'annule_par');
    }

    /**
     * Le mois que cette opération met en jeu. L'achat comme la radiation
     * comptent à partir du mois de leur date.
     */
    abstract public function moisConcerne(): Carbon;

    /** Le compte sur lequel elle porte, dont la catégorie décide du barème. */
    abstract public function compteConcerne();

    /**
     * Les mois déjà servis qui dépendent de cette opération.
     *
     * Tout barème fixé pour son mois ou un mois postérieur, dans sa catégorie.
     * La borne est volontairement large : un achat des tout derniers jours du
     * mois ne compte parfois qu'au mois suivant, selon le délai d'éligibilité,
     * mais distinguer ces cas demanderait de rejouer la règle pour verrouiller,
     * là où un mois de trop ne coûte qu'une correction par ajustement.
     */
    public function periodesServies(): \Illuminate\Support\Collection
    {
        $compte = $this->compteConcerne();

        if ($compte === null) {
            return collect();
        }

        return BaremeDividende::where('categorie', $compte->categorie)
            ->whereDate('periode', '>=', $this->moisConcerne()->toDateString())
            ->orderBy('periode')
            ->pluck('periode');
    }

    public function peutEtreAnnulee(): bool
    {
        return ! $this->estAnnulee() && $this->periodesServies()->isEmpty();
    }

    /**
     * Pourquoi elle ne peut pas l'être, en une phrase destinée à l'écran.
     * Null quand elle le peut.
     */
    public function raisonDuVerrou(): ?string
    {
        if ($this->estAnnulee()) {
            return __("Cette opération est déjà annulée.");
        }

        $servies = $this->periodesServies();

        if ($servies->isEmpty()) {
            return null;
        }

        // Le rattrapage n'est pas le même des deux côtés : un achat en trop se
        // reprend par une radiation, une radiation en trop par un nouvel achat.
        // Conseiller « une radiation » pour corriger une radiation n'aurait pas
        // de sens.
        $phrase = $this instanceof \App\Models\Radiation
            ? "Le dividende de :periode a déjà été distribué. Reprendre cette radiation fausserait un versement déjà fait : passez par un nouvel achat ou un ajustement, qui laissent une trace."
            : "Le dividende de :periode a déjà été distribué. Reprendre cette opération fausserait un versement déjà fait : passez par un ajustement ou une radiation, qui laissent une trace.";

        return __($phrase, ['periode' => Carbon::parse($servies->first())->translatedFormat('F Y')]);
    }
}
