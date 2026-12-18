<?php

namespace Tests\Feature;

use App\Livewire\Achats\AchatsHistorique;
use App\Livewire\Comptes\EcrituresHistorique;
use App\Livewire\Dons\DonsHistorique;
use App\Livewire\Radiations\RadiationsHistorique;
use App\Models\CompteInvestissement;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Les listes paginées d'une fiche ne doivent pas se marcher dessus.
 *
 * Constaté en production : passer à la page 2 des écritures d'un compte
 * envoyait aussi en page 2 les achats de l'autre compte. Une liste de six
 * achats s'affichait vide, sous « Affichage de à sur 6 résultat(s) ». Toutes
 * les listes lisaient le même « ?page= » dans l'adresse.
 */
class PaginationFicheTest extends TestCase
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

    /** Le cas exact de la capture : une page 2 dans l'adresse, une liste courte. */
    public function test_une_page_2_venue_d_une_autre_liste_ne_vide_pas_les_achats(): void
    {
        [$investisseur] = $this->dossierAvecTroisAchats();

        $this->actingAs($this->administrateur())
            ->get(route('investisseurs.show', ['investisseur' => $investisseur, 'page' => 2]))
            ->assertOk()
            ->assertSee('ACH-PAG-1')
            ->assertDontSee('Aucun achat ne correspond aux critères');
    }

    public function test_chaque_liste_de_chaque_compte_a_son_propre_nom_de_page(): void
    {
        [, $commercial, $waqf] = $this->dossierAvecTroisAchats();

        $noms = [];

        foreach ([$commercial, $waqf] as $compte) {
            foreach ([AchatsHistorique::class, RadiationsHistorique::class, DonsHistorique::class, EcrituresHistorique::class] as $classe) {
                $composant = new $classe();
                $composant->compte = $compte;
                $noms[] = $composant->nomDePage();
            }
        }

        // Huit listes, huit noms distincts, aucun ne valant « page ».
        $this->assertCount(8, array_unique($noms));
        $this->assertNotContains('page', $noms);
    }

    // ---- Les pièces du décor ----------------------------------------------

    /** @return array{0: Investisseur, 1: CompteInvestissement, 2: CompteInvestissement} */
    private function dossierAvecTroisAchats(): array
    {
        $investisseur = Investisseur::create([
            'identifiant_externe' => 'Z89' . random_int(100, 999),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Pagination',
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);

        $comptes = [];

        foreach (['commercial', 'waqf'] as $categorie) {
            $comptes[] = CompteInvestissement::create([
                'investisseur_id' => $investisseur->id,
                'categorie' => $categorie,
                'numero_compte' => 'PAG-' . $investisseur->id . '-' . $categorie,
                'date_ouverture' => '2026-01-01',
            ]);
        }

        foreach ([1, 2, 3] as $n) {
            $comptes[1]->achats()->create([
                'numero_achat' => 'ACH-PAG-' . $n,
                'date_achat' => '2026-0' . $n . '-10',
                'type_achat' => 'rajout',
                'nombre_actions' => 2,
                'prix_unitaire' => 25000,
                'montant' => 50000,
            ]);
        }

        return [$investisseur, $comptes[0], $comptes[1]];
    }

    private function administrateur(): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => 'Pagination',
            'email' => 'pagination.' . random_int(1000, 9999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
