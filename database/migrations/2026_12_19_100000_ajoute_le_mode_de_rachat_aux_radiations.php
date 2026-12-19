<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le moment où le Waqf devient propriétaire des actions d'une radiation,
 * choisi à la saisie de la radiation (demande du 19/12/2026) :
 *
 *   apres_delai     la radiation + le délai de radiation (31 jours) ;
 *   jour_radiation  le jour même de la radiation ;
 *   jour_versement  le jour où le capital est entièrement versé.
 *
 * Les radiations déjà enregistrées prennent la valeur par défaut, qui est la
 * règle d'origine.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('radiations', function (Blueprint $colonnes) {
            $colonnes->enum('mode_rachat', ['apres_delai', 'jour_radiation', 'jour_versement'])
                ->default('apres_delai')
                ->comment('Quand le Waqf devient propriétaire des actions radiées.');
        });
    }

    public function down(): void
    {
        Schema::table('radiations', function (Blueprint $colonnes) {
            $colonnes->dropColumn('mode_rachat');
        });
    }
};
