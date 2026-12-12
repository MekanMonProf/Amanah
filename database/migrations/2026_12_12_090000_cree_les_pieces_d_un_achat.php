<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plusieurs reçus pour un seul achat.
 *
 * Une souscription se règle souvent en plusieurs envois — deux virements Wave,
 * un complément en espèces — et la colonne unique `photo_facture_path` n'en
 * gardait qu'un. Numéroter des colonnes aurait figé un plafond arbitraire :
 * trois reçus aujourd'hui, et tout à refaire le jour du quatrième.
 *
 * Une ligne par pièce, donc, sur le modèle de `documents_officiels` qui résout
 * déjà le même problème. On y gagne le nom d'origine, que la colonne ne
 * gardait pas : un reçu se téléchargeait sous son nom de stockage, une suite
 * de caractères tirée au hasard.
 *
 * `photo_facture_path` n'est pas supprimée. Son contenu est recopié ici, et
 * plus rien ne l'écrit. La laisser en place évite qu'un script lancé avant le
 * dépôt de l'archive ne fasse tomber la saisie d'achat ; elle se retirera plus
 * tard, en une ligne, quand les deux seront en phase.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pieces_achat', function (Blueprint $table) {
            $table->id();

            // Les pièces appartiennent à l'achat : il n'y a pas de raison d'en
            // garder une fois l'achat parti, et aucune autre table n'y renvoie.
            $table->foreignId('achat_id')->constrained('achats_actions')->cascadeOnDelete();

            $table->string('fichier_path')->comment('Chemin sur le disque privé — jamais servi directement.');
            $table->string('nom_fichier')->comment("Le nom d'origine, rendu au téléchargement.");
            $table->unsignedBigInteger('taille')->comment("En octets, pour l'annoncer avant le clic.");

            $table->foreignId('deposee_par')->nullable()->comment('Qui l\'a jointe.')
                ->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index('achat_id', 'pieces_achat_achat_id_index');
        });

        // La facture déjà jointe devient la première pièce. Aucun achat n'en
        // portait au moment d'écrire ceci, mais un import ou une saisie peut
        // en avoir ajouté depuis : mieux vaut la recopier que la perdre.
        DB::table('achats_actions')
            ->whereNotNull('photo_facture_path')
            ->where('photo_facture_path', '<>', '')
            ->orderBy('id')
            ->chunkById(200, function ($achats) {
                $lignes = [];

                foreach ($achats as $achat) {
                    $lignes[] = [
                        'achat_id' => $achat->id,
                        'fichier_path' => $achat->photo_facture_path,
                        // Le nom d'origine n'a jamais été gardé : on rend celui
                        // du stockage, qui vaut mieux que rien.
                        'nom_fichier' => basename($achat->photo_facture_path),
                        'taille' => 0,
                        'deposee_par' => $achat->saisi_par ?? null,
                        'created_at' => $achat->created_at ?? now(),
                        'updated_at' => now(),
                    ];
                }

                if ($lignes !== []) {
                    DB::table('pieces_achat')->insert($lignes);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('pieces_achat');
    }
};
