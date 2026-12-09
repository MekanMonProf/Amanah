<?php

namespace Tests\Feature;

use App\Models\Gestionnaire;
use App\Models\Investisseur;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Le nom sous lequel un dossier se présente.
 *
 * Une personne morale souscrit en son nom : c'est l'entreprise qui détient les
 * actions et figure sur l'attestation. Mais les colonnes `nom` et `prenom`
 * reçoivent, à la saisie, la personne physique qui se présente — son
 * représentant. Les écrans nommaient donc le représentant là où le titulaire
 * était attendu.
 */
class NomAfficheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.database' => 'amanah_repetition',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => '',
            'cache.default' => 'array',
        ]);
        DB::purge('mysql');
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_une_societe_se_presente_sous_sa_raison_sociale(): void
    {
        $societe = $this->investisseur([
            'type_personne' => 'morale',
            'nom' => 'NDIAYE',
            'prenom' => 'Ousmane',
            'raison_sociale' => 'Sénégal Négoce SARL',
            'representant_legal_nom' => 'NDIAYE Ousmane',
        ]);

        $this->assertSame('Sénégal Négoce SARL', $societe->nomAffiche());
        $this->assertSame('Sénégal Négoce SARL', $societe->nom_affiche);
    }

    public function test_une_personne_physique_garde_son_nom_et_son_prenom(): void
    {
        $personne = $this->investisseur([
            'type_personne' => 'physique',
            'nom' => 'DIOP',
            'prenom' => 'Awa',
            // Une raison sociale égarée sur un dossier de personne physique ne
            // doit pas la renommer.
            'raison_sociale' => 'Ne doit pas servir',
        ]);

        $this->assertSame('DIOP Awa', $personne->nomAffiche());
    }

    public function test_une_societe_sans_raison_sociale_retombe_sur_son_nom(): void
    {
        // Les dossiers repris de l'ancienne application n'ont pas tous leur
        // raison sociale : mieux vaut le nom saisi qu'un blanc.
        $ancienne = $this->investisseur([
            'type_personne' => 'morale',
            'nom' => 'ETS FALL',
            'prenom' => '',
            'raison_sociale' => null,
        ]);

        $this->assertSame('ETS FALL', $ancienne->nomAffiche());
    }

    public function test_la_salutation_met_le_prenom_devant(): void
    {
        $personne = $this->investisseur(['type_personne' => 'physique', 'nom' => 'DIOP', 'prenom' => 'Awa']);

        // « Bonjour Awa DIOP », et non « Bonjour DIOP Awa », qui sonne comme un
        // appel scolaire.
        $this->assertSame('Awa DIOP', $personne->nomDAppel());
    }

    public function test_on_salue_une_societe_par_sa_raison_sociale(): void
    {
        $societe = $this->investisseur([
            'type_personne' => 'morale',
            'nom' => 'NDIAYE',
            'prenom' => 'Ousmane',
            'raison_sociale' => 'Sénégal Négoce SARL',
        ]);

        $this->assertSame('Sénégal Négoce SARL', $societe->nomDAppel());
    }

    public function test_l_interlocuteur_est_le_representant_legal(): void
    {
        $societe = $this->investisseur([
            'type_personne' => 'morale',
            'nom' => 'NDIAYE',
            'prenom' => 'Ousmane',
            'raison_sociale' => 'Sénégal Négoce SARL',
            'representant_legal_nom' => 'NDIAYE Ousmane',
        ]);

        $this->assertSame('NDIAYE Ousmane', $societe->interlocuteur());
    }

    public function test_une_personne_physique_n_a_pas_d_interlocuteur_distinct(): void
    {
        $personne = $this->investisseur(['type_personne' => 'physique', 'nom' => 'DIOP', 'prenom' => 'Awa']);

        // Elle se représente elle-même : afficher « représentée par Awa DIOP »
        // sous son propre nom serait absurde.
        $this->assertNull($personne->interlocuteur());
    }

    public function test_la_fiche_nomme_la_societe_et_son_representant(): void
    {
        $societe = $this->investisseur([
            'type_personne' => 'morale',
            'nom' => 'NDIAYE',
            'prenom' => 'Ousmane',
            'raison_sociale' => 'Sénégal Négoce SARL',
            'representant_legal_nom' => 'NDIAYE Ousmane',
        ]);

        $html = \Illuminate\Support\Facades\Blade::render(
            '<h1>{{ $investisseur->nom_affiche }}</h1>'
            . '@if ($investisseur->interlocuteur())<p>{{ __("Représentée par :nom", ["nom" => $investisseur->interlocuteur()]) }}</p>@endif',
            ['investisseur' => $societe],
        );

        $this->assertStringContainsString('<h1>Sénégal Négoce SARL</h1>', $html);
        $this->assertStringContainsString('Représentée par NDIAYE Ousmane', $html);
    }

    // ---- Les pièces du décor ----------------------------------------------

    private function investisseur(array $attributs): Investisseur
    {
        return Investisseur::create(array_merge([
            'identifiant_externe' => 'Z95' . random_int(10, 99),
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ], $attributs));
    }
}
