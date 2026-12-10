<?php

namespace Tests\Feature;

use App\Models\BaremeDividende;
use App\Models\CompteInvestissement;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\Radiation;
use App\Models\User;
use App\Support\Annulation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * L'annulation d'une radiation.
 *
 * Même règle que pour l'achat — tant que le mois n'est pas servi — et une
 * condition de plus : rien ne doit avoir été versé. Une radiation porte un
 * capital au solde, et ce capital est souvent payé dans la foulée. L'annuler
 * après le versement reviendrait à redemander un argent déjà sorti.
 */
class AnnulationRadiationTest extends TestCase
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

    public function test_les_actions_reviennent_au_compte(): void
    {
        $compte = $this->compte();
        $this->achat($compte, 20);

        $radiation = $this->radiation($compte, 8, '2026-11-15');

        $this->assertSame(12, $compte->fresh()->nombreActions());

        Annulation::radiation($radiation, 'Sortie finalement annulée', $this->personnel()->id);

        $this->assertSame(20, $compte->fresh()->nombreActions());
    }

    public function test_le_capital_porte_au_solde_en_repart(): void
    {
        $compte = $this->compte();
        $this->achat($compte, 20);

        $soldeAvant = $compte->solde();
        $radiation = $this->radiation($compte, 8, '2026-11-15', avecEcriture: true);

        $this->assertSame($soldeAvant + 200000, $compte->fresh()->solde());

        Annulation::radiation($radiation, 'Saisie erronée', $this->personnel()->id);

        $this->assertSame($soldeAvant, $compte->fresh()->solde(), "Le capital n'a pas été repris.");
    }

    public function test_un_capital_deja_verse_ferme_l_annulation(): void
    {
        $compte = $this->compte();
        $this->achat($compte, 20);

        $radiation = $this->radiation($compte, 8, '2026-11-15', avecEcriture: true);

        // Le capital est payé à l'investisseur : l'argent est sorti.
        $compte->ajouterEcriture(
            type: 'paiement',
            montant: -200000,
            dateEcriture: '2026-11-16',
            referenceType: 'radiations',
            referenceId: $radiation->id,
        );

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/versement/');

        Annulation::radiation($radiation, 'Trop tard', $this->personnel()->id);
    }

    public function test_un_mois_deja_servi_ferme_l_annulation(): void
    {
        $compte = $this->compte();
        $this->achat($compte, 20);
        $radiation = $this->radiation($compte, 8, '2026-11-15');

        $this->bareme('2026-11-01', $compte->categorie);

        $this->assertFalse($radiation->fresh()->peutEtreAnnulee());
    }

    public function test_la_radiation_annulee_reste_lisible(): void
    {
        $compte = $this->compte();
        $this->achat($compte, 20);
        $radiation = $this->radiation($compte, 8, '2026-11-15');
        $personnel = $this->personnel();

        Annulation::radiation($radiation, 'Sortie finalement annulée', $personnel->id);

        $this->assertNull(Radiation::find($radiation->id));

        $relue = Radiation::avecAnnulees()->find($radiation->id);

        $this->assertNotNull($relue, "La radiation a été effacée au lieu d'être annulée.");
        $this->assertSame('Sortie finalement annulée', $relue->motif_annulation);
        $this->assertSame($personnel->id, (int) $relue->annule_par);
    }

    public function test_une_annulation_laisse_une_ligne_au_journal(): void
    {
        $compte = $this->compte();
        $this->achat($compte, 20);
        $radiation = $this->radiation($compte, 8, '2026-11-15');

        Annulation::radiation($radiation, 'Saisie erronée', $this->personnel()->id);

        $trace = DB::table('audit_logs')
            ->where('entite', 'radiation')->where('entite_id', $radiation->id)->where('action', 'annulation')
            ->first();

        $this->assertNotNull($trace);
        // Décodé plutôt que cherché dans la chaîne : la colonne JSON échappe
        // les accents, et « erronée » y est écrit « erronée ».
        $this->assertSame('Saisie erronée', json_decode($trace->donnees_apres, true)['motif']);
    }

    // ---- Les pièces du décor ----------------------------------------------

    private function compte(): CompteInvestissement
    {
        $investisseur = Investisseur::create([
            'identifiant_externe' => 'Z93' . random_int(10, 99),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Radiation',
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);

        return CompteInvestissement::create([
            'investisseur_id' => $investisseur->id,
            'categorie' => 'commercial',
            'numero_compte' => 'ANNR-' . $investisseur->id,
            'date_ouverture' => '2026-10-01',
        ]);
    }

    private function achat(CompteInvestissement $compte, int $actions): void
    {
        $compte->achats()->create([
            'numero_achat' => 'ACH-ANNR' . random_int(1000, 9999),
            'date_achat' => '2026-10-05',
            'type_achat' => 'initial',
            'nombre_actions' => $actions,
            'prix_unitaire' => 25000,
            'montant' => 25000 * $actions,
        ]);
    }

    private function radiation(CompteInvestissement $compte, int $actions, string $date, bool $avecEcriture = false): Radiation
    {
        $radiation = Radiation::create([
            'compte_id' => $compte->id,
            'numero_radiation' => 'R-ANN' . random_int(1000, 9999),
            'date_radiation' => $date,
            'nombre_actions_radiees' => $actions,
            'prix_unitaire_action' => 25000,
            'montant_total' => 25000 * $actions,
        ]);

        if ($avecEcriture) {
            $compte->ajouterEcriture(
                type: 'radiation',
                montant: 25000 * $actions,
                dateEcriture: $date,
                referenceType: 'radiations',
                referenceId: $radiation->id,
            );
        }

        return $radiation;
    }

    private function bareme(string $periode, string $categorie): void
    {
        BaremeDividende::create([
            'periode' => $periode,
            'categorie' => $categorie,
            'benefice_par_action' => 1200,
        ]);
    }

    private function personnel(): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => 'Radiation',
            'email' => 'annul.rad.' . random_int(1000, 9999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
