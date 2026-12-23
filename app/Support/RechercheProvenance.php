<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Retrouver un rachat par le Waqf d'après sa provenance : le numéro de la
 * radiation rachetée, ou le nom, la raison sociale, l'identifiant ou le compte
 * de l'investisseur sortant. S'applique à une requête sur les radiations.
 */
class RechercheProvenance
{
    public static function appliquer(Builder $radiations, string $recherche): Builder
    {
        return $radiations->where(function ($q) use ($recherche) {
            $q->where('numero_radiation', 'like', "%{$recherche}%")
              ->orWhereHas('compte', function ($c) use ($recherche) {
                  $c->where('numero_compte', 'like', "%{$recherche}%")
                    ->orWhereHas('investisseur', function ($i) use ($recherche) {
                        $i->where('nom', 'like', "%{$recherche}%")
                          ->orWhere('prenom', 'like', "%{$recherche}%")
                          ->orWhere('raison_sociale', 'like', "%{$recherche}%")
                          ->orWhere('identifiant_externe', 'like', "%{$recherche}%");
                    });
              });
        });
    }
}
