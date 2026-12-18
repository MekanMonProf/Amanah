<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le rachat des actions radiées par le Waqf Dolel Xamxam.
 *
 * Règle de gestion du 18/12/2026 : toute action radiée est rachetée par le
 * Waqf, sur son compte waqf. Le rachat est un achat comme un autre — il compte
 * dans les actions du Waqf et lui ouvre le dividende —, avec deux traits
 * propres : un type à lui, « rachat », et le lien vers la radiation qui l'a
 * produit, pour qu'on retrouve l'une depuis l'autre et que l'annulation de la
 * radiation emporte son rachat.
 *
 * Le rattrapage des radiations déjà enregistrées n'est pas ici : il dépend de
 * la dernière distribution de chaque base. Voir deploiement/rachat-des-radiations.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        // L'énumération se réécrit en entier : Blueprint ne sait pas lui
        // ajouter une valeur. SQLite n'a pas d'énumération, il n'y a rien à faire.
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE achats_actions MODIFY type_achat ENUM('initial','rajout','complement','benefice','rachat') NOT NULL");
        }

        Schema::table('achats_actions', function (Blueprint $colonnes) {
            $colonnes->foreignId('radiation_id')->nullable()
                ->comment('Radiation dont cet achat est le rachat par le Waqf ; null pour un achat ordinaire.')
                ->constrained('radiations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('achats_actions', function (Blueprint $colonnes) {
            $colonnes->dropConstrainedForeignId('radiation_id');
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE achats_actions MODIFY type_achat ENUM('initial','rajout','complement','benefice') NOT NULL");
        }
    }
};
