<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De quoi annuler un achat ou une radiation sans l'effacer.
 *
 * Les actionnaires demandaient à pouvoir revenir sur une saisie fautive tant
 * que les dividendes du mois ne sont pas distribués. Après, c'est impossible :
 * le calcul rejoue tout l'historique, et une action retirée après coup
 * fausserait un dividende déjà versé et une attestation déjà remise.
 *
 * L'opération annulée reste en base. C'est la grammaire que suit déjà le reste
 * de l'application — l'ajustement, la correction de barème : rien n'est
 * effacé, une ligne de plus dit ce qui s'est passé. Un effacement réel
 * laisserait un historique propre mais menteur, et une suppression par erreur
 * ne serait plus rattrapable.
 *
 * Trois colonnes suffisent, et c'est `annule_le` qui décide : renseignée,
 * l'opération ne compte plus nulle part — voir la portée globale posée sur
 * AchatAction et Radiation.
 */
return new class extends Migration
{
    /** Les deux tables prennent les mêmes colonnes, pour la même raison. */
    private const TABLES = ['achats_actions', 'radiations'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $colonnes) use ($table) {
                $colonnes->timestamp('annule_le')->nullable()
                    ->comment("Date de l'annulation ; null = l'opération compte.");

                $colonnes->foreignId('annule_par')->nullable()
                    ->comment("Qui a annulé.")
                    ->constrained('users')->nullOnDelete();

                $colonnes->string('motif_annulation', 500)->nullable()
                    ->comment("Pourquoi, dans les mots de qui a annulé.");

                // Les sommes d'actions et de capital filtrent toutes sur cette
                // colonne : sans index, chacune balaie la table entière.
                $colonnes->index('annule_le', $table . '_annule_le_index');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $colonnes) use ($table) {
                $colonnes->dropIndex($table . '_annule_le_index');
                $colonnes->dropConstrainedForeignId('annule_par');
                $colonnes->dropColumn(['annule_le', 'motif_annulation']);
            });
        }
    }
};
